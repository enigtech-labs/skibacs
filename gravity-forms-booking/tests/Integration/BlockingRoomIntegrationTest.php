<?php

namespace Tests\Integration;

/**
 * Layer 3 regression tests for LodgeRoomInventoryManagerWithBlockingRoom
 * and LodgeRoomInventoryManagerShimLayer.
 *
 * These tests exercise blocking room allocation and batch_reserve atomicity
 * against a real database.
 *
 * Scenarios covered (second wave):
 *  7. batch_reserve atomicity — if second reserve fails, unreserves and first reserve roll back
 *  8. populate with blocking rooms — blocking splits parent type into parent + invitation-coded rows
 *
 * Scenarios covered (third wave):
 *  9. reserve with invitation code — targets blocked type only, parent untouched
 *  10. unblock + repopulate lifecycle — full inventory restored after unblocking
 *  11. get_available_rooms_with_cancellation — preview without side effects
 *  12. save_room_specifications + repopulate — spec changes reflected in inventory
 *  13. load_room_spec_from_csv round-trip — CSV to specs to inventory
 *
 * Scenarios covered (fourth wave):
 *  14. block_room persistence — creates blocking entry and journal
 *  15. get_blockable_rooms merge — blocked counts merged without double-counting
 *  16. get_available_room type filter — single type filter with correct values
 *
 * Scenarios covered (fifth wave):
 *  17. recalculate with blocking types — recalculate replays blocked-type reservations
 *  18. batch_reserve happy path — unreserve + multi-reserve in one transaction succeeds
 *  19. is_invitation_code_used — detects blocked inventory rows by invitation code
 */
class BlockingRoomIntegrationTest extends TestCase
{
    private const LODGE_ID   = 99;
    private const ROOM_TYPE  = 'standard';
    private const REQUESTER  = 'testuser';

    /** @var \LodgeRoomInventoryManagerShimLayer */
    protected \LodgeRoomInventoryManager $manager;

    public function setUp(): void
    {
        parent::setUp();

        // Reset the singleton so each test gets a fresh instance.
        $ref  = new \ReflectionClass(\LodgeRoomInventoryManagerShimLayer::class);
        $prop = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $prop->setValue(null, []);

        $this->manager = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $this->manager->check_and_create_tables();

        // Truncate the blocking room table in addition to base tables.
        global $wpdb;
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}lrim_blocking_room");
    }

    // ── 7. batch_reserve atomicity ────────────────────────────────────────────

    /**
     * batch_reserve() wraps unreserves + reserves in a single transaction.
     * If the second reserve in a batch fails (capacity exceeded), the entire
     * batch must roll back — including the unreserve of the first journal and
     * the first successful reserve.
     */
    public function test_batch_reserve_rolls_back_unreserves_and_prior_reserves_on_failure(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        // Populate Dec 1–4 only; Dec 5 has no inventory.
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-04');

        // Create an initial reservation to unreserve in the batch.
        $original_jid = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            2, self::REQUESTER, 1, '', null
        );
        $this->assertGreaterThan(0, $original_jid);

        // Confirm inventory is decremented after initial reserve.
        $this->assertSame(8, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'));

        // Attempt batch: unreserve the original, then reserve two new bookings.
        // Second request spans Dec 3–6 which touches Dec 5 (no inventory) → must fail.
        $result = $this->manager->batch_reserve(
            self::REQUESTER,
            [
                [
                    'lodge_id'       => self::LODGE_ID,
                    'room_type'      => self::ROOM_TYPE,
                    'arrival_date'   => '2026-12-01',
                    'departure_date' => '2026-12-02',
                    'quantity'       => 1,
                    'entry_id'       => 10,
                    'invitation_code'=> '',
                    'note'           => 'batch req 1 — should succeed then rollback',
                ],
                [
                    'lodge_id'       => self::LODGE_ID,
                    'room_type'      => self::ROOM_TYPE,
                    'arrival_date'   => '2026-12-03',
                    'departure_date' => '2026-12-06',
                    'quantity'       => 1,
                    'entry_id'       => 11,
                    'invitation_code'=> '',
                    'note'           => 'batch req 2 — Dec 5 has no inventory',
                ],
            ],
            [$original_jid]
        );

        // batch_reserve must report failure.
        $this->assertFalse($result->success, 'batch_reserve must return failure when a reserve fails');

        // Original reservation must still be active (unreserve rolled back).
        $this->assertSame(
            8,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'),
            'Dec 1 must still be 8 — the unreserve of the original must have been rolled back'
        );
        $this->assertSame(
            8,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-02'),
            'Dec 2 must still be 8 — the unreserve of the original must have been rolled back'
        );

        // No new reserve or cancel journal rows beyond the original.
        $this->assertSame(
            1,
            $this->countReservationJournalRows(self::LODGE_ID, 'reserve'),
            'Only the original reserve journal entry should exist after failed batch'
        );
        $this->assertSame(
            0,
            $this->countReservationJournalRows(self::LODGE_ID, 'cancel'),
            'No cancel journal entries should exist after failed batch rollback'
        );
    }

    // ── 8. populate_room_inventory with blocking rooms ────────────────────────

    /**
     * When blocking rooms exist, populate_room_inventory() must:
     *  - Reduce the parent room type's available_rooms by the blocked count
     *  - Create new inventory rows for the blocked type (type;invitation_code)
     *  - Only affect dates within the blocking range (end date is exclusive)
     */
    public function test_populate_with_blocking_rooms_splits_inventory_correctly(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        // Block 3 of the 10 standard rooms for Dec 2–5 (exclusive end → affects Dec 2, 3, 4).
        $block_result = $this->manager->block_room(
            self::LODGE_ID, self::ROOM_TYPE,
            3, '2026-12-02', '2026-12-05',
            'VIP2026', 'VIP Event', 'integration test'
        );
        $this->assertNotFalse($block_result, 'block_room should succeed');

        // Populate inventory for Dec 1–5.
        $result = $this->manager->populate_room_inventory(
            self::LODGE_ID, '2026-12-01', '2026-12-05'
        );
        $this->assertTrue($result, 'populate_room_inventory should return true');

        $blocked_type = self::ROOM_TYPE . ';VIP2026';

        // Dec 1: outside blocking range → full 10 standard, no VIP rows.
        $this->assertSame(
            10,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'),
            'Dec 1 standard should have full 10 rooms (before blocking range)'
        );
        $this->assertNull(
            $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-01'),
            'Dec 1 should have no VIP inventory row'
        );

        // Dec 2–4: within blocking range → 7 standard, 3 VIP.
        foreach (['2026-12-02', '2026-12-03', '2026-12-04'] as $date) {
            $this->assertSame(
                7,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "Standard rooms on $date should be 7 (10 − 3 blocked)"
            );
            $this->assertSame(
                3,
                $this->getAvailableRooms(self::LODGE_ID, $blocked_type, $date),
                "VIP rooms on $date should be 3"
            );
        }

        // Dec 5: exclusive end of blocking range → full 10 standard, no VIP rows.
        $this->assertSame(
            10,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-05'),
            'Dec 5 standard should have full 10 rooms (after blocking range)'
        );
        $this->assertNull(
            $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-05'),
            'Dec 5 should have no VIP inventory row'
        );
    }

    // ── 9. reserve with invitation code ───────────────────────────────────────

    /**
     * Reserve rooms using an invitation code: the ShimLayer's reserve() appends
     * the code to the room type, so inventory changes must target type;code rows,
     * leaving the parent type untouched.
     */
    public function test_reserve_with_invitation_code_targets_blocked_type_only(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        // Block 3 rooms for Dec 1–5 (exclusive end → affects Dec 1–4).
        $this->manager->block_room(
            self::LODGE_ID, self::ROOM_TYPE,
            3, '2026-12-01', '2026-12-05',
            'VIPCODE', 'VIP Event'
        );
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        $blocked_type = self::ROOM_TYPE . ';VIPCODE';

        // Reserve 2 of the 3 VIP rooms for Dec 2→4 (affects Dec 2, 3).
        $jid = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-02', '2026-12-04',
            2, self::REQUESTER, 1, 'VIPCODE', 'VIP reservation'
        );
        $this->assertGreaterThan(0, $jid, 'reserve with invitation code must succeed');

        // VIP rooms: Dec 2–3 should be 1 (3 − 2), Dec 1 and 4 should remain 3.
        $this->assertSame(3, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-01'));
        $this->assertSame(1, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-02'));
        $this->assertSame(1, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-03'));
        $this->assertSame(3, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-04'));

        // Standard rooms must be untouched at 7 for blocked dates.
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $date) {
            $this->assertSame(
                7,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "Standard rooms on $date must remain 7 (unaffected by VIP reservation)"
            );
        }

        // Dec 5 is outside blocking range.
        $this->assertSame(10, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-05'));
        $this->assertNull($this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-05'));
    }

    // ── 10. unblock + repopulate lifecycle ────────────────────────────────────

    /**
     * Full blocking lifecycle: block → populate → unblock → repopulate.
     * After unblocking and repopulating, the parent type must be fully restored
     * and invitation-coded rows must be gone (populate deletes before reinserting).
     */
    public function test_unblock_and_repopulate_restores_full_inventory(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        // Block 3 rooms for Dec 1–5.
        $this->manager->block_room(
            self::LODGE_ID, self::ROOM_TYPE,
            3, '2026-12-01', '2026-12-05',
            'EVENTCODE', 'Gala'
        );
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        $blocked_type = self::ROOM_TYPE . ';EVENTCODE';

        // Verify blocking is applied (Dec 1–4).
        $this->assertSame(7, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-02'));
        $this->assertSame(3, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-02'));

        // Unblock and repopulate.
        $unblock_result = $this->manager->unblock_rooms('EVENTCODE');
        $this->assertTrue($unblock_result, 'unblock_rooms should succeed');

        $repopulate_result = $this->manager->populate_room_inventory(
            self::LODGE_ID, '2026-12-01', '2026-12-05'
        );
        $this->assertTrue($repopulate_result, 'repopulate should succeed');

        // All dates should now have standard=10, no blocked type rows.
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05'] as $date) {
            $this->assertSame(
                10,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "Standard rooms on $date must be restored to 10 after unblock+repopulate"
            );
            $this->assertNull(
                $this->getAvailableRooms(self::LODGE_ID, $blocked_type, $date),
                "Blocked type row on $date must not exist after unblock+repopulate"
            );
        }
    }

    // ── 11. get_available_rooms_with_cancellation preview ─────────────────────

    /**
     * get_available_rooms_with_cancellation() temporarily unreserves a reservation
     * to show what availability would look like, then rolls back. The real
     * inventory must be unchanged after the call.
     */
    public function test_get_available_rooms_with_cancellation_previews_without_side_effects(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-10');

        // Reserve 3 rooms Dec 5→8 (affects Dec 5, 6, 7).
        $jid = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-05', '2026-12-08',
            3, self::REQUESTER, 1, '', null
        );
        $this->assertGreaterThan(0, $jid);

        // Confirm inventory is decremented.
        $this->assertSame(7, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-05'));

        // Preview availability as if this reservation were cancelled.
        $preview = $this->manager->get_available_rooms_with_cancellation(
            self::LODGE_ID, '2026-12-05', '2026-12-08', $jid
        );

        // Preview should show full availability (10 rooms) for the standard type.
        $found = false;
        foreach ($preview as $room) {
            if ($room->type === self::ROOM_TYPE) {
                $this->assertSame(10, (int) $room->available_rooms,
                    'Preview must show 10 available rooms as if reservation were cancelled');
                $found = true;
            }
        }
        $this->assertTrue($found, 'Standard room type must appear in preview results');

        // Real inventory must be unchanged (rollback preserved the state).
        foreach (['2026-12-05', '2026-12-06', '2026-12-07'] as $night) {
            $this->assertSame(
                7,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $night),
                "Real inventory on $night must still be 7 after preview"
            );
        }

        // No cancel journal entry should persist.
        $this->assertSame(
            0,
            $this->countReservationJournalRows(self::LODGE_ID, 'cancel'),
            'No cancel journal row should persist after preview rollback'
        );
    }

    // ── 12. save_room_specifications + repopulate ─────────────────────────────

    /**
     * Changing room specs via save_room_specifications then repopulating must
     * reflect the new room count in inventory.
     */
    public function test_save_specs_then_repopulate_updates_inventory(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-03');

        // Verify initial inventory.
        $this->assertSame(10, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'));

        // Update specs to 15 rooms.
        $save_result = $this->manager->save_room_specifications(self::LODGE_ID, [
            ['type' => self::ROOM_TYPE, 'room_capacity' => 4, 'number_of_rooms' => 15, 'note' => ''],
        ]);
        $this->assertTrue($save_result, 'save_room_specifications should succeed');

        // Verify the specs were stored correctly.
        $specs = $this->manager->get_room_specifications(self::LODGE_ID);
        $this->assertCount(1, $specs);
        $this->assertEquals(15, $specs[0]->number_of_rooms);

        // Repopulate with new specs.
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-03');

        // Inventory must now reflect 15 rooms.
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $date) {
            $this->assertSame(
                15,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "available_rooms on $date must be 15 after spec update + repopulate"
            );
        }
    }

    // ── 13. load_room_spec_from_csv round-trip ────────────────────────────────

    /**
     * Load room specs from CSV, verify they are stored, then populate inventory
     * and verify counts match.
     */
    public function test_load_csv_specs_then_populate_produces_correct_inventory(): void
    {
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n"
             . "99,standard,4,12,main rooms\n"
             . "99,deluxe,2,5,premium rooms\n";

        $result = $this->manager->load_room_spec_from_csv(self::LODGE_ID, $csv);
        $this->assertTrue($result, 'load_room_spec_from_csv should succeed');

        // Verify specs stored correctly.
        $specs = $this->manager->get_room_specifications(self::LODGE_ID);
        $this->assertCount(2, $specs);

        $spec_map = [];
        foreach ($specs as $s) {
            $spec_map[$s->type] = $s;
        }
        $this->assertEquals(12, $spec_map['standard']->number_of_rooms);
        $this->assertEquals(4, $spec_map['standard']->room_capacity);
        $this->assertEquals(5, $spec_map['deluxe']->number_of_rooms);
        $this->assertEquals(2, $spec_map['deluxe']->room_capacity);

        // Populate and verify inventory.
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-03');

        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $date) {
            $this->assertSame(
                12,
                $this->getAvailableRooms(self::LODGE_ID, 'standard', $date),
                "Standard rooms on $date must be 12"
            );
            $this->assertSame(
                5,
                $this->getAvailableRooms(self::LODGE_ID, 'deluxe', $date),
                "Deluxe rooms on $date must be 5"
            );
        }
    }

    // ── 14. block_room creates blocking entry and journal ─────────────────────

    /**
     * block_room() must insert a row into lrim_blocking_room and log into the
     * general journal with action=block_room.
     */
    public function test_block_room_creates_blocking_entry_and_journal(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        $result = $this->manager->block_room(
            self::LODGE_ID, self::ROOM_TYPE,
            3, '2026-12-01', '2026-12-05',
            'TESTCODE', 'Test Event', 'test note'
        );
        $this->assertNotFalse($result, 'block_room should succeed');

        // Verify blocking room row persisted.
        global $wpdb;
        $blocking_row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lrim_blocking_room WHERE invitation_code = %s",
            'TESTCODE'
        ));
        $this->assertNotNull($blocking_row, 'Blocking room row must exist');
        $this->assertEquals(self::LODGE_ID, $blocking_row->lodge_id);
        $this->assertEquals(self::ROOM_TYPE, $blocking_row->type);
        $this->assertEquals(3, $blocking_row->blocking_rooms);
        $this->assertEquals('2026-12-01', $blocking_row->blocking_start_date);
        $this->assertEquals('2026-12-05', $blocking_row->blocking_end_date);
        $this->assertEquals('Test Event', $blocking_row->event_name);

        // Verify general journal entry.
        $journal_row = $this->getGeneralJournalRow(self::LODGE_ID, 'block_room');
        $this->assertNotNull($journal_row, 'General journal must have block_room entry');
        $this->assertEquals('TESTCODE', $journal_row->target_id);
        $this->assertEquals('2026-12-01', $journal_row->start_date);
        $this->assertEquals('2026-12-05', $journal_row->end_date);

        $extra = json_decode($journal_row->extra, true);
        $this->assertEquals(self::ROOM_TYPE, $extra['type']);
        $this->assertEquals(3, $extra['blocking_rooms']);
        $this->assertEquals('TESTCODE', $extra['invitation_code']);
        $this->assertEquals('Test Event', $extra['event_name']);
    }

    // ── 15. get_blockable_rooms merges without double-counting ────────────────

    /**
     * get_blockable_rooms() strips blocked-type rows from parent results and
     * merges the MIN(number_of_rooms) of blocked types back into the parent.
     * The result must equal the total (parent + blocked), not double-count.
     */
    public function test_get_blockable_rooms_merges_without_double_counting(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        // Block 3 of 10 standard rooms.
        $this->manager->block_room(
            self::LODGE_ID, self::ROOM_TYPE,
            3, '2026-12-01', '2026-12-05',
            'VIP2026', 'VIP Event'
        );
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        // Verify split: 7 standard + 3 standard;VIP2026.
        $this->assertSame(7, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'));
        $this->assertSame(3, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE . ';VIP2026', '2026-12-01'));

        // get_blockable_rooms should merge: 7 parent + 3 blocked = 10.
        $rooms = $this->manager->get_blockable_rooms(
            self::LODGE_ID, '2026-12-01', '2026-12-04', 'VIP2026'
        );

        $this->assertCount(1, $rooms, 'Should have exactly one room type in results');
        $this->assertEquals(self::ROOM_TYPE, $rooms[0]->type);
        $this->assertEquals(10, $rooms[0]->available_rooms, 'Merged count should be 10 (7+3)');
    }

    // ── 16. get_available_room single-type filter ─────────────────────────────

    /**
     * get_available_room() filters the full results of get_available_rooms() to
     * a single room type. Verify correct filtering and availability values.
     */
    public function test_get_available_room_filters_to_single_type(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'standard', 10);
        $this->seedRoomSpec(self::LODGE_ID, 'deluxe', 5);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        // Filter for standard only.
        $result = $this->manager->get_available_room(
            self::LODGE_ID, '2026-12-01', '2026-12-05', 'standard'
        );
        $this->assertCount(1, $result, 'Should return exactly one entry for standard');
        $this->assertEquals('standard', $result[0]->type);
        $this->assertEquals(10, (int) $result[0]->available_rooms, 'Standard should have 10 rooms');

        // Filter for deluxe only.
        $result = $this->manager->get_available_room(
            self::LODGE_ID, '2026-12-01', '2026-12-05', 'deluxe'
        );
        $this->assertCount(1, $result);
        $this->assertEquals('deluxe', $result[0]->type);
        $this->assertEquals(5, (int) $result[0]->available_rooms, 'Deluxe should have 5 rooms');

        // Non-existent type must return empty.
        $result = $this->manager->get_available_room(
            self::LODGE_ID, '2026-12-01', '2026-12-05', 'penthouse'
        );
        $this->assertCount(0, $result, 'Non-existent type should return empty');
    }

    // ── 17. recalculate with blocking types ───────────────────────────────────

    /**
     * recalculate_available_rooms must correctly handle blocked-type inventory
     * rows (type;invitation_code) alongside parent type rows.
     *
     * History: block 3 of 10, populate, reserve 1 VIP room, corrupt, recalculate.
     * Expected:
     *   standard:      10 − 3 = 7  (no reservations on parent)
     *   standard;VIP:  3 − 1 = 2   (one VIP reservation)
     */
    public function test_recalculate_with_blocking_types_replays_correctly(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        // Block 3 rooms for Dec 1–5 (exclusive end → affects Dec 1–4).
        $this->manager->block_room(
            self::LODGE_ID, self::ROOM_TYPE,
            3, '2026-12-01', '2026-12-05',
            'VIP2026', 'VIP Event'
        );
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        $blocked_type = self::ROOM_TYPE . ';VIP2026';

        // Reserve 1 VIP room for Dec 1→3 (affects Dec 1, 2).
        $jid = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            1, self::REQUESTER, 1, 'VIP2026', 'VIP reservation'
        );
        $this->assertGreaterThan(0, $jid);

        // Confirm pre-corruption state.
        $this->assertSame(2, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-01'));
        $this->assertSame(7, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'));

        // Corrupt all inventory to 0.
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}lrim_room_inventory SET available_rooms = 0
             WHERE lodge_id = %d",
            self::LODGE_ID
        ));

        // Recalculate.
        $result = $this->manager->recalculate_available_rooms(
            self::LODGE_ID, '2026-12-01', '2026-12-05'
        );
        $this->assertNotFalse($result, 'recalculate should succeed');

        // Parent type must be restored to 7 (no reservations on parent).
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $date) {
            $this->assertSame(
                7,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "Standard rooms on $date must be 7 after recalculate"
            );
        }
        // Dec 5 is outside blocking range → full 10.
        $this->assertSame(10, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-05'));

        // Blocked type: Dec 1–2 must be 2 (3 − 1), Dec 3–4 must be 3 (no reservation).
        $this->assertSame(2, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-01'));
        $this->assertSame(2, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-02'));
        $this->assertSame(3, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-03'));
        $this->assertSame(3, $this->getAvailableRooms(self::LODGE_ID, $blocked_type, '2026-12-04'));
    }

    // ── 18. batch_reserve happy path ──────────────────────────────────────────

    /**
     * batch_reserve() success: unreserve an existing reservation, then reserve
     * two new bookings in a single atomic transaction. All must succeed and
     * inventory must reflect the net changes.
     */
    public function test_batch_reserve_happy_path_unreserves_and_reserves_atomically(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-10');

        // Create an initial reservation: 3 rooms Dec 1→3 (affects Dec 1, 2).
        $original_jid = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            3, self::REQUESTER, 1, '', null
        );
        $this->assertGreaterThan(0, $original_jid);
        $this->assertSame(7, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'));

        // Batch: unreserve the original, then reserve two new bookings.
        $result = $this->manager->batch_reserve(
            self::REQUESTER,
            [
                [
                    'lodge_id'       => self::LODGE_ID,
                    'room_type'      => self::ROOM_TYPE,
                    'arrival_date'   => '2026-12-01',
                    'departure_date' => '2026-12-02',
                    'quantity'       => 2,
                    'entry_id'       => 10,
                    'invitation_code'=> '',
                    'note'           => 'batch req 1',
                ],
                [
                    'lodge_id'       => self::LODGE_ID,
                    'room_type'      => self::ROOM_TYPE,
                    'arrival_date'   => '2026-12-05',
                    'departure_date' => '2026-12-07',
                    'quantity'       => 1,
                    'entry_id'       => 11,
                    'invitation_code'=> '',
                    'note'           => 'batch req 2',
                ],
            ],
            [$original_jid]
        );

        $this->assertTrue($result->success, 'batch_reserve must succeed');
        $this->assertCount(2, $result->value, 'Must return 2 journal IDs');
        $this->assertGreaterThan(0, $result->value[0]);
        $this->assertGreaterThan(0, $result->value[1]);

        // Dec 1: original (−3) cancelled (+3), batch req 1 (−2) → 10 − 2 = 8.
        $this->assertSame(8, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-01'));
        // Dec 2: original (−3) cancelled (+3) → back to 10 (batch req 1 doesn't cover Dec 2).
        $this->assertSame(10, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-02'));
        // Dec 5–6: batch req 2 (−1) → 9.
        $this->assertSame(9, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-05'));
        $this->assertSame(9, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-06'));
        // Dec 7: departure, untouched → 10.
        $this->assertSame(10, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-07'));

        // Journal: 1 original reserve + 1 cancel + 2 new reserves = 3 reserve, 1 cancel.
        $this->assertSame(3, $this->countReservationJournalRows(self::LODGE_ID, 'reserve'));
        $this->assertSame(1, $this->countReservationJournalRows(self::LODGE_ID, 'cancel'));
    }

    // ── 19. is_invitation_code_used ───────────────────────────────────────────

    /**
     * is_invitation_code_used() checks whether inventory rows with a given
     * invitation code exist. Returns true after block+populate, false for
     * an unknown code.
     */
    public function test_is_invitation_code_used_detects_blocked_inventory(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        // Before blocking, no invitation code is used.
        $this->assertFalse(
            $this->manager->is_invitation_code_used(self::LODGE_ID, 'VIP2026'),
            'No blocked inventory yet — should return false'
        );

        // Block and populate.
        $this->manager->block_room(
            self::LODGE_ID, self::ROOM_TYPE,
            3, '2026-12-01', '2026-12-05',
            'VIP2026', 'VIP Event'
        );
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        // Now the code should be detected.
        $this->assertTrue(
            $this->manager->is_invitation_code_used(self::LODGE_ID, 'VIP2026'),
            'Blocked inventory exists — should return true'
        );

        // Unknown code should still return false.
        $this->assertFalse(
            $this->manager->is_invitation_code_used(self::LODGE_ID, 'UNKNOWN'),
            'No inventory with UNKNOWN code — should return false'
        );
    }
}
