<?php

namespace Tests\Integration;

use skibacs\coaching\DatabaseManager;
use skibacs\coaching\core\Result;

/**
 * Layer 3 integration tests for DatabaseManager (journal CRUD).
 *
 * Scenarios:
 *  1. check_and_create_tables — creates pl_journal table
 *  2. log_into_journal — inserts row with correct columns
 *  3. log_into_journal — array extra is JSON-encoded
 *  4. log_into_journal — string extra stored as-is
 *  5. get_general_journal — retrieves entries within date range
 *  6. get_general_journal — excludes entries outside date range
 */
class DatabaseManagerIntegrationTest extends TestCase
{
    private int $test_user_id;

    public function setUp(): void
    {
        parent::setUp();

        $user = get_user_by('login', 'testuser');
        if ($user) {
            $this->test_user_id = $user->ID;
        } else {
            $this->test_user_id = self::factory()->user->create([
                'user_login' => 'testuser',
                'role'       => 'administrator',
            ]);
        }
        wp_set_current_user($this->test_user_id);
    }

    // ── 1. check_and_create_tables ────────────────────────────────────────────

    public function test_check_and_create_tables_creates_journal_table(): void
    {
        global $wpdb;

        // Table should already exist from setUp, but verify explicitly.
        $table = $wpdb->get_var(
            "SHOW TABLES LIKE '{$wpdb->prefix}pl_journal'"
        );

        $this->assertSame("{$wpdb->prefix}pl_journal", $table);
    }

    public function test_check_and_create_tables_returns_success_result(): void
    {
        $result = $this->db->check_and_create_tables();

        $this->assertTrue($result->success);
    }

    // ── 2. log_into_journal (basic insert) ────────────────────────────────────

    public function test_log_into_journal_inserts_row_with_correct_columns(): void
    {
        global $wpdb;

        $result = $this->db->log_into_journal(
            'test_form',
            'lesson_registration.submit',
            'entry:42',
            'simple note'
        );

        $this->assertTrue($result->success, 'log_into_journal should return success');

        $row = $wpdb->get_row(
            "SELECT * FROM {$wpdb->prefix}pl_journal ORDER BY id DESC LIMIT 1"
        );

        $this->assertNotNull($row);
        $this->assertSame('test_form', $row->scope);
        $this->assertSame('lesson_registration.submit', $row->action);
        $this->assertSame('entry:42', $row->target_id);
        $this->assertSame('testuser', $row->requester_id);
        $this->assertSame('simple note', $row->extra);
    }

    // ── 3. log_into_journal (array extra → JSON) ──────────────────────────────

    public function test_log_into_journal_json_encodes_array_extra(): void
    {
        global $wpdb;

        $extra = ['form_id' => 5, 'entry_id' => 99, 'member_name' => 'Jane Doe'];

        $this->db->log_into_journal(
            'test_form',
            'lesson_registration.submit',
            'entry:99',
            $extra
        );

        $row = $wpdb->get_row(
            "SELECT extra FROM {$wpdb->prefix}pl_journal ORDER BY id DESC LIMIT 1"
        );

        $decoded = json_decode($row->extra, true);
        $this->assertSame(5, $decoded['form_id']);
        $this->assertSame(99, $decoded['entry_id']);
        $this->assertSame('Jane Doe', $decoded['member_name']);
    }

    // ── 4. log_into_journal (string extra stored as-is) ───────────────────────

    public function test_log_into_journal_stores_string_extra_as_is(): void
    {
        global $wpdb;

        $this->db->log_into_journal(
            'test_form',
            'lesson_registration.delete',
            'entry:7',
            'plain text note'
        );

        $row = $wpdb->get_row(
            "SELECT extra FROM {$wpdb->prefix}pl_journal ORDER BY id DESC LIMIT 1"
        );

        $this->assertSame('plain text note', $row->extra);
    }

    // ── 5. get_general_journal (within range) ─────────────────────────────────

    public function test_get_general_journal_retrieves_entries_within_date_range(): void
    {
        global $wpdb;

        // Insert rows with explicit timestamps inside the query range.
        $wpdb->insert("{$wpdb->prefix}pl_journal", [
            'scope'        => 'form1',
            'action'       => 'submit',
            'target_id'    => 'entry:1',
            'requester_id' => 'testuser',
            'extra'        => 'first',
            'created_at'   => '2026-06-15 10:00:00',
        ]);
        $wpdb->insert("{$wpdb->prefix}pl_journal", [
            'scope'        => 'form1',
            'action'       => 'update',
            'target_id'    => 'entry:2',
            'requester_id' => 'testuser',
            'extra'        => 'second',
            'created_at'   => '2026-06-16 14:00:00',
        ]);

        $rows = $this->db->get_general_journal('2026-06-15', '2026-06-17');

        $this->assertCount(2, $rows);
        $this->assertSame('submit', $rows[0]->action);
        $this->assertSame('update', $rows[1]->action);
    }

    // ── 6. get_general_journal (excludes outside range) ───────────────────────

    public function test_get_general_journal_excludes_entries_outside_date_range(): void
    {
        global $wpdb;

        $wpdb->insert("{$wpdb->prefix}pl_journal", [
            'scope'        => 'form1',
            'action'       => 'submit',
            'target_id'    => 'entry:10',
            'requester_id' => 'testuser',
            'extra'        => 'in range',
            'created_at'   => '2026-07-10 12:00:00',
        ]);
        $wpdb->insert("{$wpdb->prefix}pl_journal", [
            'scope'        => 'form1',
            'action'       => 'delete',
            'target_id'    => 'entry:11',
            'requester_id' => 'testuser',
            'extra'        => 'out of range',
            'created_at'   => '2026-08-01 12:00:00',
        ]);

        $rows = $this->db->get_general_journal('2026-07-10', '2026-07-11');

        $this->assertCount(1, $rows);
        $this->assertSame('entry:10', $rows[0]->target_id);
    }
}
