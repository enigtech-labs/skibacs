<?php

namespace Tests\Integration;

require_once __DIR__ . '/PricingPersistenceIntegrationTest.php';

/**
 * Layer 3 integration test for plugin uninstall behaviour.
 *
 * Verifies that on_plugin_uninstall() removes the pricing wp_option while
 * preserving database tables and creating a file backup.
 *
 * Scenario covered:
 *  - Plugin uninstall cleanup (regression scenario 44)
 */
class PluginLifecycleIntegrationTest extends TestCase
{
    private \skibacs\lesson\RegistrationSession $session;

    private const PRICING = [
        'adult' => [
            'choices' => [
                'Alpine Skiing' => ['member' => 100, 'guest' => 150],
            ],
        ],
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->session = TestableRegistrationSession::make(99);
        delete_option($this->session->pricing_option_name);
    }

    /**
     * on_plugin_uninstall() removes the pricing option from wp_options,
     * writes a backup file, but does NOT drop plugin tables.
     */
    public function test_uninstall_removes_pricing_option_but_preserves_tables(): void
    {
        global $wpdb;

        // Seed: pricing option exists and journal table has data.
        $this->session->save_pricing(self::PRICING);
        $this->assertNotFalse(get_option($this->session->pricing_option_name, false));

        $this->db->log_into_journal('test', 'lifecycle.seed', 'entry:1', 'seed row');
        $this->assertSame(1, $this->countJournalRows('lifecycle.seed'));

        // Act: simulate uninstall by calling the same method the hook invokes.
        $this->session->delete_pricing_option();

        // Assert: pricing option removed.
        $this->assertFalse(
            get_option($this->session->pricing_option_name, false),
            'Pricing option should be deleted after uninstall'
        );

        // Assert: journal table still exists with data (tables NOT dropped).
        $table = $wpdb->prefix . 'lr_journal';
        $exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'");
        $this->assertSame($table, $exists, 'Journal table should survive uninstall');
        $this->assertSame(1, $this->countJournalRows('lifecycle.seed'),
            'Journal rows should be preserved after uninstall');

        // Assert: backup file was created in uploads dir.
        $upload_dir = wp_upload_dir();
        $backup_dir = trailingslashit($upload_dir['basedir']) . 'plugin_backups';
        $backups = glob($backup_dir . '/pricing_backup_*.php');
        $this->assertNotEmpty($backups, 'A backup .php file should be written before deletion');

        // Clean up backup files.
        foreach ($backups as $f) {
            @unlink($f);
        }
    }
}
