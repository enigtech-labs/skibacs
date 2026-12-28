<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Test-only subclass that exposes protected methods of LodgeRoomInventoryManager
 * as public so they can be called directly in unit tests without Reflection.
 */
class TestableInventoryManager extends \LodgeRoomInventoryManager
{
    public function exposeCreateDateRange(string $start_date, string $end_date): array
    {
        return parent::create_date_range($start_date, $end_date);
    }

    public function exposeComposeExtraLog(array $extra_log, $note): array
    {
        return parent::compose_extra_log($extra_log, $note);
    }

    public function exposeBuildQuery(int $lodge_id, string $first_night, string $last_night, int $num_days): array
    {
        return parent::build_query($lodge_id, $first_night, $last_night, $num_days);
    }
}

/**
 * Unit tests for LodgeRoomInventoryManager.
 *
 * Coverage targets
 * ----------------
 * - create_date_range()   — pure PHP date arithmetic, no DB
 * - compose_extra_log()   — pure PHP JSON merge logic, no DB
 * - get_room_spec_table() / get_reservation_journal_table() — table-name construction
 * - log_into_journal()    — requires wpdb mock + wp_get_current_user() stub
 *
 * All DB-heavy methods (reserve, unreserve, recalculate_available_rooms, …)
 * are candidates for integration tests against a real database; they are not
 * covered here because mocking every wpdb call they make produces brittle tests
 * that duplicate the implementation rather than verifying behaviour.
 *
 * @see include/cls-inventory.php
 */
class LodgeRoomInventoryManagerTest extends TestCase
{
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** Create a Mockery wpdb double and register it as the global. */
    private function mockWpdb(): object
    {
        $wpdb         = Mockery::mock('wpdb');
        $wpdb->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb;
        return $wpdb;
    }

    /** Stub wp_get_current_user() — required by log_into_journal(). */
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
    // create_date_range()
    // ------------------------------------------------------------------

    public function test_create_date_range_returns_every_date_inclusive(): void
    {
        $this->mockWpdb();
        $manager = new TestableInventoryManager();

        $dates = $manager->exposeCreateDateRange('2025-11-01', '2025-11-03');

        $this->assertSame(['2025-11-01', '2025-11-02', '2025-11-03'], $dates);
    }

    public function test_create_date_range_single_day_returns_one_element(): void
    {
        $this->mockWpdb();
        $manager = new TestableInventoryManager();

        $dates = $manager->exposeCreateDateRange('2025-12-25', '2025-12-25');

        $this->assertCount(1, $dates);
        $this->assertSame('2025-12-25', $dates[0]);
    }

    public function test_create_date_range_spans_month_boundary(): void
    {
        $this->mockWpdb();
        $manager = new TestableInventoryManager();

        $dates = $manager->exposeCreateDateRange('2025-12-30', '2026-01-02');

        $this->assertSame(
            ['2025-12-30', '2025-12-31', '2026-01-01', '2026-01-02'],
            $dates
        );
    }

    // ------------------------------------------------------------------
    // compose_extra_log()
    // ------------------------------------------------------------------

    public function test_compose_extra_log_merges_valid_json_note(): void
    {
        $this->mockWpdb();
        $manager = new TestableInventoryManager();

        $result = $manager->exposeComposeExtraLog(
            ['room_type' => 'Standard', 'quantity' => 2],
            '{"guests": 4, "party_name": "Smith"}'
        );

        // Original keys must be preserved
        $this->assertSame('Standard', $result['room_type']);
        $this->assertSame(2, $result['quantity']);
        // JSON note keys must be merged in
        $this->assertSame(4, $result['guests']);
        $this->assertSame('Smith', $result['party_name']);
        // No 'note' key because the note was valid JSON
        $this->assertArrayNotHasKey('note', $result);
    }

    public function test_compose_extra_log_adds_note_key_for_plain_string(): void
    {
        $this->mockWpdb();
        $manager = new TestableInventoryManager();

        $result = $manager->exposeComposeExtraLog(
            ['room_type' => 'Standard'],
            'Special request: quiet room please'
        );

        $this->assertSame('Special request: quiet room please', $result['note']);
        $this->assertSame('Standard', $result['room_type']);
    }

    public function test_compose_extra_log_adds_note_key_for_empty_string(): void
    {
        $this->mockWpdb();
        $manager = new TestableInventoryManager();

        $result = $manager->exposeComposeExtraLog(['room_type' => 'Standard'], '');

        $this->assertSame('', $result['note']);
    }

    // ------------------------------------------------------------------
    // Table name construction
    // ------------------------------------------------------------------

    public function test_get_room_spec_table_includes_wpdb_prefix(): void
    {
        $this->mockWpdb();
        $manager = new \LodgeRoomInventoryManager();

        $this->assertSame('wp_lrim_room_specifications', $manager->get_room_spec_table());
    }

    public function test_get_reservation_journal_table_includes_wpdb_prefix(): void
    {
        $this->mockWpdb();
        $manager = new \LodgeRoomInventoryManager();

        $this->assertSame('wp_lrim_reservation_journal', $manager->get_reservation_journal_table());
    }

    // ------------------------------------------------------------------
    // log_into_journal()
    // ------------------------------------------------------------------

    public function test_log_into_journal_returns_successful_retval_on_insert(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser('admin');
        $wpdb->shouldReceive('insert')->once()->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $result  = $manager->log_into_journal([
            'lodge_id' => 99,
            'action'   => 'test_action',
            'extra'    => 'some data',
        ]);

        $this->assertInstanceOf(\LBRetVal::class, $result);
        $this->assertTrue($result->success);
    }

    public function test_log_into_journal_serialises_array_extra_to_json(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $captured = null;
        $wpdb->shouldReceive('insert')
            ->once()
            ->withArgs(function (string $table, array $data) use (&$captured) {
                $captured = $data;
                return true;
            })
            ->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $manager->log_into_journal([
            'lodge_id' => 99,
            'action'   => 'reserve',
            'extra'    => ['room_type' => 'Standard', 'quantity' => 2],
        ]);

        $this->assertIsString($captured['extra']);
        $this->assertSame(
            ['room_type' => 'Standard', 'quantity' => 2],
            json_decode($captured['extra'], true)
        );
    }

    public function test_log_into_journal_returns_failure_retval_when_insert_fails(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();
        $wpdb->last_error = 'Duplicate entry for key PRIMARY';
        $wpdb->shouldReceive('insert')->once()->andReturn(false);

        $manager = new \LodgeRoomInventoryManager();
        $result  = $manager->log_into_journal([
            'lodge_id' => 99,
            'action'   => 'reserve',
            'extra'    => 'data',
        ]);

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Duplicate entry', $result->error);
    }

    // ------------------------------------------------------------------
    // build_query()
    // ------------------------------------------------------------------

    public function test_build_query_returns_sql_and_four_params(): void
    {
        $this->mockWpdb();
        $manager = new TestableInventoryManager();

        [$sql, $params] = $manager->exposeBuildQuery(99, '2025-11-01', '2025-11-03', 3);

        $this->assertCount(4, $params);
        $this->assertSame([99, '2025-11-01', '2025-11-03', 3], $params);
        $this->assertStringContainsString('available_inventory', $sql);
        $this->assertStringContainsString('LEFT JOIN', $sql);
    }

    // ------------------------------------------------------------------
    // get_inventory()
    // ------------------------------------------------------------------

    public function test_get_inventory_returns_results_from_db(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = [
            (object) ['lodge_id' => 99, 'type' => 'Standard', 'date' => '2025-11-01'],
        ];
        $wpdb->shouldReceive('prepare')->once()->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManager();
        $results = $manager->get_inventory('99', '2025-11-01', '2025-11-03');

        $this->assertSame($expected, $results);
    }

    public function test_get_inventory_sanitizes_lodge_id(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')
            ->once()
            ->withArgs(function (string $sql) {
                // lodge_id should be sanitized: "99,100" kept, non-digits stripped
                return strpos($sql, '99,100') !== false;
            })
            ->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn([]);

        $manager = new \LodgeRoomInventoryManager();
        $manager->get_inventory('99,100', '2025-11-01', '2025-11-03');
    }

    // ------------------------------------------------------------------
    // get_reservation_journal()
    // ------------------------------------------------------------------

    public function test_get_reservation_journal_returns_results(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = [(object) ['id' => 1, 'type' => 'Standard']];
        $wpdb->shouldReceive('prepare')->once()->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManager();
        $results = $manager->get_reservation_journal('99', '2025-11-01', '2025-11-30');

        $this->assertSame($expected, $results);
    }

    // ------------------------------------------------------------------
    // get_general_journal()
    // ------------------------------------------------------------------

    public function test_get_general_journal_without_lodge_id_queries_all(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = [(object) ['id' => 1, 'action' => 'reserve']];
        $wpdb->shouldReceive('prepare')
            ->once()
            ->withArgs(function (string $sql) {
                // Without lodge_id, query should NOT contain "lodge_id in"
                return strpos($sql, 'lodge_id in') === false;
            })
            ->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManager();
        $results = $manager->get_general_journal('2025-11-01', '2025-11-30');

        $this->assertSame($expected, $results);
    }

    public function test_get_general_journal_with_lodge_id_filters_by_lodge(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = [(object) ['id' => 1, 'action' => 'reserve']];
        $wpdb->shouldReceive('prepare')
            ->once()
            ->withArgs(function (string $sql) {
                return strpos($sql, 'lodge_id in') !== false;
            })
            ->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManager();
        $results = $manager->get_general_journal('2025-11-01', '2025-11-30', '99');

        $this->assertSame($expected, $results);
    }

    // ------------------------------------------------------------------
    // get_room_types() / get_room_specifications()
    // ------------------------------------------------------------------

    public function test_get_room_types_returns_results(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = [(object) ['type' => 'Standard', 'room_capacity' => 2]];
        $wpdb->shouldReceive('prepare')->once()->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManager();
        $this->assertSame($expected, $manager->get_room_types(99));
    }

    public function test_get_room_specifications_returns_results(): void
    {
        $wpdb = $this->mockWpdb();
        $expected = [(object) ['id' => 1, 'type' => 'Standard']];
        $wpdb->shouldReceive('prepare')->once()->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn($expected);

        $manager = new \LodgeRoomInventoryManager();
        $this->assertSame($expected, $manager->get_room_specifications(99));
    }

    // ------------------------------------------------------------------
    // get_available_rooms()
    // ------------------------------------------------------------------

    public function test_get_available_rooms_decodes_json_note(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->once()->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn([
            (object) ['type' => 'Standard', 'available_rooms' => 3, 'room_capacity' => 2, 'date_count' => 2, 'note' => '{"min_stay":2}'],
        ]);

        $manager = new \LodgeRoomInventoryManager();
        $results = $manager->get_available_rooms(99, '2025-11-01', '2025-11-03');

        $this->assertCount(1, $results);
        $this->assertSame(['min_stay' => 2], $results[0]->extra);
    }

    public function test_get_available_rooms_sets_empty_extra_for_null_note(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->once()->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn([
            (object) ['type' => 'Standard', 'available_rooms' => 3, 'room_capacity' => 2, 'date_count' => 2, 'note' => ''],
        ]);

        $manager = new \LodgeRoomInventoryManager();
        $results = $manager->get_available_rooms(99, '2025-11-01', '2025-11-03');

        $this->assertSame([], $results[0]->extra);
    }

    // ------------------------------------------------------------------
    // save_room_specifications()
    // ------------------------------------------------------------------

    public function test_save_room_specifications_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        // get_room_specifications -> prepare + get_results
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('delete')->once()->andReturn(0);
        $wpdb->shouldReceive('insert')->andReturn(1);
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->save_room_specifications(99, [
            ['type' => 'Standard', 'room_capacity' => 2, 'number_of_rooms' => 5, 'note' => ''],
        ]);

        $this->assertTrue($result);
    }

    public function test_save_room_specifications_rollbacks_on_delete_failure(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('delete')->once()->andReturn(false);
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->save_room_specifications(99, []);

        $this->assertFalse($result);
    }

    public function test_save_room_specifications_rollbacks_on_insert_failure(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('delete')->once()->andReturn(0);
        $wpdb->shouldReceive('insert')->once()->andReturn(false);
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->save_room_specifications(99, [
            ['type' => 'Standard', 'room_capacity' => 2, 'number_of_rooms' => 5, 'note' => ''],
        ]);

        $this->assertFalse($result);
    }

    // ------------------------------------------------------------------
    // log_confirmation()
    // ------------------------------------------------------------------

    public function test_log_confirmation_returns_false_when_already_logged(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_var')->once()->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->log_confirmation(99, 42, 'a@b.com', 'Subject', 'Body');

        $this->assertFalse($result);
    }

    public function test_log_confirmation_inserts_with_md5_target_id(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_var')->once()->andReturn(0);

        $captured = null;
        $wpdb->shouldReceive('insert')
            ->once()
            ->withArgs(function (string $table, array $data) use (&$captured) {
                $captured = $data;
                return true;
            })
            ->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->log_confirmation(99, 42, 'a@b.com', 'Subject', 'Body');

        $this->assertTrue($result);
        // target_id is md5 of the journal_id
        $this->assertSame(md5(42), $captured['target_id']);
        $this->assertSame('log_confirmation', $captured['action']);
    }

    // ------------------------------------------------------------------
    // _fix_journal()
    // ------------------------------------------------------------------

    public function test_fix_journal_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->rows_affected = 1;
        $wpdb->shouldReceive('update')->once()->andReturn(1);
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn((object) [
            'lodge_id' => 99,
            'requester_id' => 'user1',
            'start_date' => '2025-11-01',
            'end_date' => '2025-11-03',
            'extra' => '{"room_type":"Standard"}',
        ]);
        $wpdb->shouldReceive('insert')->once()->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->_fix_journal(10, 500);

        // wpdb->update returns int|false; Mockery returns true for andReturn(1)
        $this->assertNotFalse($result);
    }

    public function test_fix_journal_returns_false_on_update_failure(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->rows_affected = 0;
        $wpdb->last_error = 'some error';
        $wpdb->shouldReceive('update')->once()->andReturn(false);
        // log_into_journal is called on failure path
        $wpdb->shouldReceive('insert')->once()->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->_fix_journal(10, 500);

        $this->assertFalse($result);
    }

    // ------------------------------------------------------------------
    // reserve()
    // ------------------------------------------------------------------

    public function test_reserve_success_returns_journal_id(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        // Inventory update succeeds for each date
        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->rows_affected = 1;
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);

        // Journal insert
        $wpdb->insert_id = 42;
        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('commit')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->reserve(99, 'Standard', '2025-11-01', '2025-11-02', 1, 'user1', 100, 'note', $txn);

        $this->assertSame(42, $result);
    }

    public function test_reserve_returns_falsy_when_inventory_update_has_no_rows(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->rows_affected = 0;
        $wpdb->last_error = 'No rows';
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);

        // log_into_journal for failure path (journal_id may be undefined)
        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('rollback')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = @$manager->reserve(99, 'Standard', '2025-11-01', '2025-11-02', 1, 'user1', 100, '', $txn);

        // reserve() returns int; false is coerced to 0
        $this->assertEmpty($result);
    }

    // ------------------------------------------------------------------
    // unreserve()
    // ------------------------------------------------------------------

    public function test_unreserve_returns_false_when_journal_not_found(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn(null);

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->unreserve('user1', 999);

        $this->assertFalse($result);
    }

    public function test_unreserve_returns_false_when_already_cancelled(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $original = (object) [
            'id' => 10, 'lodge_id' => 99, 'quantity' => 1, 'type' => 'Standard',
            'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02',
            'entry_id' => 100,
        ];

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_row')->once()->andReturn($original);
        $wpdb->shouldReceive('get_var')->once()->andReturn(1); // already cancelled
        $wpdb->last_error = '';

        // log_into_journal for failure path
        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('rollback')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->unreserve('user1', 10, '', $txn);

        $this->assertFalse($result);
    }

    public function test_unreserve_success_commits(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $original = (object) [
            'id' => 10, 'lodge_id' => 99, 'quantity' => 1, 'type' => 'Standard',
            'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02',
            'entry_id' => 100,
        ];

        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->shouldReceive('get_row')->once()->andReturn($original);
        $wpdb->shouldReceive('get_var')->once()->andReturn(0); // not cancelled
        $wpdb->rows_affected = 1;

        // inventory update
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);

        // journal insert (cancel record + general journal)
        $wpdb->shouldReceive('insert')->andReturn(1);

        $txn = Mockery::mock(\LBTransactionManager::class);
        $txn->shouldReceive('beginTransaction')->once();
        $txn->shouldReceive('commit')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->unreserve('user1', 10, '', $txn);

        $this->assertTrue($result);
    }

    // ------------------------------------------------------------------
    // load_room_spec_from_csv()
    // ------------------------------------------------------------------

    public function test_load_room_spec_from_csv_returns_false_for_invalid_csv(): void
    {
        $this->mockWpdb();
        $manager = new \LodgeRoomInventoryManager();

        // Single row (headers only, no data)
        $this->assertFalse($manager->load_room_spec_from_csv(99, "lodge_id,type,room_capacity,number_of_rooms,note"));
    }

    public function test_load_room_spec_from_csv_returns_false_when_no_matching_lodge(): void
    {
        $this->mockWpdb();
        $manager = new \LodgeRoomInventoryManager();

        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n100,Standard,2,5,";
        $this->assertFalse($manager->load_room_spec_from_csv(99, $csv));
    }

    public function test_load_room_spec_from_csv_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn([]); // existing specs
        $wpdb->shouldReceive('delete')->once()->andReturn(0);
        $wpdb->shouldReceive('insert')->andReturn(1);
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        $manager = new \LodgeRoomInventoryManager();
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n99,Standard,2,5,";
        $result = $manager->load_room_spec_from_csv(99, $csv);

        $this->assertTrue($result);
    }

    public function test_load_room_spec_from_csv_rollbacks_on_delete_failure(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn([]);
        $wpdb->last_error = 'Delete failed';
        $wpdb->shouldReceive('delete')->once()->andReturn(false);
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $manager = new \LodgeRoomInventoryManager();
        $csv = "lodge_id,type,room_capacity,number_of_rooms,note\n99,Standard,2,5,";
        $result = $manager->load_room_spec_from_csv(99, $csv);

        $this->assertFalse($result);
    }

    // ------------------------------------------------------------------
    // populate_room_inventory()
    // ------------------------------------------------------------------

    public function test_populate_room_inventory_success(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);
        $wpdb->shouldReceive('get_results')->once()->andReturn([
            (object) ['lodge_id' => 99, 'room_capacity' => 2, 'number_of_rooms' => 5, 'type' => 'Standard'],
        ]);
        $wpdb->shouldReceive('insert')->andReturn(1);
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->populate_room_inventory(99, '2025-11-01', '2025-11-01');

        $this->assertTrue($result);
    }

    public function test_populate_room_inventory_returns_false_when_no_room_specs(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->shouldReceive('prepare')->andReturn('PREPARED SQL');
        $wpdb->shouldReceive('query')
            ->withArgs(function ($arg) { return is_string($arg) && $arg === 'PREPARED SQL'; })
            ->andReturn(1);
        $wpdb->shouldReceive('get_results')->once()->andReturn(null);
        $wpdb->last_error = '';
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->populate_room_inventory(99, '2025-11-01', '2025-11-01');

        $this->assertFalse($result);
    }

    // ------------------------------------------------------------------
    // recalculate_available_rooms()
    // ------------------------------------------------------------------

    public function test_recalculate_available_rooms_returns_false_when_no_inventory(): void
    {
        $wpdb = $this->mockWpdb();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $wpdb->shouldReceive('get_results')->once()->andReturn(null);

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->recalculate_available_rooms(99, '2025-11-01', '2025-11-03');

        $this->assertFalse($result);
    }

    public function test_recalculate_available_rooms_success_with_journal_entries(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        // Room inventory
        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $callCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$callCount) {
            $callCount++;
            if ($callCount === 1) {
                // room inventory
                return [
                    (object) ['lodge_id' => 99, 'room_capacity' => 2, 'type' => 'Standard', 'date' => '2025-11-01', 'number_of_rooms' => 5],
                ];
            }
            // journal entries: one reserve, one cancel
            return [
                (object) ['id' => 1, 'lodge_id' => 99, 'type' => 'Standard', 'action' => 'reserve', 'quantity' => 2, 'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02'],
                (object) ['id' => 2, 'lodge_id' => 99, 'type' => 'Standard', 'action' => 'cancel', 'quantity' => 1, 'arrival_date' => '2025-11-01', 'departure_date' => '2025-11-02'],
            ];
        });

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();

        $capturedAvail = null;
        $wpdb->shouldReceive('update')
            ->once()
            ->withArgs(function ($table, $data) use (&$capturedAvail) {
                $capturedAvail = $data['available_rooms'];
                return true;
            })
            ->andReturn(1);

        // log_into_journal
        $wpdb->shouldReceive('insert')->once()->andReturn(1);
        $wpdb->shouldReceive('query')->with('COMMIT')->once();

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->recalculate_available_rooms(99, '2025-11-01', '2025-11-01');

        $this->assertTrue($result);
        // 5 rooms - 2 reserved + 1 cancelled = 4
        $this->assertSame(4, $capturedAvail);
    }

    public function test_recalculate_available_rooms_rollbacks_on_update_failure(): void
    {
        $wpdb = $this->mockWpdb();
        $this->stubCurrentUser();

        $wpdb->shouldReceive('prepare')->andReturn('SELECT ...');
        $callCount = 0;
        $wpdb->shouldReceive('get_results')->andReturnUsing(function () use (&$callCount) {
            $callCount++;
            if ($callCount === 1) {
                return [(object) ['lodge_id' => 99, 'room_capacity' => 2, 'type' => 'Standard', 'date' => '2025-11-01', 'number_of_rooms' => 5]];
            }
            return []; // no journal entries
        });

        $wpdb->shouldReceive('query')->with('START TRANSACTION')->once();
        $wpdb->last_error = 'Update failed';
        $wpdb->shouldReceive('update')->once()->andReturn(false);
        $wpdb->shouldReceive('query')->with('ROLLBACK')->once();
        // log_into_journal for failure
        $wpdb->shouldReceive('insert')->once()->andReturn(1);

        $manager = new \LodgeRoomInventoryManager();
        $result = $manager->recalculate_available_rooms(99, '2025-11-01', '2025-11-01');

        $this->assertFalse($result);
    }
}
