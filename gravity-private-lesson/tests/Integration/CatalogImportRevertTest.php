<?php

namespace Tests\Integration;

use skibacs\coaching\LessonCatalog;

/**
 * Integration test for the LessonCatalog export → import → revert cycle.
 *
 * Uses real WordPress option + transient APIs to verify the round-trip.
 *
 * Scenario coverage:
 *  - #30 Catalog JSON import + revert
 */
class CatalogImportRevertTest extends TestCase
{
    private const SEED_LESSONS = [
        [
            'slug'      => 'sat_am_ski',
            'select'    => 'priv_ski',
            'label'     => 'Saturday AM Ski',
            'sport'     => 'ski',
            'duration'  => 'single-day',
            'time_slot' => 'Saturday Morning',
            'limit'     => 10,
        ],
        [
            'slug'      => 'sun_pm_sb',
            'select'    => 'priv_sb',
            'label'     => 'Sunday PM Snowboard',
            'sport'     => 'snowboard',
            'duration'  => 'single-day',
            'time_slot' => 'Sunday Afternoon',
            'limit'     => 5,
        ],
    ];

    private const IMPORT_LESSONS = [
        [
            'slug'      => 'fri_eve_ski',
            'select'    => 'multi_ski',
            'label'     => 'Friday Evening Ski',
            'sport'     => 'ski',
            'duration'  => 'multi-day',
            'time_slot' => 'Friday Evening',
            'limit'     => 8,
        ],
    ];

    public function setUp(): void
    {
        parent::setUp();

        // Clean slate — delete any prior option/transient
        delete_option(LessonCatalog::OPTION_KEY);
        delete_transient(LessonCatalog::OPTION_KEY . '_backup');
        LessonCatalog::reset();
    }

    public function tearDown(): void
    {
        delete_option(LessonCatalog::OPTION_KEY);
        delete_transient(LessonCatalog::OPTION_KEY . '_backup');
        LessonCatalog::reset();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Round-trip
    // ------------------------------------------------------------------

    public function test_export_returns_current_catalog(): void
    {
        update_option(LessonCatalog::OPTION_KEY, self::SEED_LESSONS);
        LessonCatalog::reset();

        $catalog = LessonCatalog::get_instance();
        $exported = $catalog->export();

        $this->assertArrayHasKey('lessons', $exported);
        $this->assertCount(2, $exported['lessons']);
        $this->assertSame('sat_am_ski', $exported['lessons'][0]['slug']);
    }

    public function test_import_replaces_catalog(): void
    {
        update_option(LessonCatalog::OPTION_KEY, self::SEED_LESSONS);
        LessonCatalog::reset();

        $catalog = LessonCatalog::get_instance();
        $catalog->backup();
        $count = $catalog->import(['lessons' => self::IMPORT_LESSONS]);

        $this->assertSame(1, $count);
        $this->assertNull($catalog->by_slug('sat_am_ski'), 'Old lesson should be gone');
        $this->assertNotNull($catalog->by_slug('fri_eve_ski'), 'New lesson should exist');
    }

    public function test_revert_restores_original(): void
    {
        update_option(LessonCatalog::OPTION_KEY, self::SEED_LESSONS);
        LessonCatalog::reset();

        $catalog = LessonCatalog::get_instance();

        // Export, backup, import, then revert
        $catalog->backup();
        $catalog->import(['lessons' => self::IMPORT_LESSONS]);

        $this->assertNotNull($catalog->by_slug('fri_eve_ski'));
        $this->assertNull($catalog->by_slug('sat_am_ski'));

        $catalog->revert();

        $this->assertNull($catalog->by_slug('fri_eve_ski'), 'Import should be undone');
        $this->assertNotNull($catalog->by_slug('sat_am_ski'), 'Original should be restored');
        $this->assertCount(2, $catalog->export()['lessons']);
    }

    public function test_revert_without_backup_throws(): void
    {
        update_option(LessonCatalog::OPTION_KEY, self::SEED_LESSONS);
        LessonCatalog::reset();

        $catalog = LessonCatalog::get_instance();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('No backup');

        $catalog->revert();
    }

    public function test_has_backup_reflects_state(): void
    {
        update_option(LessonCatalog::OPTION_KEY, self::SEED_LESSONS);
        LessonCatalog::reset();

        $catalog = LessonCatalog::get_instance();

        $this->assertFalse($catalog->has_backup());

        $catalog->backup();
        $this->assertTrue($catalog->has_backup());

        $catalog->import(['lessons' => self::IMPORT_LESSONS]);
        $catalog->revert();
        $this->assertFalse($catalog->has_backup(), 'Backup consumed after revert');
    }

    public function test_import_rejects_empty_payload(): void
    {
        update_option(LessonCatalog::OPTION_KEY, self::SEED_LESSONS);
        LessonCatalog::reset();

        $catalog = LessonCatalog::get_instance();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('no valid lesson');

        $catalog->import(['lessons' => []]);
    }

    public function test_persisted_after_import(): void
    {
        update_option(LessonCatalog::OPTION_KEY, self::SEED_LESSONS);
        LessonCatalog::reset();

        $catalog = LessonCatalog::get_instance();
        $catalog->backup();
        $catalog->import(['lessons' => self::IMPORT_LESSONS]);

        // Re-read from the database by resetting the singleton
        LessonCatalog::reset();
        $fresh = LessonCatalog::get_instance();

        $this->assertNotNull($fresh->by_slug('fri_eve_ski'));
        $this->assertNull($fresh->by_slug('sat_am_ski'));
    }
}
