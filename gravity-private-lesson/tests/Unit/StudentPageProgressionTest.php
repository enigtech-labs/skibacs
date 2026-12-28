<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Request-level progression contract for the private-lesson registration form.
 *
 * Gravity Forms validates only the fields that live on the page being
 * submitted, but the plugin validation filter runs on every page. When a rule
 * flags a field on a page the visitor has not reached yet, Gravity Forms treats
 * that field's page as the first page with an error and sends the visitor
 * straight to it, skipping the pages in between.
 *
 * These tests drive the real validation entry point with the exact request
 * variables a browser posts on the deployed form — `gform_source_page_number`,
 * `gform_target_page_number`, `input_89` for the student count and
 * `input_<id>_3` / `input_<id>_6` for each student name — and assert that a
 * three-person registration advances page 2 -> 3 -> 4 -> 5, collecting
 * Student 1, then Student 2, then Student 3.
 *
 * Field ids and page numbers are read from the canonical generated form rather
 * than hard-coded, so the contract stays bound to the deployed schema.
 */
class StudentPageProgressionTest extends TestCase
{
    /** Form id of the deployed private-lesson registration form. */
    private const FORM_ID = 43;

    /** Student name field ids, in required student order. */
    private const STUDENT_NAME_FIELD_IDS = [1 => 71, 2 => 271, 3 => 471, 4 => 671, 5 => 871];

    private const STUDENT_COUNT_FIELD_ID = 89;
    private const MEMBER_NAME_FIELD_ID = 96;
    private const DISCIPLINE_FIELD_ID = 129;
    private const LESSON_SELECT_FIELD_ID = 130;
    private const HOUSEHOLD_LESSON_SELECT_FIELD_ID = 132;

    /** @var array<int, int> field id => page number, from the canonical form. */
    private static array $pages = [];

    private GravityPrivateLessonRegistration $sut;

    private \ReflectionClass $reflection;

    private FieldMetaCollection $fields;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $root = dirname(__DIR__, 2);
        $artifact = $root . '/build/form/private-lesson-autogen.json';

        $decoded = json_decode((string) file_get_contents($artifact), true);
        $form = $decoded['0'] ?? null;
        if (!is_array($form) || empty($form['fields'])) {
            self::fail('canonical generated form artifact has no fields');
        }

        $page = 1;
        foreach ($form['fields'] as $field) {
            if (($field['type'] ?? '') === 'page') {
                $page++;
            }
            self::$pages[(int) $field['id']] = $page;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        Functions\stubs([
            'add_filter' => null,
            'add_action' => null,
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
            'esc_html' => function ($t) { return $t; },
            'get_option' => false,
        ]);
        Functions\when('is_user_logged_in')->justReturn(true);

        $this->reflection = new \ReflectionClass(GravityPrivateLessonRegistration::class);
        $this->sut = $this->reflection->newInstanceWithoutConstructor();

        $this->setProperty('session', $this->buildMockSession());
        $this->setProperty('config_section', 'private-lesson-registration');
        $this->setProperty('form_id', self::FORM_ID);
        $this->setProperty('config', [
            'max_group_size' => 5,
            'finger_print'   => 'private-lesson-registration',
        ]);

        $map = [
            'member_name'    => self::MEMBER_NAME_FIELD_ID,
            'discipline'     => self::DISCIPLINE_FIELD_ID,
            'priv_ski'       => self::LESSON_SELECT_FIELD_ID,
            'multi_ski'      => self::HOUSEHOLD_LESSON_SELECT_FIELD_ID,
            'num_students'   => self::STUDENT_COUNT_FIELD_ID,
        ];
        foreach (self::STUDENT_NAME_FIELD_IDS as $student => $fid) {
            $map[$student === 1 ? 'student_name' : "student_name_{$student}"] = $fid;
        }

        $this->fields = $this->buildCollection($map);
        $this->setProperty('session', $this->buildMockSession($this->fields));

        $this->seedLessonCatalog();

        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = [];
        \GFAPI::reset();
        if (class_exists(\skibacs\coaching\LessonCatalog::class)) {
            \skibacs\coaching\LessonCatalog::reset();
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Contracts
    // ------------------------------------------------------------------

    /**
     * The student pages must be laid out after the page that collects the
     * student count, one page per student, in ascending student order. This is
     * the premise the progression contracts below depend on.
     */
    public function test_student_pages_follow_the_student_count_page_in_order(): void
    {
        $count_page = self::$pages[self::STUDENT_COUNT_FIELD_ID];
        $previous = $count_page;

        foreach (self::STUDENT_NAME_FIELD_IDS as $student => $fid) {
            $page = self::$pages[$fid];
            $this->assertGreaterThan(
                $previous,
                $page,
                "Student {$student} must be collected after the preceding page"
            );
            $previous = $page;
        }
    }

    /**
     * The reported defect: submitting the student-count page for a three-person
     * lesson flagged every student name, so the visitor was sent to Student 3
     * without ever seeing Student 1 or Student 2.
     */
    public function test_submitting_the_student_count_page_does_not_flag_unreached_students(): void
    {
        $this->postStudentCountPage(3);

        $result = $this->validate();

        $this->assertTrue($result['is_valid'], 'advancing off the student-count page must be valid');
        $this->assertSame([], $this->flaggedFieldIds());
    }

    /**
     * @dataProvider studentCountProvider
     */
    public function test_each_student_is_collected_in_order($count, array $expected): void
    {
        $collected = [];

        $this->postStudentCountPage($count);
        $result = $this->validate();
        $this->assertTrue($result['is_valid'], "count page must advance for {$count} student(s)");
        $this->assertSame([], $this->flaggedFieldIds());

        foreach ($expected as $student) {
            $page = self::$pages[self::STUDENT_NAME_FIELD_IDS[$student]];

            // The visitor is on this student's page and has not filled it in
            // yet: only this student may be flagged, never a later one.
            $this->postStudentPage($count, $page, $student - 1);
            $result = $this->validate();
            $this->assertFalse($result['is_valid'], "Student {$student} name must be required on its own page");
            $this->assertSame(
                [self::STUDENT_NAME_FIELD_IDS[$student]],
                $this->flaggedFieldIds(),
                "only Student {$student} may be flagged while on Student {$student}'s page"
            );

            // With the name supplied the visitor advances to the next page.
            $this->postStudentPage($count, $page, $student);
            $result = $this->validate();
            $this->assertTrue($result['is_valid'], "Student {$student} page must advance once completed");
            $this->assertSame([], $this->flaggedFieldIds());

            $collected[] = $student;
        }

        $this->assertSame($expected, $collected);
    }

    public function studentCountProvider(): array
    {
        return [
            '1 student'  => [1, [1]],
            '2 students' => [2, [1, 2]],
            '3 students' => [3, [1, 2, 3]],
            '5 students' => [5, [1, 2, 3, 4, 5]],
        ];
    }

    /**
     * Page scoping must not weaken the final submission: every student is still
     * validated when the form is submitted.
     */
    public function test_final_submission_still_validates_every_student(): void
    {
        $this->postStudentCountPage(3);
        $this->fillStudents(2);
        $_POST["gform_source_page_number_" . self::FORM_ID] = (string) self::$pages[self::STUDENT_NAME_FIELD_IDS[3]];
        $_POST["gform_target_page_number_" . self::FORM_ID] = '0';

        $result = $this->validate();

        $this->assertFalse($result['is_valid'], 'a missing student name must block submission');
        $this->assertSame([self::STUDENT_NAME_FIELD_IDS[3]], $this->flaggedFieldIds());
    }

    public function test_final_submission_passes_when_every_student_is_named(): void
    {
        $this->postStudentCountPage(3);
        $this->fillStudents(3);
        $_POST["gform_source_page_number_" . self::FORM_ID] = (string) self::$pages[self::STUDENT_NAME_FIELD_IDS[3]];
        $_POST["gform_target_page_number_" . self::FORM_ID] = '0';

        $result = $this->validate();

        $this->assertTrue($result['is_valid']);
        $this->assertSame([], $this->flaggedFieldIds());
    }

    /**
     * The student count itself is only enforced once its own page is submitted,
     * so leaving page 1 is not blocked by a value that cannot have been entered.
     */
    public function test_student_count_is_not_enforced_before_its_page_is_reached(): void
    {
        $this->postBase();
        $_POST["gform_source_page_number_" . self::FORM_ID] = '1';
        $_POST["gform_target_page_number_" . self::FORM_ID] = '2';

        $result = $this->validate();

        $this->assertTrue($result['is_valid']);
        $this->assertSame([], $this->flaggedFieldIds());
    }

    public function test_student_count_is_enforced_on_its_own_page(): void
    {
        $this->postStudentCountPage(9);

        $result = $this->validate();

        $this->assertFalse($result['is_valid']);
        $this->assertContains(self::STUDENT_COUNT_FIELD_ID, $this->flaggedFieldIds());
    }

    // ------------------------------------------------------------------
    // Request helpers
    // ------------------------------------------------------------------

    private function postBase(bool $household = false): void
    {
        $select_field_id = $household
            ? self::HOUSEHOLD_LESSON_SELECT_FIELD_ID
            : self::LESSON_SELECT_FIELD_ID;
        $lesson_label = $household
            ? 'Sat Jan 10-12, Household'
            : 'Sat Jan 10, 1:00-3:15 PM';
        $_POST = [
            'gform_submit'                        => (string) self::FORM_ID,
            'is_submit_' . self::FORM_ID          => '1',
            'input_' . self::DISCIPLINE_FIELD_ID  => $household
                ? 'Alpine Skiing (Household Group)'
                : 'Alpine Skiing (Single-day Private)',
            'input_' . $select_field_id            => $lesson_label,
            'input_' . self::MEMBER_NAME_FIELD_ID . '_3' => 'Testy',
            'input_' . self::MEMBER_NAME_FIELD_ID . '_6' => 'Member',
        ];
    }

    private function postStudentCountPage(int $count): void
    {
        $this->postBase($count > 3);
        $count_page = self::$pages[self::STUDENT_COUNT_FIELD_ID];
        $_POST['input_' . self::STUDENT_COUNT_FIELD_ID] = (string) $count;
        $_POST['gform_source_page_number_' . self::FORM_ID] = (string) $count_page;
        $_POST['gform_target_page_number_' . self::FORM_ID] = (string) ($count_page + 1);
    }

    private function postStudentPage(int $count, int $page, int $filled): void
    {
        $this->postStudentCountPage($count);
        $this->fillStudents($filled);
        $_POST['gform_source_page_number_' . self::FORM_ID] = (string) $page;
        $_POST['gform_target_page_number_' . self::FORM_ID] = (string) ($page + 1);
    }

    private function fillStudents(int $upto): void
    {
        for ($i = 1; $i <= $upto; $i++) {
            $fid = self::STUDENT_NAME_FIELD_IDS[$i];
            $_POST["input_{$fid}_3"] = "Student{$i}";
            $_POST["input_{$fid}_6"] = 'Tester';
        }
    }

    private function validate(): array
    {
        foreach ($this->fields->all() as $meta) {
            if ($meta->gravity_field) {
                $meta->gravity_field->failed_validation = false;
                $meta->gravity_field->validation_message = '';
            }
        }

        return $this->invokeMethod('validate_post_data', [[
            'is_valid' => true,
            'form'     => $this->formArray(),
        ]]);
    }

    /** @return int[] */
    private function flaggedFieldIds(): array
    {
        $flagged = [];
        foreach ($this->fields->all() as $meta) {
            if ($meta->gravity_field && !empty($meta->gravity_field->failed_validation)) {
                $flagged[] = (int) $meta->gravity_field->id;
            }
        }
        sort($flagged);

        return $flagged;
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    /**
     * Seed the lesson catalog with a single uncapped lesson so the capacity
     * rule is deterministic and never masks a sequencing failure.
     */
    private function seedLessonCatalog(): void
    {
        \GFAPI::$next_entries = [];

        \skibacs\coaching\LessonCatalog::reset();
        $ref = new \ReflectionClass(\skibacs\coaching\LessonCatalog::class);
        $instance = $ref->newInstanceWithoutConstructor();

        $lessons = $ref->getProperty('lessons');
        $lessons->setAccessible(true);
        $lessons->setValue($instance, [
            [
                'slug'      => 'sat-jan-10-ski',
                'select'    => 'priv_ski',
                'label'     => 'Sat Jan 10, 1:00-3:15 PM',
                'sport'     => 'ski',
                'duration'  => 'single-day',
                'time_slot' => 'Saturday Afternoon',
                'limit'     => 0,
            ],
            [
                'slug'      => 'sat-jan-10-household-ski',
                'select'    => 'multi_ski',
                'label'     => 'Sat Jan 10-12, Household',
                'sport'     => 'ski',
                'duration'  => 'multi-day',
                'time_slot' => 'Saturday Afternoon',
                'limit'     => 0,
            ],
        ]);

        $singleton = $ref->getProperty('instance');
        $singleton->setAccessible(true);
        $singleton->setValue(null, $instance);
    }

    private function buildCollection(array $map): FieldMetaCollection
    {
        $raw = [];
        foreach ($map as $sn => $fid) {
            $raw[$sn] = ['field_id' => $fid];
        }

        return new FieldMetaCollection($raw);
    }

    private function formArray(): array
    {
        $fields = [];
        foreach ($this->fields->all() as $meta) {
            $fid = (int) $meta->field_id;
            $field = new \stdClass();
            $field->id = $fid;
            $field->type = 'text';
            $field->pageNumber = self::$pages[$fid] ?? 1;
            $field->failed_validation = false;
            $field->validation_message = '';
            $fields[] = $field;
        }

        return ['id' => self::FORM_ID, 'fields' => $fields];
    }

    private function buildMockSession(?FieldMetaCollection $fields = null)
    {
        $config = [
            'private-lesson-registration' => [
                'form_id'        => self::FORM_ID,
                'finger_print'   => 'private-lesson-registration',
                'max_group_size' => 5,
            ],
        ];

        $session = new \stdClass();
        $session = \Mockery::mock($session);
        $session->shouldReceive('get_indexed_short_name')
            ->andReturnUsing(function (int $index, string $base) {
                return ($index === 1) ? $base : "{$base}_{$index}";
            });
        $session->form_id = self::FORM_ID;
        $session->config = $config;
        $session->fields = $fields;

        return $session;
    }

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

    private function invokeMethod(string $name, array $args = [])
    {
        $class = $this->reflection;
        while ($class) {
            if ($class->hasMethod($name)) {
                $method = $class->getMethod($name);
                $method->setAccessible(true);
                return $method->invokeArgs($this->sut, $args);
            }
            $class = $class->getParentClass();
        }
        throw new \RuntimeException("Method {$name} not found");
    }
}
