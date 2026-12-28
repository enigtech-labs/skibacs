<?php

namespace Tests\Integration;

/**
 * Base class for Layer 3 (WordPress database integration) tests.
 *
 * Why TRUNCATE instead of relying on WP_UnitTestCase's transaction rollback:
 * Our plugin methods may issue their own START TRANSACTION / COMMIT pairs.
 * In MySQL, issuing START TRANSACTION implicitly commits any already-open
 * transaction, which breaks WP_UnitTestCase's outer wrapper. The only reliable
 * way to clean our plugin tables between tests is to TRUNCATE them explicitly.
 */
abstract class TestCase extends \WP_UnitTestCase
{
    protected \skibacs\coaching\DatabaseManager $db;

    public function setUp(): void
    {
        parent::setUp();

        $this->db = \skibacs\coaching\DatabaseManager::get_instance();
        $this->db->check_and_create_tables();

        // Ensure the table actually exists (dbDelta can silently fail).
        global $wpdb;
        foreach ($this->pluginTables() as $table) {
            $full = $wpdb->prefix . $table;
            $exists = $wpdb->get_var("SHOW TABLES LIKE '{$full}'");
            if ($exists === $full) {
                $wpdb->query("TRUNCATE TABLE {$full}");
            }
        }
    }

    /** Plugin-owned tables that must be wiped before each test. */
    protected function pluginTables(): array
    {
        return [
            'pl_journal',
        ];
    }

    // ── Assertion helpers ─────────────────────────────────────────────────────

    protected function countJournalRows(string $action): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}pl_journal WHERE action = %s",
            $action
        ));
    }
}
