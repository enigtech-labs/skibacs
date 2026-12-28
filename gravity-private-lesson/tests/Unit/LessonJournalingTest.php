<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\core\FieldMetaCollection;
use Mockery;

/**
 * Tests for Lesson #22-24: Post-submission, update, and deletion journaling.
 *
 * Covers:
 *  - handle_post_submission(): journals new registrations
 *  - handle_post_update(): journals entry changes with diffs
 *  - handle_entry_deletion(): journals entry removal
 *
 * These are public methods on GravityPrivateLessonRegistration that call
 * session->get_database_manager()->log_into_journal() with structured data.
 */
class LessonJournalingTest extends TestCase
{
    /** @var GravityPrivateLessonRegistration */
    private $sut;

    /** @var \ReflectionClass */
    private $reflection;

    /** @var object Mockery mock for session */
    private $session;

    /** @var object Mockery mock for database manager */
    private $dbManager;

    protected function setUp(): void
    {
        parent::setUp();

        Functions\stubs([
            'add_filter'          => null,
            'add_action'          => null,
            'wp_get_current_user' => function () {
                $u = new \stdClass();
                $u->ID = 1;
                $u->roles = ['member'];
                $u->user_email = 'test@example.com';
                $u->display_name = 'Test User';
                $u->user_firstname = 'Test';
                $u->user_lastname = 'User';
                $u->user_login = 'testuser';
                return $u;
            },
            'get_user_meta' => function () { return []; },
        ]);

        $this->dbManager = Mockery::mock();

        // Build FieldMetaCollection with member_name field
        $this->session = Mockery::mock();
        $this->session->shouldReceive('get_database_manager')
            ->andReturn($this->dbManager);
        $this->session->shouldReceive('get_indexed_short_name')
            ->andReturnUsing(function (int $index, string $base) {
                return ($index === 1) ? $base : "{$base}_{$index}";
            });

        // Create fields collection with member_name mapped to field_id 96
        $fields = new FieldMetaCollection([
            'member_name' => ['field_id' => 96, 'label' => 'Member Name'],
        ]);
        $this->session->fields = $fields;

        $this->reflection = new \ReflectionClass(GravityPrivateLessonRegistration::class);
        $this->sut = $this->reflection->newInstanceWithoutConstructor();

        $this->setProperty('session', $this->session);
        $this->setProperty('config_section', 'private-lesson-registration');
        $this->setProperty('form_id', 42);

        \GFAPI::reset();
    }

    protected function tearDown(): void
    {
        \GFAPI::reset();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function setProperty(string $name, $value): void
    {
        $class = $this->reflection;
        while ($class) {
            if ($class->hasProperty($name)) {
                $prop = $class->getProperty($name);
                $prop->setAccessible(true);
                $prop->setValue($this->sut, $value);
                return;
            }
            $class = $class->getParentClass();
        }
        throw new \RuntimeException("Property {$name} not found");
    }

    // ------------------------------------------------------------------
    // handle_post_submission
    // ------------------------------------------------------------------

    /**
     * handle_post_submission journals with correct action and member name.
     */
    public function test_post_submission_journals_registration(): void
    {
        $entry = [
            'id' => '200',
            '96.3' => 'Jane',
            '96.6' => 'Doe',
        ];

        $this->dbManager->shouldReceive('log_into_journal')
            ->once()
            ->with(
                42,
                'lesson_registration.submit',
                'entry:200',
                Mockery::on(function ($extra) {
                    return $extra['form_id'] === 42
                        && $extra['entry_id'] === '200'
                        && $extra['member_name'] === 'Jane Doe';
                })
            );

        $this->sut->handle_post_submission($entry, []);
    }

    /**
     * When member_name field is not in FieldMetaCollection, member_name is empty.
     */
    public function test_post_submission_empty_name_when_no_field(): void
    {
        // Replace fields with empty collection
        $this->session->fields = new FieldMetaCollection([]);

        $entry = ['id' => '201'];

        $this->dbManager->shouldReceive('log_into_journal')
            ->once()
            ->with(
                42,
                'lesson_registration.submit',
                'entry:201',
                Mockery::on(function ($extra) {
                    return $extra['member_name'] === '';
                })
            );

        $this->sut->handle_post_submission($entry, []);
    }

    /**
     * When database manager is null, handle_post_submission does not crash.
     */
    public function test_post_submission_no_crash_without_db(): void
    {
        $nullSession = Mockery::mock();
        $nullSession->shouldReceive('get_database_manager')->andReturn(null);
        $nullSession->fields = new FieldMetaCollection([
            'member_name' => ['field_id' => 96, 'label' => 'Member Name'],
        ]);
        $this->setProperty('session', $nullSession);

        $entry = ['id' => '202', '96.3' => 'John', '96.6' => 'Smith'];

        // No exception expected — method should silently skip
        $this->sut->handle_post_submission($entry, []);
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // handle_post_update
    // ------------------------------------------------------------------

    /**
     * handle_post_update journals with diff of changed fields.
     */
    public function test_post_update_journals_with_changes(): void
    {
        $original = [
            'id' => '300',
            '96.3' => 'Alice',
            '96.6' => 'Old',
            '10' => 'Skiing 101',
        ];

        $updated = [
            'id' => '300',
            '96.3' => 'Alice',
            '96.6' => 'New',
            '10' => 'Snowboarding',
        ];

        \GFAPI::$next_entry = $updated;

        $this->dbManager->shouldReceive('log_into_journal')
            ->once()
            ->with(
                42,
                'lesson_registration.update',
                'entry:300',
                Mockery::on(function ($extra) {
                    return $extra['form_id'] === 42
                        && $extra['entry_id'] === 300
                        && $extra['member_name'] === 'Alice New'
                        && is_array($extra['changes'])
                        && count($extra['changes']) >= 1;
                })
            );

        $this->sut->handle_post_update([], 300, $original);
    }

    /**
     * When database manager is null, handle_post_update returns early.
     */
    public function test_post_update_returns_early_without_db(): void
    {
        $nullSession = Mockery::mock();
        $nullSession->shouldReceive('get_database_manager')->andReturn(null);
        $this->setProperty('session', $nullSession);

        // Should not crash
        $this->sut->handle_post_update([], 300, ['id' => '300']);
        $this->assertTrue(true);
    }

    /**
     * When entry_id is 0, handle_post_update returns early.
     */
    public function test_post_update_returns_early_with_zero_entry_id(): void
    {
        // dbManager should NOT receive log_into_journal
        $this->sut->handle_post_update([], 0, ['id' => '0']);
        $this->assertTrue(true);
    }

    /**
     * When original_entry is not an array, handle_post_update returns early.
     */
    public function test_post_update_returns_early_with_non_array_original(): void
    {
        $this->sut->handle_post_update([], 300, 'not_an_array');
        $this->assertTrue(true);
    }

    /**
     * When GFAPI::get_entry returns WP_Error, handle_post_update returns early.
     */
    public function test_post_update_returns_early_when_entry_fetch_fails(): void
    {
        \GFAPI::$next_entry = new \WP_Error('not_found', 'Entry not found');

        $this->sut->handle_post_update([], 300, ['id' => '300']);
        $this->assertTrue(true);
    }

    /**
     * handle_post_update uses fallback member name from single field.
     */
    public function test_post_update_falls_back_to_single_field_name(): void
    {
        $updated = [
            'id' => '300',
            '96' => 'Bob Smith',
            // No sub-inputs 96.3 or 96.6
        ];

        \GFAPI::$next_entry = $updated;

        $this->dbManager->shouldReceive('log_into_journal')
            ->once()
            ->with(
                42,
                'lesson_registration.update',
                'entry:300',
                Mockery::on(function ($extra) {
                    return $extra['member_name'] === 'Bob Smith';
                })
            );

        $this->sut->handle_post_update([], 300, ['id' => '300']);
    }

    // ------------------------------------------------------------------
    // handle_entry_deletion
    // ------------------------------------------------------------------

    /**
     * handle_entry_deletion journals deletion with member name.
     */
    public function test_entry_deletion_journals_with_member_name(): void
    {
        \GFAPI::$next_entry = [
            'id' => '400',
            '96.3' => 'Eve',
            '96.6' => 'Wilson',
        ];

        $this->dbManager->shouldReceive('log_into_journal')
            ->once()
            ->with(
                42,
                'lesson_registration.delete',
                'entry:400',
                Mockery::on(function ($extra) {
                    return $extra['form_id'] === 42
                        && $extra['entry_id'] === '400'
                        && $extra['member_name'] === 'Eve Wilson'
                        && $extra['deleted'] === true;
                })
            );

        $this->sut->handle_entry_deletion('400');
    }

    /**
     * When GFAPI::get_entry fails, member_name is empty but journal still written.
     */
    public function test_entry_deletion_empty_name_when_entry_not_found(): void
    {
        \GFAPI::$next_entry = new \WP_Error('not_found', 'Entry not found');

        $this->dbManager->shouldReceive('log_into_journal')
            ->once()
            ->with(
                42,
                'lesson_registration.delete',
                'entry:500',
                Mockery::on(function ($extra) {
                    return $extra['member_name'] === ''
                        && $extra['deleted'] === true;
                })
            );

        $this->sut->handle_entry_deletion('500');
    }

    /**
     * When database manager is null, handle_entry_deletion does not crash.
     */
    public function test_entry_deletion_no_crash_without_db(): void
    {
        $nullSession = Mockery::mock();
        $nullSession->shouldReceive('get_database_manager')->andReturn(null);
        $nullSession->fields = new FieldMetaCollection([
            'member_name' => ['field_id' => 96, 'label' => 'Member Name'],
        ]);
        $this->setProperty('session', $nullSession);

        \GFAPI::$next_entry = ['id' => '600', '96.3' => 'Test', '96.6' => 'User'];

        $this->sut->handle_entry_deletion('600');
        $this->assertTrue(true);
    }
}
