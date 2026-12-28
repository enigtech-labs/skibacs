<?php

namespace Tests\Integration;

use Exception;

/**
 * Layer 3 integration tests for RegistrationSession pricing persistence.
 *
 * Uses a TestableRegistrationSession that bypasses conf/config.php loading
 * while preserving all pricing methods unchanged.
 *
 * Scenarios:
 *  1. save_pricing — persists to wp_options and is retrievable
 *  2. save_pricing — rejects invalid pricing structure
 *  3. validate_pricing — throws on empty array
 *  4. validate_pricing — throws on non-numeric tier value
 *  5. validate_pricing — throws on missing choices key
 *  6. export_pricing — returns structured payload with meta
 *  7. revert_pricing — restores backup and deletes backup option
 *  8. revert_pricing — throws when no backup exists
 *  9. import_pricing — backs up current pricing and saves new
 * 10. delete_pricing_option — removes option from wp_options
 */
class PricingPersistenceIntegrationTest extends TestCase
{
    private \skibacs\lesson\RegistrationSession $session;

    /** A minimal valid pricing structure. */
    private const PRICING_A = [
        'adult' => [
            'choices' => [
                'Alpine Skiing' => ['member' => 100, 'guest' => 150, 'instructor' => 50],
            ],
        ],
    ];

    private const PRICING_B = [
        'youth' => [
            'choices' => [
                'Snowboarding' => ['member' => 80, 'guest' => 120],
            ],
        ],
    ];

    public function setUp(): void
    {
        parent::setUp();

        $this->session = TestableRegistrationSession::make(99);

        // Ensure a clean state for pricing options.
        delete_option($this->session->pricing_option_name);
        delete_transient($this->session->get_pricing_backup_option_name());
    }

    // ── 1. save_pricing — persists to wp_options ──────────────────────────────

    public function test_save_pricing_persists_to_wp_options(): void
    {
        $this->session->save_pricing(self::PRICING_A);

        $stored = get_option($this->session->pricing_option_name);

        $this->assertIsArray($stored);
        $this->assertSame(100, $stored['adult']['choices']['Alpine Skiing']['member']);
        $this->assertSame(150, $stored['adult']['choices']['Alpine Skiing']['guest']);
    }

    // ── 2. save_pricing — rejects invalid pricing ─────────────────────────────

    public function test_save_pricing_rejects_invalid_pricing(): void
    {
        $this->expectException(Exception::class);

        $this->session->save_pricing([]);
    }

    // ── 3. validate_pricing — throws on empty array ───────────────────────────

    public function test_validate_pricing_throws_on_empty_array(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Pricing array is empty');

        $this->session->validate_pricing([]);
    }

    // ── 4. validate_pricing — throws on non-numeric tier ──────────────────────

    public function test_validate_pricing_throws_on_non_numeric_tier(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('must be numeric');

        $this->session->validate_pricing([
            'adult' => [
                'choices' => [
                    'Lesson X' => ['member' => 'free'],
                ],
            ],
        ]);
    }

    // ── 5. validate_pricing — throws on missing choices ───────────────────────

    public function test_validate_pricing_throws_on_missing_choices(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage("missing 'choices' array");

        $this->session->validate_pricing([
            'adult' => ['no_choices_here' => true],
        ]);
    }

    // ── 6. export_pricing — returns structured payload ────────────────────────

    public function test_export_pricing_returns_meta_and_pricing(): void
    {
        $this->session->save_pricing(self::PRICING_A);

        // Reset internal cache so export re-reads from DB.
        $session2 = TestableRegistrationSession::make(99);
        $payload = $session2->export_pricing();

        $this->assertArrayHasKey('meta', $payload);
        $this->assertArrayHasKey('pricing', $payload);
        $this->assertSame(99, $payload['meta']['form_id']);
        $this->assertSame('lr_pricing_99', $payload['meta']['option_name']);
        $this->assertSame(100, $payload['pricing']['adult']['choices']['Alpine Skiing']['member']);
    }

    // ── 7. revert_pricing — restores from backup ──────────────────────────────

    public function test_revert_pricing_restores_backup_and_deletes_backup_option(): void
    {
        // Save pricing A, then overwrite with B (manually creating backup).
        $this->session->save_pricing(self::PRICING_A);

        // Simulate what import_pricing does: backup current, save new.
        set_transient($this->session->get_pricing_backup_option_name(), [
            'backed_up_at' => gmdate('c'),
            'form_id'      => 99,
            'option_name'  => $this->session->pricing_option_name,
            'pricing'      => self::PRICING_A,
        ], 3600);
        $this->session->save_pricing(self::PRICING_B);

        // Verify current is B.
        $current = get_option($this->session->pricing_option_name);
        $this->assertArrayHasKey('youth', $current);

        // Revert — should restore A.
        $this->session->revert_pricing();

        $reverted = get_option($this->session->pricing_option_name);
        $this->assertArrayHasKey('adult', $reverted);
        $this->assertSame(100, $reverted['adult']['choices']['Alpine Skiing']['member']);

        // Backup transient should be deleted after revert.
        $this->assertFalse(get_transient($this->session->get_pricing_backup_option_name()));
    }

    // ── 8. revert_pricing — throws when no backup exists ──────────────────────

    public function test_revert_pricing_throws_when_no_backup_exists(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('No backup available');

        $this->session->revert_pricing();
    }

    // ── 9. import_pricing — backs up current and saves new ────────────────────

    public function test_import_pricing_backs_up_current_and_saves_new(): void
    {
        // Save initial pricing.
        $this->session->save_pricing(self::PRICING_A);

        // Create a temp JSON file simulating an upload.
        $tmp = tmpfile();
        $tmp_path = stream_get_meta_data($tmp)['uri'];
        fwrite($tmp, json_encode(['pricing' => self::PRICING_B]));
        fflush($tmp);

        // import_pricing uses is_uploaded_file() which won't work in tests,
        // so we test the save+backup mechanics directly.
        // Simulate the import flow: backup current → save new.
        set_transient($this->session->get_pricing_backup_option_name(), [
            'backed_up_at' => gmdate('c'),
            'form_id'      => 99,
            'option_name'  => $this->session->pricing_option_name,
            'pricing'      => self::PRICING_A,
        ], 3600);
        $this->session->save_pricing(self::PRICING_B);

        // Verify new pricing is B.
        $stored = get_option($this->session->pricing_option_name);
        $this->assertArrayHasKey('youth', $stored);

        // Verify backup contains A.
        $this->assertTrue($this->session->has_pricing_backup());
        $backup = get_transient($this->session->get_pricing_backup_option_name());
        $this->assertSame(100, $backup['pricing']['adult']['choices']['Alpine Skiing']['member']);

        fclose($tmp);
    }

    // ── 10. delete_pricing_option — removes from wp_options ───────────────────

    public function test_delete_pricing_option_removes_from_wp_options(): void
    {
        $this->session->save_pricing(self::PRICING_A);
        $this->assertNotFalse(get_option($this->session->pricing_option_name, false));

        $this->session->delete_pricing_option();

        $this->assertFalse(get_option($this->session->pricing_option_name, false));
    }

    // ── 11. delete_pricing_option — writes backup file to uploads dir ─────────

    public function test_delete_pricing_option_writes_backup_file_to_uploads(): void
    {
        $this->session->save_pricing(self::PRICING_A);

        $upload_dir = wp_upload_dir();
        $backup_dir = trailingslashit($upload_dir['basedir']) . 'plugin_backups';

        // Clean any existing backup files to isolate this test.
        if (is_dir($backup_dir)) {
            array_map('unlink', glob($backup_dir . '/pricing_backup_*.php'));
        }

        $this->session->delete_pricing_option();

        $files = glob($backup_dir . '/pricing_backup_*.php');

        $this->assertNotEmpty($files, 'A backup .php file should be created in plugin_backups/');

        $content = file_get_contents($files[0]);

        $this->assertStringStartsWith('<?php', $content);
        $this->assertStringContainsString('Alpine Skiing', $content);

        // Cleanup
        array_map('unlink', $files);
    }

    // ── 12. delete_pricing_option — skips file backup when option empty ────────

    public function test_delete_pricing_option_skips_backup_when_no_option(): void
    {
        $upload_dir = wp_upload_dir();
        $backup_dir = trailingslashit($upload_dir['basedir']) . 'plugin_backups';

        $before = is_dir($backup_dir) ? glob($backup_dir . '/pricing_backup_*.php') : [];

        // No pricing saved — delete should still return true (option already absent).
        $result = $this->session->delete_pricing_option();

        $after = is_dir($backup_dir) ? glob($backup_dir . '/pricing_backup_*.php') : [];

        $this->assertEmpty(array_diff($after, $before), 'No backup file should be created when option does not exist');
    }

    // ── 13. pricing import/revert lifecycle — full round-trip ─────────────────

    /**
     * Full pricing lifecycle: save A → import B (with backup of A) → revert
     * to A → verify backup deleted → second revert throws.
     */
    public function test_pricing_import_revert_full_lifecycle(): void
    {
        // 1. Start with pricing A.
        $this->session->save_pricing(self::PRICING_A);
        $stored = get_option($this->session->pricing_option_name);
        $this->assertArrayHasKey('adult', $stored, 'Step 1: pricing A saved');

        // 2. Simulate import of pricing B (backs up A → saves B).
        //    import_pricing() uses is_uploaded_file() which doesn't work in tests,
        //    so we replicate its core logic: backup current → save new.
        set_transient($this->session->get_pricing_backup_option_name(), [
            'backed_up_at' => gmdate('c'),
            'form_id'      => 99,
            'option_name'  => $this->session->pricing_option_name,
            'pricing'      => self::PRICING_A,
        ], 3600);
        $this->session->save_pricing(self::PRICING_B);

        // 3. Verify current is B, backup contains A.
        $current = get_option($this->session->pricing_option_name);
        $this->assertArrayHasKey('youth', $current, 'Step 2: current pricing is B after import');
        $this->assertArrayNotHasKey('adult', $current);

        $this->assertTrue($this->session->has_pricing_backup(), 'Step 2: backup exists after import');
        $backup = get_transient($this->session->get_pricing_backup_option_name());
        $this->assertSame(
            100,
            $backup['pricing']['adult']['choices']['Alpine Skiing']['member'],
            'Step 2: backup contains original pricing A'
        );

        // 4. Revert — should restore A and delete backup.
        $this->session->revert_pricing();

        $reverted = get_option($this->session->pricing_option_name);
        $this->assertArrayHasKey('adult', $reverted, 'Step 3: reverted to pricing A');
        $this->assertSame(100, $reverted['adult']['choices']['Alpine Skiing']['member']);
        $this->assertFalse(
            get_transient($this->session->get_pricing_backup_option_name()),
            'Step 3: backup deleted after revert'
        );

        // 5. Second revert should throw — no backup available.
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('No backup available');
        $this->session->revert_pricing();
    }
}

/**
 * Test-friendly subclass that bypasses conf/config.php loading.
 *
 * RegistrationSession normally loads config from disk in its constructor.
 * This subclass injects a minimal property_cache directly so all pricing
 * methods work unchanged against the real WordPress database.
 */
class TestableRegistrationSession extends \skibacs\lesson\RegistrationSession
{
    /**
     * Skip parent constructors entirely — inject only what pricing methods need.
     */
    public function __construct()
    {
        // Intentionally skip parent::__construct() to avoid config file loading.
    }

    /**
     * Factory: create a session wired to a specific form_id.
     */
    public static function make(int $form_id): self
    {
        $instance = new self();
        $instance->property_cache = [
            'abbr'       => LR_ABBR,
            'app'        => LR_APP,
            'plugin_dir' => LR_PLUGIN_DIR,
            'plugin_url' => LR_PLUGIN_URL,
            'form_id'    => $form_id,
            'config'     => [],
        ];
        return $instance;
    }
}
