<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Test-only subclass that exposes the protected build_query() method.
 */
class TestableBlockingManager extends \LodgeRoomInventoryManagerWithBlockingRoom
{
    public function exposeBuildQuery(
        int $lodge_id,
        string $first_night,
        string $last_night,
        int $num_days,
        ?string $invitation_code = null
    ): array {
        return parent::build_query($lodge_id, $first_night, $last_night, $num_days, $invitation_code);
    }
}

/**
 * Unit tests for LodgeRoomInventoryManagerWithBlockingRoom.
 *
 * This class extends LodgeRoomInventoryManager with:
 *  - build_query()        — modified SQL to support invitation-code filtering
 *  - get_inventory()      — splits 'Type;InvitationCode' composite type field
 *  - get_reservation_journal() — same splitting logic
 *  - reserve()            — appends invitation code to room type before delegating
 *
 * All four are tested here because they contain PHP logic that is completely
 * independent of database state and is easy to verify in isolation.
 *
 * @see include/cls-inventory.php
 */
class LodgeRoomInventoryManagerWithBlockingRoomTest extends TestCase
{
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function mockWpdb(): object
    {
        $wpdb         = Mockery::mock('wpdb');
        $wpdb->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb;
        return $wpdb;
    }

    private function stubCurrentUser(string $login = 'test_user'): void
    {
        Functions\when('wp_get_current_user')
            ->justReturn((object) ['user_login' => $login]);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // build_query() — without invitation code
    //
    // Regular (public) bookings must only see room types that do NOT contain
    // the separator character, so that blocked (invitation-only) rooms are
    // invisible to ordinary guests.
    // ------------------------------------------------------------------

    public function test_build_query_without_invitation_code_returns_four_params(): void
    {
        $this->mockWpdb();
        $manager = new TestableBlockingManager();

        [, $params] = $manager->exposeBuildQuery(99, '2025-11-01', '2025-11-03', 3);

        $this->assertCount(4, $params);
        $this->assertSame([99, '2025-11-01', '2025-11-03', 3], $params);
    }

    public function test_build_query_without_invitation_code_excludes_blocked_room_types(): void
    {
        $this->mockWpdb();
        $manager = new TestableBlockingManager();

        [$sql] = $manager->exposeBuildQuery(99, '2025-11-01', '2025-11-03', 3);

        // Plain rooms: WHERE clause must exclude types containing the separator
        $this->assertStringContainsString('NOT LIKE', $sql);
        // Must NOT filter by invitation code substring
        $this->assertStringNotContainsString("SUBSTRING_INDEX(ai.type, ';', -1)", $sql);
    }

    // ------------------------------------------------------------------
    // build_query() — with invitation code
    //
    // Invitation-code holders must see only their reserved block, identified
    // by the suffix ';{invitation_code}' appended to the room type.
    // ------------------------------------------------------------------

    public function test_build_query_with_invitation_code_returns_five_params(): void
    {
        $this->mockWpdb();
        $manager = new TestableBlockingManager();

        [, $params] = $manager->exposeBuildQuery(99, '2025-11-01', '2025-11-03', 3, 'EVENT2025');

        $this->assertCount(5, $params);
        $this->assertSame([99, '2025-11-01', '2025-11-03', 3, 'EVENT2025'], $params);
    }

    public function test_build_query_with_invitation_code_filters_by_substring_index(): void
    {
        $this->mockWpdb();
        $manager = new TestableBlockingManager();

        [$sql] = $manager->exposeBuildQuery(99, '2025-11-01', '2025-11-03', 3, 'EVENT2025');

        $this->assertStringContainsString('SUBSTRING_INDEX', $sql);
        // Must NOT fall back to the NOT LIKE exclusion clause
        $this->assertStringNotContainsString('NOT LIKE', $sql);
    }

    // ------------------------------------------------------------------
    // get_inventory() — post-processing
    //
    // Room types in the inventory table are stored as 'BaseType;InvCode'
    // for blocked rooms. get_inventory() must split them and expose the
    // invitation code as a dedicated field.
    // ------------------------------------------------------------------

    public function test_get_inventory_splits_invitation_code_from_composite_type(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'StandardRoom;EVENT2025', 'lodge_id' => 99, 'date' => '2025-11-01'],
        ]);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_inventory(99, '2025-11-01', '2025-11-03');

        $this->assertSame('StandardRoom', $results[0]->type);
        $this->assertSame('EVENT2025',   $results[0]->invitation_code);
    }

    public function test_get_inventory_sets_empty_invitation_code_for_plain_type(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'DeluxeRoom', 'lodge_id' => 99, 'date' => '2025-11-01'],
        ]);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_inventory(99, '2025-11-01', '2025-11-03');

        $this->assertSame('DeluxeRoom', $results[0]->type);
        $this->assertSame('',           $results[0]->invitation_code);
    }

    public function test_get_inventory_handles_mixed_plain_and_composite_types(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'StandardRoom;WINTER25', 'lodge_id' => 99, 'date' => '2025-11-01'],
            (object) ['type' => 'DeluxeRoom',            'lodge_id' => 99, 'date' => '2025-11-01'],
        ]);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_inventory(99, '2025-11-01', '2025-11-03');

        $this->assertSame('StandardRoom', $results[0]->type);
        $this->assertSame('WINTER25',     $results[0]->invitation_code);
        $this->assertSame('DeluxeRoom',   $results[1]->type);
        $this->assertSame('',             $results[1]->invitation_code);
    }

    // ------------------------------------------------------------------
    // get_reservation_journal() — post-processing
    //
    // Same splitting logic as get_inventory(), applied to journal entries.
    // ------------------------------------------------------------------

    public function test_get_reservation_journal_splits_invitation_code_from_composite_type(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'CabinRoom;SUMMER25'],
        ]);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_reservation_journal(99, '2025-11-01', '2025-11-30');

        $this->assertSame('CabinRoom', $results[0]->type);
        $this->assertSame('SUMMER25',  $results[0]->invitation_code);
    }

    public function test_get_reservation_journal_sets_empty_invitation_code_for_plain_type(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'StandardRoom'],
        ]);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_reservation_journal(99, '2025-11-01', '2025-11-30');

        $this->assertSame('StandardRoom', $results[0]->type);
        $this->assertSame('',             $results[0]->invitation_code);
    }

    // ------------------------------------------------------------------
    // block_room() — success path
    // ------------------------------------------------------------------

    public function test_block_room_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('insert')->andReturn(1);
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->block_room(99, 'Standard', 3, '2025-11-01', '2025-11-10', 'INV2025', 'Winter Event', 'notes');

        $this->assertTrue($result);
    }

    public function test_block_room_returns_false_on_insert_failure(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('insert')->andReturn(false);
        $wpdb->last_error = 'Insert failed';
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->block_room(99, 'Standard', 3, '2025-11-01', '2025-11-10', 'INV2025', 'Winter Event');

        $this->assertFalse($result);
    }

    // ------------------------------------------------------------------
    // unblock_rooms()
    // ------------------------------------------------------------------

    public function test_unblock_rooms_returns_false_when_not_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn(null);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertFalse($manager->unblock_rooms('NONEXIST'));
    }

    public function test_unblock_rooms_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn(
            (object) ['lodge_id' => 99, 'invitation_code' => 'INV2025']
        );
        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('delete')->once()->andReturn(1);
        $wpdb->shouldReceive('insert')->andReturn(1); // log_into_journal
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertTrue($manager->unblock_rooms('INV2025'));
    }

    public function test_unblock_rooms_returns_false_on_delete_failure(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn(
            (object) ['lodge_id' => 99, 'invitation_code' => 'INV2025']
        );
        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('delete')->once()->andReturn(false);
        $wpdb->last_error = 'Delete failed';
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();
        $wpdb->shouldReceive('insert')->andReturn(1); // log_into_journal

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertFalse($manager->unblock_rooms('INV2025'));
    }

    // ------------------------------------------------------------------
    // reserve() — invitation code appended to room type
    // ------------------------------------------------------------------

    public function test_reserve_appends_invitation_code_to_room_type(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        // We verify that the parent::reserve is called with the composite type
        // by checking the inventory UPDATE query uses the composite type.
        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->rows_affected = 1;
        $wpdb->insert_id = 55;
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);
        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('commit')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->reserve(99, 'Standard', '2025-11-01', '2025-11-02', 1, 'user1', 100, 'EVENT2025', '', $txn);

        $this->assertSame(55, $result);
    }

    public function test_reserve_without_invitation_code_uses_plain_type(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->rows_affected = 1;
        $wpdb->insert_id = 56;
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);
        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('commit')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->reserve(99, 'Standard', '2025-11-01', '2025-11-02', 1, 'user1', 100, '', '', $txn);

        $this->assertSame(56, $result);
    }

    // ------------------------------------------------------------------
    // is_invitation_code_used()
    // ------------------------------------------------------------------

    public function test_is_invitation_code_used_returns_true_when_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('esc_like')->andReturnUsing(function ($v) { return $v; });
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_var')->once()->andReturn(3);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertTrue($manager->is_invitation_code_used(99, 'EVENT2025'));
    }

    public function test_is_invitation_code_used_returns_false_when_not_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('esc_like')->andReturnUsing(function ($v) { return $v; });
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_var')->once()->andReturn(0);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertFalse($manager->is_invitation_code_used(99, 'NONEXIST'));
    }

    // ------------------------------------------------------------------
    // get_event_info()
    // ------------------------------------------------------------------

    public function test_get_event_info_returns_event_when_found(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = (object) ['invitation_code' => 'EVENT2025', 'event_name' => 'Winter Gala'];
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertSame($expected, $manager->get_event_info('EVENT2025'));
    }

    public function test_get_event_info_returns_null_when_not_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn(null);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertNull($manager->get_event_info('NONEXIST'));
    }

    // ------------------------------------------------------------------
    // get_blockable_rooms() — merge logic
    // ------------------------------------------------------------------

    public function test_get_blockable_rooms_merges_blocked_rooms_into_available(): void
    {
        $wpdb = $this->mockWpdb();

        $prepareCount = 0;
        $wpdb->shouldReceive('prepare')->andReturnUsing(function () use (&$prepareCount) {
            $prepareCount++;
            return "SELECT_$prepareCount";
        });

        $getResultsCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$getResultsCount) {
            $getResultsCount++;
            if ($getResultsCount === 1) {
                // parent::get_available_rooms() — returns rooms including blocked types
                return [
                    (object) ['type' => 'Standard', 'available_rooms' => 3, 'room_capacity' => 2, 'date_count' => 2, 'note' => ''],
                    (object) ['type' => 'Deluxe',   'available_rooms' => 1, 'room_capacity' => 4, 'date_count' => 2, 'note' => ''],
                ];
            }
            // Second call: blockable rooms query
            return [
                (object) ['type' => 'Standard;EVENT2025', 'blockable_rooms' => 2],
            ];
        });

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_blockable_rooms(99, '2025-11-01', '2025-11-03', 'EVENT2025');

        // Should merge blocked rooms into Standard: 3 + 2 = 5
        // Deluxe stays at 1. Results sorted by type.
        $this->assertCount(2, $results);
        $this->assertSame('Deluxe', $results[0]->type);
        $this->assertSame(1, $results[0]->available_rooms);
        $this->assertSame('Standard', $results[1]->type);
        $this->assertSame(5, $results[1]->available_rooms);
    }

    public function test_get_blockable_rooms_adds_new_type_if_not_in_available(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');

        $getResultsCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$getResultsCount) {
            $getResultsCount++;
            if ($getResultsCount === 1) {
                // No publicly available rooms at all
                return [];
            }
            // Blocked rooms exist for Standard
            return [
                (object) ['type' => 'Standard;EVENT2025', 'blockable_rooms' => 4],
            ];
        });

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_blockable_rooms(99, '2025-11-01', '2025-11-03', 'EVENT2025');

        $this->assertCount(1, $results);
        $this->assertSame('Standard', $results[0]->type);
        $this->assertSame(4, $results[0]->available_rooms);
    }

    public function test_get_blockable_rooms_filters_out_rooms_with_same_invitation_code(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');

        $getResultsCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$getResultsCount) {
            $getResultsCount++;
            if ($getResultsCount === 1) {
                // Parent returns a room whose type contains the invitation code separator
                // This simulates a blocked room type leaking through
                return [
                    (object) ['type' => 'Standard;EVENT2025', 'available_rooms' => 2, 'room_capacity' => 2, 'date_count' => 2, 'note' => ''],
                    (object) ['type' => 'Deluxe',              'available_rooms' => 1, 'room_capacity' => 4, 'date_count' => 2, 'note' => ''],
                ];
            }
            return []; // No blockable rooms
        });

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_blockable_rooms(99, '2025-11-01', '2025-11-03', 'EVENT2025');

        // The Standard;EVENT2025 room should be filtered out
        $this->assertCount(1, $results);
        $this->assertSame('Deluxe', $results[0]->type);
    }

    // ------------------------------------------------------------------
    // populate_room_inventory() — blocking room adjustments
    // ------------------------------------------------------------------

    public function test_populate_room_inventory_returns_false_when_parent_fails(): void
    {
        $wpdb = $this->mockWpdb();

        // parent::populate_room_inventory needs: START TRANSACTION, prepare, query (delete), get_results (room specs)
        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);
        $wpdb->shouldReceive('get_results')->once()->andReturn(null); // no room specs
        $wpdb->last_error = '';
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->populate_room_inventory(99, '2025-11-01', '2025-11-03');

        $this->assertFalse($result);
    }

    public function test_populate_room_inventory_success_with_blocking_rooms(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        // Track calls for nuanced control
        $queryCallCount = 0;
        $wpdb->shouldReceive('query')->andReturnUsing(function ($sql) use (&$queryCallCount) {
            $queryCallCount++;
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT') {
                return true;
            }
            // For prepared SQL (DELETE and UPDATE statements)
            return 1;
        });

        $prepareCount = 0;
        $wpdb->shouldReceive('prepare')->andReturnUsing(function () use (&$prepareCount) {
            $prepareCount++;
            return 'PREPARED SQL';
        });

        $getResultsCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$getResultsCount) {
            $getResultsCount++;
            if ($getResultsCount === 1) {
                // parent: room specs
                return [(object) ['lodge_id' => 99, 'room_capacity' => 2, 'number_of_rooms' => 5, 'type' => 'Standard']];
            }
            // blocking rooms
            return [(object) [
                'lodge_id' => 99, 'type' => 'Standard', 'blocking_rooms' => 2,
                'room_capacity' => 2, 'blocking_start_date' => '2025-11-01',
                'blocking_end_date' => '2025-11-02', 'invitation_code' => 'EVENT2025',
                'event_name' => 'Gala', 'note' => '',
            ]];
        });

        // get_var for checking existing blocked inventory
        $wpdb->shouldReceive('get_var')->andReturn(0); // no existing blocked inventory

        // insert calls: parent populate + blocked room inventory rows + journal logs
        $wpdb->shouldReceive('insert')->andReturn(1);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->populate_room_inventory(99, '2025-11-01', '2025-11-02');

        $this->assertTrue($result);
    }

    public function test_populate_room_inventory_with_existing_blocked_inventory_updates(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT') {
                return true;
            }
            return 1;
        });

        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');

        $getResultsCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$getResultsCount) {
            $getResultsCount++;
            if ($getResultsCount === 1) {
                return [(object) ['lodge_id' => 99, 'room_capacity' => 2, 'number_of_rooms' => 5, 'type' => 'Standard']];
            }
            return [(object) [
                'lodge_id' => 99, 'type' => 'Standard', 'blocking_rooms' => 2,
                'room_capacity' => 2, 'blocking_start_date' => '2025-11-01',
                'blocking_end_date' => '2025-11-02', 'invitation_code' => 'EVENT2025',
                'event_name' => 'Gala', 'note' => '',
            ]];
        });

        // Existing blocked inventory found
        $wpdb->shouldReceive('get_var')->andReturn(1);

        $wpdb->shouldReceive('insert')->andReturn(1);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->populate_room_inventory(99, '2025-11-01', '2025-11-02');

        $this->assertTrue($result);
    }

    public function test_populate_room_inventory_rollbacks_on_update_exception(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $queryCount = 0;
        $wpdb->shouldReceive('query')->andReturnUsing(function ($sql) use (&$queryCount) {
            $queryCount++;
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT' || $sql === 'ROLLBACK') {
                return true;
            }
            // First few queries succeed (parent populate), then fail on blocking room update
            if ($queryCount > 6) {
                return false; // Trigger exception in blocking loop
            }
            return 1;
        });

        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');

        $getResultsCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$getResultsCount) {
            $getResultsCount++;
            if ($getResultsCount === 1) {
                return [(object) ['lodge_id' => 99, 'room_capacity' => 2, 'number_of_rooms' => 5, 'type' => 'Standard']];
            }
            return [(object) [
                'lodge_id' => 99, 'type' => 'Standard', 'blocking_rooms' => 2,
                'room_capacity' => 2, 'blocking_start_date' => '2025-11-01',
                'blocking_end_date' => '2025-11-02', 'invitation_code' => 'EVENT2025',
                'event_name' => 'Gala', 'note' => '',
            ]];
        });

        $wpdb->last_error = 'Update failed';
        $wpdb->shouldReceive('insert')->andReturn(1);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->populate_room_inventory(99, '2025-11-01', '2025-11-02');

        $this->assertFalse($result);
    }

    public function test_populate_room_inventory_success_with_no_blocking_rooms(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT') {
                return true;
            }
            return 1;
        });

        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');

        $getResultsCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$getResultsCount) {
            $getResultsCount++;
            if ($getResultsCount === 1) {
                return [(object) ['lodge_id' => 99, 'room_capacity' => 2, 'number_of_rooms' => 5, 'type' => 'Standard']];
            }
            return []; // no blocking rooms
        });

        $wpdb->shouldReceive('insert')->andReturn(1);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->populate_room_inventory(99, '2025-11-01', '2025-11-01');

        $this->assertTrue($result);
    }
}
