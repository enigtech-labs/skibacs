<?php

namespace Tests\Integration;

/**
 * Layer 3 regression tests for LodgeRoomInventoryManager.
 *
 * These tests exercise real database state via the WordPress $wpdb layer.
 * Every assertion targets persisted data, not return values alone.
 *
 * Scenarios covered (first wave):
 *  1. populate_room_inventory — seeds all dates with correct counts
 *  2. reserve (happy path)   — decrements inventory for stay nights only; creates journal
 *  3. reserve (atomicity)    — partial-date failure rolls back all prior inventory changes
 *  4. unreserve (happy path) — restores inventory exactly; creates cancel journal entry
 *  5. unreserve (double-cancel guard) — second cancel blocked; inventory not double-restored
 *
 * Scenarios covered (second wave):
 *  6. recalculate_available_rooms — recomputes from journal after corruption
 *
 * Scenarios covered (third wave):
 *  7. recalculate with cancel — replays both reserve and cancel entries
 *  8. serial capacity conflict — second over-capacity reserve is rejected
 *
 * Scenarios covered (fourth wave):
 *  9. load_room_spec_from_csv replacement — replaces specs, scoped to lodge
 *  10. log_confirmation duplicate guard — second call blocked, no duplicate entry
 *  11. _fix_journal entry_id link — updates entry_id and logs to general journal
 */
class LodgeRoomInventoryManagerIntegrationTest extends TestCase
{
    private const LODGE_ID   = 99;
    private const ROOM_TYPE  = 'standard';
    private const REQUESTER  = 'testuser';

    // ── 1. populate_room_inventory ────────────────────────────────────────────

    public function test_populate_room_inventory_seeds_all_dates_with_correct_counts(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);

        $result = $this->manager->populate_room_inventory(
            self::LODGE_ID, '2026-12-01', '2026-12-03'
        );

        $this->assertTrue($result, 'populate_room_inventory should return true on success');

        // Every date in [start, end] inclusive must exist with the full room count.
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $date) {
            $this->assertSame(
                10,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "available_rooms should be 10 for date $date"
            );
        }
    }

    // ── 2. reserve (happy path) ───────────────────────────────────────────────

    public function test_reserve_decrements_stay_nights_only_and_creates_journal_entry(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-31');

        // Stay: check-in Dec 10, check-out Dec 13 → 3 nights (Dec 10, 11, 12).
        $journal_id = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-10', '2026-12-13',
            2, self::REQUESTER, 1, 'integration test'
        );

        $this->assertGreaterThan(0, $journal_id, 'reserve() should return a positive journal ID');

        // Stay nights must be decremented by the reserved quantity.
        foreach (['2026-12-10', '2026-12-11', '2026-12-12'] as $night) {
            $this->assertSame(
                8,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $night),
                "available_rooms should be 8 on stay night $night"
            );
        }

        // Departure date must be untouched (exclusive end of stay).
        $this->assertSame(
            10,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-13'),
            'Departure date inventory must not be decremented'
        );

        // Reservation journal must have exactly one reserve entry.
        $this->assertSame(1, $this->countReservationJournalRows(self::LODGE_ID, 'reserve'));
    }

    // ── 3. reserve (atomicity) ────────────────────────────────────────────────

    /**
     * Seed date 1 with plenty of rooms and date 2 with too few, then try to
     * reserve across both dates. The UPDATE for date 2 fails the capacity guard,
     * so the entire transaction must roll back — date 1 must be unchanged.
     *
     * This is the critical regression: a broken rollback would leave date 1
     * permanently decremented even though no reservation was created.
     */
    public function test_reserve_rolls_back_all_inventory_changes_on_capacity_failure(): void
    {
        // Direct seed: different availability per date to force a mid-loop failure.
        $this->seedInventoryRow(self::LODGE_ID, self::ROOM_TYPE, '2026-12-10', 5, 5);
        $this->seedInventoryRow(self::LODGE_ID, self::ROOM_TYPE, '2026-12-11', 1, 1);

        // Attempt to reserve 2 rooms for 2 nights — Dec 10 passes (5≥2) but Dec 11 fails (1<2).
        $result = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-10', '2026-12-12',
            2, self::REQUESTER, 1, 'should fail on dec 11'
        );

        $this->assertFalse((bool) $result, 'reserve() must return falsy when capacity is exceeded');

        // Rollback must have undone the successful Dec 10 UPDATE.
        $this->assertSame(
            5,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-10'),
            'Dec 10 inventory must be unchanged after failed reserve (rollback check)'
        );
        $this->assertSame(
            1,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-11'),
            'Dec 11 inventory must be unchanged after failed reserve'
        );

        // No journal entry must have been created.
        $this->assertSame(
            0,
            $this->countReservationJournalRows(self::LODGE_ID, 'reserve'),
            'No reservation journal entry should exist after a failed reserve'
        );
    }

    // ── 4. unreserve (happy path) ─────────────────────────────────────────────

    public function test_unreserve_restores_inventory_exactly_and_creates_cancel_journal_entry(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-31');

        $journal_id = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-15', '2026-12-17',
            3, self::REQUESTER, 1, 'test reservation'
        );
        $this->assertGreaterThan(0, $journal_id);

        // Inventory must be 7 after reserving 3 of 10 rooms.
        $this->assertSame(7, $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-15'));

        $success = $this->manager->unreserve(self::REQUESTER, $journal_id, 'cancellation');

        $this->assertTrue($success, 'unreserve() should return true on success');

        // Inventory must be fully restored for every stay night.
        foreach (['2026-12-15', '2026-12-16'] as $night) {
            $this->assertSame(
                10,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $night),
                "available_rooms must be restored to 10 on $night after unreserve"
            );
        }

        // A cancel entry must exist in the reservation journal.
        $this->assertSame(1, $this->countReservationJournalRows(self::LODGE_ID, 'cancel'));
    }

    // ── 5. unreserve (double-cancel guard) ────────────────────────────────────

    /**
     * Cancelling the same journal ID twice must be blocked.
     * The second call must return false, and inventory must not be double-restored
     * (which would create phantom availability beyond the original total).
     */
    public function test_unreserve_blocks_double_cancellation_and_preserves_inventory(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-31');

        $journal_id = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-20', '2026-12-22',
            2, self::REQUESTER, 1, 'double-cancel test'
        );
        $this->assertGreaterThan(0, $journal_id);

        // First cancellation must succeed.
        $first = $this->manager->unreserve(self::REQUESTER, $journal_id, 'first cancel');
        $this->assertTrue($first, 'First unreserve should succeed');

        // Second cancellation of the same journal ID must be rejected.
        $second = $this->manager->unreserve(self::REQUESTER, $journal_id, 'duplicate cancel');
        $this->assertFalse($second, 'Second unreserve of the same journal ID must return false');

        // Inventory must be 10, not 12 (double-restore would be a data corruption bug).
        foreach (['2026-12-20', '2026-12-21'] as $night) {
            $this->assertSame(
                10,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $night),
                "available_rooms on $night must be 10, not double-restored after duplicate cancel"
            );
        }

        // Only one cancel entry must exist in the reservation journal.
        $this->assertSame(
            1,
            $this->countReservationJournalRows(self::LODGE_ID, 'cancel'),
            'Only one cancel journal entry should exist'
        );
    }

    // ── 6. recalculate_available_rooms ────────────────────────────────────────

    /**
     * Build a known reservation history, corrupt the inventory counts, then run
     * recalculate_available_rooms(). The result must match what the journal says.
     *
     * Reservation history (departure date is exclusive):
     *   reserve 2 rooms Dec 1→3 (affects Dec 1, Dec 2)
     *   reserve 1 room  Dec 2→4 (affects Dec 2, Dec 3)
     *
     * Expected available_rooms after recalculation (10 total rooms):
     *   Dec 1: 10−2 = 8
     *   Dec 2: 10−2−1 = 7
     *   Dec 3: 10−1 = 9
     *   Dec 4–5: 10
     */
    public function test_recalculate_available_rooms_recomputes_from_journal(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        // Build journal history with two overlapping reservations.
        $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            2, self::REQUESTER, 1, 'first reservation'
        );
        $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-02', '2026-12-04',
            1, self::REQUESTER, 2, 'second reservation'
        );

        // Corrupt available_rooms to wrong values via direct SQL.
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}lrim_room_inventory SET available_rooms = 0
             WHERE lodge_id = %d AND type = %s",
            self::LODGE_ID, self::ROOM_TYPE
        ));

        // Recalculate must restore correct counts from the journal.
        $result = $this->manager->recalculate_available_rooms(
            self::LODGE_ID, '2026-12-01', '2026-12-05'
        );
        $this->assertNotFalse($result, 'recalculate_available_rooms should not return false');

        $expected = [
            '2026-12-01' => 8,   // 10 − 2
            '2026-12-02' => 7,   // 10 − 2 − 1
            '2026-12-03' => 9,   // 10 − 1
            '2026-12-04' => 10,  // untouched
            '2026-12-05' => 10,  // untouched
        ];

        foreach ($expected as $date => $count) {
            $this->assertSame(
                $count,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "available_rooms on $date should be $count after recalculation"
            );
        }
    }

    // ── 7. recalculate with cancel replay ─────────────────────────────────────

    /**
     * Recalculate must correctly replay both reserve and cancel journal entries.
     *
     * History: reserve 3 Dec 1→3, reserve 2 Dec 2→4, cancel first reservation.
     * Expected:
     *   Dec 1: 10−3+3 = 10 (net zero after cancel)
     *   Dec 2: 10−3−2+3 = 8
     *   Dec 3: 10−2 = 8
     *   Dec 4–5: 10
     */
    public function test_recalculate_replays_cancel_entries_correctly(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        $jid1 = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            3, self::REQUESTER, 1, 'first reservation'
        );
        $this->assertGreaterThan(0, $jid1);

        $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-02', '2026-12-04',
            2, self::REQUESTER, 2, 'second reservation'
        );

        $cancel_result = $this->manager->unreserve(self::REQUESTER, $jid1, 'cancel first');
        $this->assertTrue($cancel_result, 'unreserve should succeed');

        // Verify journal state before corruption: 2 reserves, 1 cancel.
        $this->assertSame(2, $this->countReservationJournalRows(self::LODGE_ID, 'reserve'));
        $this->assertSame(1, $this->countReservationJournalRows(self::LODGE_ID, 'cancel'));

        // Corrupt inventory.
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}lrim_room_inventory SET available_rooms = 0
             WHERE lodge_id = %d AND type = %s",
            self::LODGE_ID, self::ROOM_TYPE
        ));

        $result = $this->manager->recalculate_available_rooms(
            self::LODGE_ID, '2026-12-01', '2026-12-05'
        );
        $this->assertNotFalse($result);

        $expected = [
            '2026-12-01' => 10,  // 10 − 3 + 3
            '2026-12-02' => 8,   // 10 − 3 − 2 + 3
            '2026-12-03' => 8,   // 10 − 2
            '2026-12-04' => 10,
            '2026-12-05' => 10,
        ];

        foreach ($expected as $date => $count) {
            $this->assertSame(
                $count,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $date),
                "available_rooms on $date should be $count after recalculation with cancel"
            );
        }
    }

    // ── 8. serial capacity conflict ───────────────────────────────────────────

    /**
     * Two sequential reserves that together exceed capacity: the second must
     * fail without affecting the first reservation's inventory.
     */
    public function test_serial_capacity_conflict_rejects_second_reserve(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-03');

        // First reserve: 6 of 10 rooms.
        $jid1 = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            6, self::REQUESTER, 1, 'first large booking'
        );
        $this->assertGreaterThan(0, $jid1);

        // Second reserve: 6 more rooms — only 4 remain, must fail.
        $jid2 = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            6, self::REQUESTER, 2, 'second large booking'
        );
        $this->assertSame(0, $jid2, 'Second reserve must fail (returns 0) when capacity exceeded');

        // Inventory must reflect only the first reservation.
        foreach (['2026-12-01', '2026-12-02'] as $night) {
            $this->assertSame(
                4,
                $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, $night),
                "available_rooms on $night must be 4 (only first reserve applied)"
            );
        }

        // Departure date untouched.
        $this->assertSame(
            10,
            $this->getAvailableRooms(self::LODGE_ID, self::ROOM_TYPE, '2026-12-03'),
            'Departure date must remain at 10'
        );

        // Only one reserve journal row should exist.
        $this->assertSame(1, $this->countReservationJournalRows(self::LODGE_ID, 'reserve'));
    }

    // ── 9. load_room_spec_from_csv replacement semantics ──────────────────────

    /**
     * load_room_spec_from_csv must replace existing specs (not append), filter
     * rows with non-matching lodge_id, and leave other lodges' specs untouched.
     */
    public function test_load_room_spec_from_csv_replaces_existing_specs(): void
    {
        // Seed existing specs for lodge 99.
        $this->seedRoomSpec(self::LODGE_ID, 'old_type_a', 5);
        $this->seedRoomSpec(self::LODGE_ID, 'old_type_b', 8);

        // Seed specs for a different lodge to verify DELETE is scoped.
        $this->seedRoomSpec(42, 'other_lodge_type', 20);

        // CSV includes rows for lodge 99 and a row for lodge 42 (should be filtered).
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n"
             . "99,standard,4,10,main rooms\n"
             . "99,deluxe,2,5,premium rooms\n"
             . "42,other_type,4,15,should be filtered\n";

        $result = $this->manager->load_room_spec_from_csv(self::LODGE_ID, $csv);
        $this->assertTrue($result, 'load_room_spec_from_csv should succeed');

        // Old specs must be gone (replacement, not append).
        $specs = $this->manager->get_room_specifications(self::LODGE_ID);
        $types = array_map(function ($s) { return $s->type; }, $specs);
        $this->assertNotContains('old_type_a', $types, 'Old spec type A must be removed');
        $this->assertNotContains('old_type_b', $types, 'Old spec type B must be removed');

        // New specs must be present.
        $this->assertCount(2, $specs, 'Should have exactly 2 new specs for lodge 99');
        $spec_map = [];
        foreach ($specs as $s) {
            $spec_map[$s->type] = $s;
        }
        $this->assertEquals(10, $spec_map['standard']->number_of_rooms);
        $this->assertEquals(5, $spec_map['deluxe']->number_of_rooms);

        // Other lodge's specs must be untouched.
        global $wpdb;
        $other_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lrim_room_specifications WHERE lodge_id = %d",
            42
        ));
        $this->assertSame(1, $other_count, 'Other lodge specs must remain untouched');
    }

    // ── 10. log_confirmation duplicate guard ──────────────────────────────────

    /**
     * First call returns true and creates a general journal entry.
     * Second call with the same journal_id returns false (duplicate guard)
     * and must not create a second entry.
     *
     * Regression: the original duplicate check used %d (integer) but the stored
     * target_id is an MD5 hash (string), so the guard never fired.
     */
    public function test_log_confirmation_creates_entry_and_blocks_duplicate(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        $journal_id = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            1, self::REQUESTER, 1, 'test reservation'
        );
        $this->assertGreaterThan(0, $journal_id);

        // First call must succeed.
        $first = $this->manager->log_confirmation(
            self::LODGE_ID, $journal_id, 'test@example.com', 'Booking Confirmed', 'Your room is ready.'
        );
        $this->assertTrue($first, 'First log_confirmation should return true');

        $this->assertSame(
            1,
            $this->countGeneralJournalRows(self::LODGE_ID, 'log_confirmation'),
            'Exactly one log_confirmation journal entry should exist'
        );

        // Second call with the same journal_id must be blocked.
        $second = $this->manager->log_confirmation(
            self::LODGE_ID, $journal_id, 'test@example.com', 'Booking Confirmed', 'Your room is ready.'
        );
        $this->assertFalse($second, 'Second log_confirmation with same journal_id must return false');

        // Still only one journal entry (no duplicate inserted).
        $this->assertSame(
            1,
            $this->countGeneralJournalRows(self::LODGE_ID, 'log_confirmation'),
            'Only one log_confirmation entry should exist after duplicate attempt'
        );
    }

    // ── 11. _fix_journal links entry_id ───────────────────────────────────────

    /**
     * _fix_journal updates the reservation_journal's entry_id and creates a
     * fix_journal general journal entry whose extra field contains the new
     * entry_id.
     */
    public function test_fix_journal_updates_entry_id_and_logs_to_general_journal(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::LODGE_ID, '2026-12-01', '2026-12-05');

        $journal_id = $this->manager->reserve(
            self::LODGE_ID, self::ROOM_TYPE,
            '2026-12-01', '2026-12-03',
            1, self::REQUESTER, 1, 'initial reserve'
        );
        $this->assertGreaterThan(0, $journal_id);

        // Fix the journal entry with a new entry_id.
        $result = $this->manager->_fix_journal($journal_id, 999);
        $this->assertTrue((bool) $result, '_fix_journal should return truthy on success');

        // Verify reservation_journal.entry_id is updated.
        global $wpdb;
        $entry_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT entry_id FROM {$wpdb->prefix}lrim_reservation_journal WHERE id = %d",
            $journal_id
        ));
        $this->assertSame(999, $entry_id, 'entry_id must be updated to 999');

        // Verify general journal has a fix_journal entry.
        $journal_row = $this->getGeneralJournalRow(self::LODGE_ID, 'fix_journal');
        $this->assertNotNull($journal_row, 'General journal must have fix_journal entry');
        $this->assertEquals($journal_id, $journal_row->target_id);

        // Verify extra field contains the new entry_id.
        $extra = json_decode($journal_row->extra, true);
        $this->assertEquals(999, $extra['entry_id'], 'fix_journal extra must contain entry_id=999');
    }
}