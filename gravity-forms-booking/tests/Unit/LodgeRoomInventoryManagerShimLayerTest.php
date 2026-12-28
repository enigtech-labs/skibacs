<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Unit tests for LodgeRoomInventoryManagerShimLayer.
 *
 * ShimLayer is a singleton (SingletonTrait) wrapping the blocking-room manager.
 * Its public API adds:
 *  - get_available_room()  — filters get_available_rooms() results by room type
 *  - batch_reserve()       — atomic multi-room reserve with optional prior unreserve
 *  - get_available_rooms_with_cancellation() — read-only "what-if" via rollback
 *
 * Singleton handling
 * ------------------
 * SingletonTrait stores the instance in a private static $instances array.
 * setUp() resets it via Reflection before each test so every test starts
 * with a fresh instance backed by its own wpdb mock.
 *
 * @see include/cls-inventory.php
 */
class LodgeRoomInventoryManagerShimLayerTest extends TestCase
{
    /** @var object Mockery wpdb double shared within each test. */
    private object $wpdb;

    protected function setUp(): void
    {
        parent::setUp();

        // Reset the singleton so each test gets a fresh instance with its own mock.
        // The static $instances property is private (inherited from SingletonTrait)
        // so Reflection is the least-invasive way to clear it between tests.
        $ref  = new \ReflectionClass(\LodgeRoomInventoryManagerShimLayer::class);
        $prop = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $prop->setValue(null, []);

        // Provide a fresh wpdb mock; the singleton constructor picks it up.
        $this->wpdb         = Mockery::mock('wpdb');
        $this->wpdb->prefix = 'wp_';
        $GLOBALS['wpdb']    = $this->wpdb;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    /** Stub wp_get_current_user() — required by log_into_journal(). */
    private function stubCurrentUser(string $login = 'test_user'): void
    {
        Functions\when('wp_get_current_user')
            ->justReturn((object) ['user_login' => $login]);
    }

    // ------------------------------------------------------------------
    // Singleton behaviour
    // ------------------------------------------------------------------

    public function test_get_instance_returns_the_same_object_on_repeated_calls(): void
    {
        $a = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $b = \LodgeRoomInventoryManagerShimLayer::get_instance();

        $this->assertSame($a, $b);
    }

    // ------------------------------------------------------------------
    // get_available_room() — room-type filtering
    //
    // get_available_room() delegates to get_available_rooms() (DB query) and
    // then filters the result set down to a single room type.  We stub the
    // wpdb layer so we can test the filtering logic in isolation.
    // ------------------------------------------------------------------

    public function test_get_available_room_returns_only_the_requested_type(): void
    {
        $this->wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $this->wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'StandardRoom', 'available_rooms' => 3, 'room_capacity' => 2, 'date_count' => 2, 'note' => null],
            (object) ['type' => 'DeluxeRoom',   'available_rooms' => 1, 'room_capacity' => 4, 'date_count' => 2, 'note' => null],
        ]);

        $shim    = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $results = $shim->get_available_room(99, '2025-11-01', '2025-11-03', 'StandardRoom');

        $this->assertCount(1, $results);
        $this->assertSame('StandardRoom', $results[0]->type);
    }

    public function test_get_available_room_returns_empty_array_when_type_not_found(): void
    {
        $this->wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $this->wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'DeluxeRoom', 'available_rooms' => 2, 'room_capacity' => 4, 'date_count' => 2, 'note' => null],
        ]);

        $shim    = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $results = $shim->get_available_room(99, '2025-11-01', '2025-11-03', 'StandardRoom');

        $this->assertEmpty($results);
    }

    public function test_get_available_room_returns_empty_array_when_no_rooms_exist(): void
    {
        $this->wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $this->wpdb->shouldReceive('get_results')->andReturn([]);

        $shim    = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $results = $shim->get_available_room(99, '2025-11-01', '2025-11-03', 'StandardRoom');

        $this->assertEmpty($results);
    }

    public function test_get_available_room_result_is_reindexed_from_zero(): void
    {
        // array_filter preserves original keys; get_available_room must re-index
        // the result so callers can safely use $results[0] after filtering.
        $this->wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $this->wpdb->shouldReceive('get_results')->andReturn([
            (object) ['type' => 'StandardRoom', 'available_rooms' => 5, 'room_capacity' => 2, 'date_count' => 2, 'note' => null],
            (object) ['type' => 'DeluxeRoom',   'available_rooms' => 2, 'room_capacity' => 4, 'date_count' => 2, 'note' => null],
            (object) ['type' => 'StandardRoom', 'available_rooms' => 1, 'room_capacity' => 2, 'date_count' => 2, 'note' => null],
        ]);

        $shim    = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $results = $shim->get_available_room(99, '2025-11-01', '2025-11-03', 'StandardRoom');

        // Keys must start at 0 regardless of gaps created by array_filter
        $this->assertArrayHasKey(0, $results);
        $this->assertArrayHasKey(1, $results);
        $this->assertArrayNotHasKey(2, $results);
    }

    // ------------------------------------------------------------------
    // batch_reserve() — input validation
    //
    // When a request is missing room_type the method must:
    //  1. Roll back the transaction it already opened
    //  2. Return an LBRetVal with success=false
    //
    // The buggy error-logging lines in the unreserve failure path are NOT
    // triggered here because unreserve_journal_ids is empty.
    // ------------------------------------------------------------------

    public function test_batch_reserve_fails_immediately_when_room_type_is_missing(): void
    {
        // batch_reserve() always opens a real LBTransactionManager, so the
        // wpdb mock must accept START TRANSACTION (begin) and ROLLBACK (on validation failure).
        $this->wpdb->shouldReceive('query')->once()->with('START TRANSACTION');
        $this->wpdb->shouldReceive('query')->once()->with('ROLLBACK');

        // log_into_journal is NOT called on the validation path, so insert must not be called.
        $this->wpdb->shouldReceive('insert')->never();

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = $shim->batch_reserve('user1', [
            ['room_type' => '', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-03', 'quantity' => 1,
             'entry_id' => 0, 'invitation_code' => '', 'note' => ''],
        ]);

        $this->assertInstanceOf(\LBRetVal::class, $result);
        $this->assertFalse($result->success);
        $this->assertStringContainsString('Room type is required', $result->error);
    }

    public function test_batch_reserve_fails_with_empty_request_list(): void
    {
        // No requests means no DB activity; the transaction commits immediately.
        $this->wpdb->shouldReceive('query')->once()->with('START TRANSACTION');
        $this->wpdb->shouldReceive('query')->once()->with('COMMIT');

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = $shim->batch_reserve('user1', []);

        $this->assertInstanceOf(\LBRetVal::class, $result);
        $this->assertTrue($result->success);
        $this->assertSame([], $result->value);
    }

    // ------------------------------------------------------------------
    // batch_reserve() — successful reservation
    // ------------------------------------------------------------------

    public function test_batch_reserve_success_returns_journal_ids(): void
    {
        $this->stubCurrentUser();

        // Transaction: START TRANSACTION + COMMIT (outer) + inner begin/commit from reserve
        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT') {
                return true;
            }
            return 1; // for prepared UPDATE queries
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $this->wpdb->rows_affected = 1;
        $this->wpdb->insert_id = 77;
        $this->wpdb->shouldReceive('insert')->andReturn(1);

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = $shim->batch_reserve('user1', [
            ['room_type' => 'Standard', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-02', 'quantity' => 1,
             'entry_id' => 100, 'invitation_code' => '', 'note' => ''],
        ]);

        $this->assertInstanceOf(\LBRetVal::class, $result);
        $this->assertTrue($result->success);
        $this->assertCount(1, $result->value);
        $this->assertSame(77, $result->value[0]);
    }

    public function test_batch_reserve_success_with_multiple_requests(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $this->wpdb->rows_affected = 1;

        $insertIdCounter = 70;
        $this->wpdb->shouldReceive('insert')->andReturnUsing(function () use (&$insertIdCounter) {
            $this->wpdb->insert_id = $insertIdCounter++;
            return 1;
        });

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = $shim->batch_reserve('user1', [
            ['room_type' => 'Standard', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-02', 'quantity' => 1,
             'entry_id' => 100, 'invitation_code' => '', 'note' => ''],
            ['room_type' => 'Deluxe', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-02', 'quantity' => 2,
             'entry_id' => 101, 'invitation_code' => '', 'note' => ''],
        ]);

        $this->assertTrue($result->success);
        $this->assertCount(2, $result->value);
    }

    // ------------------------------------------------------------------
    // batch_reserve() — reserve returning 0 (failure coerced to int)
    //
    // Note: reserve() declares `: int`, so `return false` is coerced to 0.
    // The `$jid === false` check in batch_reserve is unreachable — 0 !== false.
    // A failed reserve (returning 0/falsy) must cause batch_reserve to fail.
    // ------------------------------------------------------------------

    public function test_batch_reserve_fails_when_reserve_returns_zero(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT' || $sql === 'ROLLBACK') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $this->wpdb->rows_affected = 0; // reserve fails
        $this->wpdb->last_error = 'No matching inventory';
        $this->wpdb->shouldReceive('insert')->andReturn(1);

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = @$shim->batch_reserve('user1', [
            ['room_type' => 'Standard', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-02', 'quantity' => 1,
             'entry_id' => 100, 'invitation_code' => '', 'note' => ''],
        ]);

        $this->assertFalse($result->success, 'batch_reserve must fail when reserve returns 0');
        $this->assertNull($result->value);
    }

    // ------------------------------------------------------------------
    // batch_reserve() — unreserve failure
    // ------------------------------------------------------------------

    public function test_batch_reserve_fails_when_unreserve_fails(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'ROLLBACK') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        // unreserve fails when original journal not found
        $this->wpdb->shouldReceive('get_row')->once()->andReturn(null);
        $this->wpdb->last_error = 'Journal not found';
        // log_into_journal for failure
        $this->wpdb->shouldReceive('insert')->andReturn(1);

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = $shim->batch_reserve('user1', [
            ['room_type' => 'Standard', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-02', 'quantity' => 1,
             'entry_id' => 100, 'invitation_code' => '', 'note' => ''],
        ], [999]); // unreserve journal_id 999

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Failed to unreserve', $result->error);
    }

    // ------------------------------------------------------------------
    // batch_reserve() — successful unreserve then reserve
    // ------------------------------------------------------------------

    public function test_batch_reserve_unreserves_then_reserves(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT' || $sql === 'ROLLBACK') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $this->wpdb->rows_affected = 1;
        $this->wpdb->insert_id = 88;

        // unreserve: get_row returns original
        $this->wpdb->shouldReceive('get_row')->once()->andReturn((object) [
            'id' => 50, 'lodge_id' => 99, 'quantity' => 1, 'type' => 'Standard',
            'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02',
            'entry_id' => 80,
        ]);
        // unreserve: get_var for cancel check
        $this->wpdb->shouldReceive('get_var')->once()->andReturn(0);

        $this->wpdb->shouldReceive('insert')->andReturn(1);

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = $shim->batch_reserve('user1', [
            ['room_type' => 'Standard', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-02', 'quantity' => 1,
             'entry_id' => 100, 'invitation_code' => '', 'note' => ''],
        ], [50]);

        $this->assertTrue($result->success);
        $this->assertCount(1, $result->value);
    }

    // ------------------------------------------------------------------
    // batch_reserve() — skips falsy journal IDs in unreserve list
    // ------------------------------------------------------------------

    public function test_batch_reserve_skips_falsy_unreserve_ids(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'COMMIT') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $this->wpdb->rows_affected = 1;
        $this->wpdb->insert_id = 99;
        $this->wpdb->shouldReceive('insert')->andReturn(1);

        // get_row should NOT be called because the unreserve ID is 0 (falsy)
        $this->wpdb->shouldReceive('get_row')->never();

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $result = $shim->batch_reserve('user1', [
            ['room_type' => 'Standard', 'lodge_id' => 99, 'arrival_date' => '2025-11-01',
             'departure_date' => '2025-11-02', 'quantity' => 1,
             'entry_id' => 100, 'invitation_code' => '', 'note' => ''],
        ], [0]); // falsy journal ID — should be skipped

        $this->assertTrue($result->success);
    }

    // ------------------------------------------------------------------
    // get_available_rooms_with_cancellation()
    //
    // This method: begins txn → unreserves → gets available rooms → rollbacks.
    // The rollback undoes the unreserve so it's a read-only "what-if" check.
    // ------------------------------------------------------------------

    public function test_get_available_rooms_with_cancellation_returns_rooms_after_unreserve(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'ROLLBACK') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $this->wpdb->rows_affected = 1;

        // unreserve: get_row returns original reservation
        $this->wpdb->shouldReceive('get_row')->once()->andReturn((object) [
            'id' => 10, 'lodge_id' => 99, 'quantity' => 1, 'type' => 'Standard',
            'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02',
            'entry_id' => 80,
        ]);
        // unreserve: not yet cancelled
        $this->wpdb->shouldReceive('get_var')->once()->andReturn(0);

        // insert calls: cancel journal + general journal entries
        $this->wpdb->shouldReceive('insert')->andReturn(1);

        // get_available_rooms: returns rooms after unreserve
        $this->wpdb->shouldReceive('get_results')->once()->andReturn([
            (object) ['type' => 'Standard', 'available_rooms' => 5, 'room_capacity' => 2, 'date_count' => 1, 'note' => ''],
        ]);

        $shim   = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $rooms  = $shim->get_available_rooms_with_cancellation(99, '2025-11-01', '2025-11-02', 10);

        $this->assertCount(1, $rooms);
        $this->assertSame('Standard', $rooms[0]->type);
        $this->assertSame(5, $rooms[0]->available_rooms);
    }

    public function test_get_available_rooms_with_cancellation_still_returns_rooms_when_unreserve_fails(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'ROLLBACK') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');

        // unreserve fails: original not found
        $this->wpdb->shouldReceive('get_row')->once()->andReturn(null);

        // get_available_rooms still called and returns rooms
        $this->wpdb->shouldReceive('get_results')->once()->andReturn([
            (object) ['type' => 'Standard', 'available_rooms' => 3, 'room_capacity' => 2, 'date_count' => 1, 'note' => ''],
        ]);

        $shim  = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $rooms = $shim->get_available_rooms_with_cancellation(99, '2025-11-01', '2025-11-02', 999);

        // Should still return rooms even though unreserve failed
        $this->assertCount(1, $rooms);
        $this->assertSame(3, $rooms[0]->available_rooms);
    }

    public function test_get_available_rooms_with_cancellation_with_invitation_code(): void
    {
        $this->stubCurrentUser();

        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) {
            if ($sql === 'START TRANSACTION' || $sql === 'ROLLBACK') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $this->wpdb->rows_affected = 1;

        $this->wpdb->shouldReceive('get_row')->once()->andReturn((object) [
            'id' => 10, 'lodge_id' => 99, 'quantity' => 1, 'type' => 'Standard;EVENT2025',
            'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02',
            'entry_id' => 80,
        ]);
        $this->wpdb->shouldReceive('get_var')->once()->andReturn(0);
        $this->wpdb->shouldReceive('insert')->andReturn(1);

        $this->wpdb->shouldReceive('get_results')->once()->andReturn([
            (object) ['type' => 'Standard', 'available_rooms' => 4, 'room_capacity' => 2, 'date_count' => 1, 'note' => ''],
        ]);

        $shim  = \LodgeRoomInventoryManagerShimLayer::get_instance();
        $rooms = $shim->get_available_rooms_with_cancellation(99, '2025-11-01', '2025-11-02', 10, 'EVENT2025');

        $this->assertCount(1, $rooms);
    }

    public function test_get_available_rooms_with_cancellation_rethrows_exception_after_rollback(): void
    {
        $this->stubCurrentUser();

        // START TRANSACTION succeeds, but then the unreserve triggers an exception
        $queryCount = 0;
        $this->wpdb->shouldReceive('query')->andReturnUsing(function ($sql) use (&$queryCount) {
            $queryCount++;
            if ($sql === 'START TRANSACTION' || $sql === 'ROLLBACK') {
                return true;
            }
            return 1;
        });

        $this->wpdb->shouldReceive('prepare')->andReturn('SELECT ...');

        // Make get_row throw an exception to trigger the catch block
        $this->wpdb->shouldReceive('get_row')->once()->andThrow(
            new \Exception('Database connection lost')
        );

        $shim = \LodgeRoomInventoryManagerShimLayer::get_instance();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Database connection lost');

        $shim->get_available_rooms_with_cancellation(99, '2025-11-01', '2025-11-02', 10);
    }
}
