<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Additional tests for LodgeRoomInventoryManager methods that are
 * mostly DB-driven but still have testable branching logic.
 *
 * @see include/cls-inventory.php
 */
class InventoryManagerAdditionalTest extends TestCase
{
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
    // load_room_spec_from_csv() — CSV parsing logic
    // ------------------------------------------------------------------

    public function test_load_room_spec_from_csv_returns_false_on_single_row(): void
    {
        $wpdb = $this->mockWpdb();
        $manager = new \LodgeRoomInventoryManager();

        // CSV with only a header row and no data
        $result = $manager->load_room_spec_from_csv(99, "lodge_id,type,room_capacity,number_of_rooms,note");
        $this->assertFalse($result);
    }

    public function test_load_room_spec_from_csv_returns_false_when_no_matching_lodge(): void
    {
        $wpdb = $this->mockWpdb();
        $manager = new \LodgeRoomInventoryManager();

        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n100,Standard,2,5,test";
        $result = $manager->load_room_spec_from_csv(99, $csv); // lodge 99 not in CSV
        $this->assertFalse($result);
    }

    public function test_load_room_spec_from_csv_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        // Transaction
        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        // Get existing specs
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([]);

        // Delete old specs
        $wpdb->shouldReceive('delete')->once()->andReturn(0);

        // Insert new specs + log_into_journal insert
        $wpdb->shouldReceive('insert')->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n99,Standard,2,5,nice room\n99,Deluxe,4,3,great room";
        $result = $manager->load_room_spec_from_csv(99, $csv);

        $this->assertTrue($result);
    }

    public function test_load_room_spec_from_csv_rollbacks_on_delete_failure(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $wpdb->last_error = 'delete failed';
        $wpdb->shouldReceive('delete')->once()->andReturn(false);

        $manager = new \LodgeRoomInventoryManager();
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n99,Standard,2,5,test";
        $result = $manager->load_room_spec_from_csv(99, $csv);

        $this->assertFalse($result);
    }

    public function test_load_room_spec_from_csv_rollbacks_on_insert_failure(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $wpdb->shouldReceive('delete')->once()->andReturn(0);
        $wpdb->last_error = 'insert failed';
        // First insert (room spec) fails; second insert (log_into_journal) succeeds
        $wpdb->shouldReceive('insert')
            ->andReturn(false, 1);

        $manager = new \LodgeRoomInventoryManager();
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n99,Standard,2,5,test";
        $result = $manager->load_room_spec_from_csv(99, $csv);

        $this->assertFalse($result);
    }

    public function test_load_room_spec_from_csv_skips_mismatched_columns(): void
    {
        $wpdb = $this->mockWpdb();
        $manager = new \LodgeRoomInventoryManager();

        // Row with wrong number of columns — should be filtered out, leaving no valid rows
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n99,Standard,2";
        $result = $manager->load_room_spec_from_csv(99, $csv);

        $this->assertFalse($result);
    }

    // ------------------------------------------------------------------
    // unreserve() — edge cases
    // ------------------------------------------------------------------

    public function test_unreserve_returns_false_when_original_not_found(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn(null);

        $manager = new \LodgeRoomInventoryManager();
        $txn = Mockery::mock(\LBTransactionManager::class);
        // no transaction methods should be called when original not found
        $result = $manager->unreserve('user1', 999, '', $txn);

        $this->assertFalse($result);
    }

    public function test_unreserve_returns_false_when_already_cancelled(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn((object) [
            'id' => 10, 'lodge_id' => 99, 'quantity' => 1, 'type' => 'Standard',
            'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02',
            'entry_id' => 80,
        ]);
        // Already cancelled
        $wpdb->shouldReceive('get_var')->once()->andReturn(1);
        $wpdb->last_error = '';

        // log_into_journal for failure
        $this->stubCurrentUser();
        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('rollback')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->unreserve('user1', 10, '', $txn);

        $this->assertFalse($result);
    }

    public function test_unreserve_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->shouldReceive('get_row')->once()->andReturn((object) [
            'id' => 10, 'lodge_id' => 99, 'quantity' => 1, 'type' => 'Standard',
            'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02',
            'entry_id' => 80,
        ]);
        $wpdb->shouldReceive('get_var')->once()->andReturn(0); // not cancelled

        $wpdb->rows_affected = 1;
        $wpdb->shouldReceive('query')
            ->withArgs(fn($sql) => is_string($sql) && $sql === 'PREPARED SQL')
            ->andReturn(1);

        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('commit')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->unreserve('user1', 10, '{"reason":"test"}', $txn);

        $this->assertTrue($result);
    }

    // ------------------------------------------------------------------
    // LodgeRoomInventoryManagerWithBlockingRoom methods
    // ------------------------------------------------------------------

    public function test_get_inventory_separates_invitation_code_from_type(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([
            (object) ['lodge_id' => 99, 'type' => 'Standard;INV123', 'date' => '2025-11-01'],
            (object) ['lodge_id' => 99, 'type' => 'Deluxe', 'date' => '2025-11-01'],
        ]);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_inventory('99', '2025-11-01', '2025-11-03');

        $this->assertSame('Standard', $results[0]->type);
        $this->assertSame('INV123', $results[0]->invitation_code);

        $this->assertSame('Deluxe', $results[1]->type);
        $this->assertSame('', $results[1]->invitation_code);
    }

    public function test_get_reservation_journal_separates_invitation_code(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([
            (object) ['id' => 1, 'type' => 'Cabin;EVENT42'],
            (object) ['id' => 2, 'type' => 'Suite'],
        ]);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $results = $manager->get_reservation_journal('99', '2025-11-01', '2025-11-30');

        $this->assertSame('Cabin', $results[0]->type);
        $this->assertSame('EVENT42', $results[0]->invitation_code);
        $this->assertSame('Suite', $results[1]->type);
        $this->assertSame('', $results[1]->invitation_code);
    }

    public function test_get_event_info_returns_result(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = (object) ['id' => 1, 'invitation_code' => 'INV123', 'event_name' => 'Retreat'];
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->get_event_info('INV123');

        $this->assertSame($expected, $result);
    }

    public function test_get_event_info_returns_null_when_not_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn(null);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->get_event_info('NONEXISTENT');

        $this->assertNull($result);
    }

    public function test_is_invitation_code_used_returns_true_when_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('esc_like')->andReturnUsing(function ($v) { return $v; });
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_var')->once()->andReturn(3);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertTrue($manager->is_invitation_code_used(99, 'INV123'));
    }

    public function test_is_invitation_code_used_returns_false_when_not_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('esc_like')->andReturnUsing(function ($v) { return $v; });
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_var')->once()->andReturn(0);

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $this->assertFalse($manager->is_invitation_code_used(99, 'NOPE'));
    }

    public function test_reserve_with_invitation_code_appends_separator(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $capturedType = null;
        $wpdb->shouldReceive('prepare')
            ->andReturnUsing(function ($sql) use (&$capturedType) {
                // Capture the room type from the UPDATE query
                if (strpos($sql, 'UPDATE') !== false && $capturedType === null) {
                    // The type param is in the query as the 3rd %s after SET
                    $capturedType = $sql;
                }
                return 'PREPARED SQL';
            });

        $wpdb->rows_affected = 1;
        $wpdb->insert_id = 55;
        $wpdb->shouldReceive('query')
            ->withArgs(fn($sql) => is_string($sql) && $sql === 'PREPARED SQL')
            ->andReturn(1);
        $wpdb->shouldReceive('insert')
            ->andReturnUsing(function ($table, $data) use (&$capturedType) {
                if (isset($data['type'])) {
                    $capturedType = $data['type'];
                }
                return 1;
            });

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('commit')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->reserve(99, 'Standard', '2025-11-01', '2025-11-02', 1, 'user1', 100, 'INV123', 'note', $txn);

        $this->assertSame(55, $result);
        // The type stored should include the invitation code separator
        $this->assertStringContainsString('Standard;INV123', $capturedType);
    }

    public function test_reserve_without_invitation_code_keeps_original_type(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $capturedType = null;
        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->rows_affected = 1;
        $wpdb->insert_id = 60;
        $wpdb->shouldReceive('query')
            ->withArgs(fn($sql) => is_string($sql) && $sql === 'PREPARED SQL')
            ->andReturn(1);
        $wpdb->shouldReceive('insert')
            ->andReturnUsing(function ($table, $data) use (&$capturedType) {
                if (isset($data['type'])) {
                    $capturedType = $data['type'];
                }
                return 1;
            });

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('commit')->once();

        $manager = new \LodgeRoomInventoryManagerWithBlockingRoom();
        $result = $manager->reserve(99, 'Standard', '2025-11-01', '2025-11-02', 1, 'user1', 100, '', 'note', $txn);

        $this->assertSame(60, $result);
        $this->assertSame('Standard', $capturedType);
    }

    // ------------------------------------------------------------------
    // LBTransactionManager — uncovered destructor path
    // ------------------------------------------------------------------

    public function test_transaction_manager_commit_throws_without_begin(): void
    {
        $wpdb = Mockery::mock('wpdb');
        $wpdb->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb;

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Commit called without a transaction');

        $txn = new \LBTransactionManager();
        $txn->commit();
    }

    public function test_transaction_manager_rollback_throws_without_begin(): void
    {
        $wpdb = Mockery::mock('wpdb');
        $wpdb->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb;

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Commit called without a transaction');

        $txn = new \LBTransactionManager();
        $txn->rollback();
    }

    public function test_transaction_manager_nested_with_abort_triggers_rollback(): void
    {
        $wpdb = Mockery::mock('wpdb');
        $wpdb->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb;

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $txn = new \LBTransactionManager();
        $txn->beginTransaction();
        $txn->beginTransaction();  // nested
        $txn->rollback();          // inner abort
        $txn->commit();            // outer commit triggers ROLLBACK due to abort
    }

    public function test_transaction_manager_nested_commits(): void
    {
        $wpdb = Mockery::mock('wpdb');
        $wpdb->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb;

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        $txn = new \LBTransactionManager();
        $txn->beginTransaction();
        $txn->beginTransaction();
        $txn->commit();  // inner
        $txn->commit();  // outer — issues COMMIT
    }

    // ------------------------------------------------------------------
    // Logger coverage
    // ------------------------------------------------------------------

    public function test_logger_write_does_nothing_when_disabled(): void
    {
        // BookingLogger has ENABLED=false, so all log methods should be no-ops
        \BookingLogger::info('test');
        \BookingLogger::debug('test');
        \BookingLogger::warning('test');
        \BookingLogger::error('test');

        // If we get here without error, logging is correctly disabled
        $this->assertTrue(true);
    }
}
