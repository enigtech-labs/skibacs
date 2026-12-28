<?php

namespace Tests\Integration;

use skibacs\coaching\core\FieldMetaCollection;

/**
 * Layer 3 integration test for entry update diff journaling.
 *
 * Verifies that handle_post_update() captures field-label-aware diffs
 * via diff_entries_full_labeled() and logs them to the journal table.
 *
 * Scenario covered:
 *  - Entry update diff journaling (regression scenario 40)
 */
class EntryUpdateIntegrationTest extends TestCase
{
    private const FORM_ID = 99;
    private const FINGERPRINT = 'test-lesson-fp';

    private const FID_MAP = [
        'member_name'      => ['field_id' => 96, 'label' => 'Member Name', 'type' => 'name'],
        'student_1_name'   => ['field_id' => 10, 'label' => 'Student 1 Name', 'type' => 'name'],
        'student_1_lesson' => ['field_id' => 20, 'label' => 'Student 1 Lesson', 'type' => 'select'],
    ];

    private const CONFIG = [
        'private-lesson-registration' => [
            'form_id'         => self::FORM_ID,
            'finger_print'    => self::FINGERPRINT,
            'fid_map'         => self::FID_MAP,
            'role_attributes' => [
                'guest' => ['pricing_tier' => 'guest', 'max_group_size' => 2],
            ],
        ],
    ];

    private \skibacs\coaching\GravityPrivateLessonRegistration $sut;

    public function setUp(): void
    {
        parent::setUp();

        $_SERVER['REQUEST_URI'] = '/some-page/' . self::FINGERPRINT . '/';

        $session = new TestableEntrySession(self::CONFIG, $this->db);
        $this->sut = new \skibacs\coaching\GravityPrivateLessonRegistration($session);

        \GFAPI::reset();
    }

    public function test_post_update_logs_diff_to_journal(): void
    {
        $original_entry = [
            'id'      => '42',
            'form_id' => (string) self::FORM_ID,
            '20'      => 'Adult - Alpine Skiing',
            '96.3'    => 'John',
            '96.6'    => 'Doe',
        ];

        $updated_entry = [
            'id'      => '42',
            'form_id' => (string) self::FORM_ID,
            '20'      => 'Youth - Snowboarding',
            '96.3'    => 'John',
            '96.6'    => 'Doe',
        ];

        // GFAPI::get_entry() will return the updated entry.
        \GFAPI::$next_entry = $updated_entry;

        $form = ['id' => self::FORM_ID, 'fields' => []];

        do_action("gform_after_update_entry_" . self::FORM_ID, $form, 42, $original_entry);

        // Verify journal entry was created.
        $this->assertSame(1, $this->countJournalRows('lesson_registration.update'));

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}pl_journal WHERE action = %s",
            'lesson_registration.update'
        ));

        $this->assertNotNull($row);
        $this->assertSame('entry:42', $row->target_id);

        $extra = json_decode($row->extra, true);
        $this->assertSame(42, $extra['entry_id']);
        $this->assertSame('John Doe', $extra['member_name']);
        $this->assertNotEmpty($extra['changes'], 'Should have captured field diff');

        // Verify the change captures field 20 (lesson) diff.
        $lesson_change = null;
        foreach ($extra['changes'] as $change) {
            if ($change['key'] === '20') {
                $lesson_change = $change;
                break;
            }
        }
        $this->assertNotNull($lesson_change, 'Should capture lesson field change');
        $this->assertSame('Adult - Alpine Skiing', $lesson_change['old']);
        $this->assertSame('Youth - Snowboarding', $lesson_change['new']);
        $this->assertSame('Student 1 Lesson', $lesson_change['label']);
    }

    public function test_post_update_ignores_unchanged_fields(): void
    {
        $entry = [
            'id'      => '43',
            'form_id' => (string) self::FORM_ID,
            '20'      => 'Adult - Alpine Skiing',
            '96.3'    => 'Jane',
            '96.6'    => 'Smith',
        ];

        \GFAPI::$next_entry = $entry;

        $form = ['id' => self::FORM_ID, 'fields' => []];

        // Same entry as original — no changes.
        do_action("gform_after_update_entry_" . self::FORM_ID, $form, 43, $entry);

        $this->assertSame(1, $this->countJournalRows('lesson_registration.update'));

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}pl_journal WHERE action = %s",
            'lesson_registration.update'
        ));

        $extra = json_decode($row->extra, true);
        $this->assertEmpty($extra['changes'], 'No changes should be captured for identical entries');
    }
}

/**
 * Session stub that provides both config and a real DatabaseManager.
 */
class TestableEntrySession
{
    public int $form_id;
    public array $config;
    public FieldMetaCollection $fields;
    private \skibacs\coaching\DatabaseManager $db;

    public function __construct(array $config, \skibacs\coaching\DatabaseManager $db)
    {
        $section = 'private-lesson-registration';
        $this->form_id = $config[$section]['form_id'];
        $this->config = $config;
        $this->fields = new FieldMetaCollection($config[$section]['fid_map']);
        $this->db = $db;
    }

    public function get_database_manager(): \skibacs\coaching\DatabaseManager
    {
        return $this->db;
    }
}
