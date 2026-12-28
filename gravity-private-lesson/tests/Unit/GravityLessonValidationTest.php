<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Tests for GravityPrivateLessonRegistration validation rules.
 *
 * The validation methods are private, so we use ReflectionMethod to invoke
 * them directly, passing controlled inputs.
 */
class GravityLessonValidationTest extends TestCase
{
    /** @var GravityPrivateLessonRegistration */
    private $sut;

    /** @var \ReflectionClass */
    private $reflection;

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

        $session = $this->buildMockSession();

        $this->reflection = new \ReflectionClass(GravityPrivateLessonRegistration::class);
        $this->sut = $this->reflection->newInstanceWithoutConstructor();

        $this->setProperty('session', $session);
        $this->setProperty('config_section', 'private-lesson-registration');
        $this->setProperty('form_id', 1);
        $this->setProperty('config', [
            'max_group_size' => 5,
            'finger_print'   => 'test',
        ]);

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
    // Helpers
    // ------------------------------------------------------------------

    private function buildMockSession()
    {
        $session = new \stdClass();
        $session->form_id = 1;
        $session->config = [
            'private-lesson-registration' => [
                'form_id'        => 1,
                'finger_print'   => 'test',
                'max_group_size' => 5,
            ],
        ];

        $session = \Mockery::mock($session);
        $session->shouldReceive('get_indexed_short_name')
            ->andReturnUsing(function (int $index, string $base) {
                return ($index === 1) ? $base : "{$base}_{$index}";
            });
        $session->form_id = 1;
        $session->config = [
            'private-lesson-registration' => [
                'form_id'        => 1,
                'finger_print'   => 'test',
                'max_group_size' => 5,
            ],
        ];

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

    private function buildBoundCollection(array $fieldMap): FieldMetaCollection
    {
        $raw = [];
        foreach ($fieldMap as $sn => $fid) {
            $raw[$sn] = ['field_id' => $fid];
        }
        $fc = new FieldMetaCollection($raw);

        foreach ($fieldMap as $sn => $fid) {
            $gf = new \stdClass();
            $gf->id = $fid;
            $gf->failed_validation = false;
            $gf->validation_message = '';
            $fc->by_field_id((int) $fid)->gravity_field = $gf;
        }
        return $fc;
    }

    private function buildValidationResult(array $fieldIds): array
    {
        $fields = [];
        foreach ($fieldIds as $fid) {
            $obj = new \stdClass();
            $obj->id = $fid;
            $obj->type = 'text';
            $obj->failed_validation = false;
            $obj->validation_message = '';
            $fields[] = $obj;
        }
        return [
            'is_valid' => true,
            'form'     => ['id' => 1, 'fields' => $fields],
        ];
    }

    // ------------------------------------------------------------------
    // validate_membership_authorization
    // ------------------------------------------------------------------

    public function test_logged_in_user_passes_authorization(): void
    {
        Functions\when('is_user_logged_in')->justReturn(true);

        $fc = $this->buildBoundCollection(['member_name' => '20']);
        $result = $this->buildValidationResult(['20']);

        $result = $this->invokeMethod('validate_membership_authorization', [$result, $fc, 20]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_anonymous_user_fails_authorization(): void
    {
        Functions\when('is_user_logged_in')->justReturn(false);

        $fc = $this->buildBoundCollection(['member_name' => '20']);
        $result = $this->buildValidationResult(['20']);

        $result = $this->invokeMethod('validate_membership_authorization', [$result, $fc, 20]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(20)->gravity_field->failed_validation);
        $this->assertStringContainsString('log in', $fc->by_field_id(20)->gravity_field->validation_message);
    }

    // ------------------------------------------------------------------
    // validate_num_students
    // ------------------------------------------------------------------

    public function test_num_students_within_range_passes(): void
    {
        $fc = $this->buildBoundCollection(['num_students' => '10']);
        $result = $this->buildValidationResult(['10']);

        $result = $this->invokeMethod('validate_num_students', [$result, $fc, 3, 10]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_num_students_zero_fails(): void
    {
        $fc = $this->buildBoundCollection(['num_students' => '10']);
        $result = $this->buildValidationResult(['10']);

        $result = $this->invokeMethod('validate_num_students', [$result, $fc, 0, 10]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(10)->gravity_field->failed_validation);
    }

    public function test_num_students_exceeds_max_fails(): void
    {
        $fc = $this->buildBoundCollection(['num_students' => '10']);
        $result = $this->buildValidationResult(['10']);

        $result = $this->invokeMethod('validate_num_students', [$result, $fc, 6, 10]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(10)->gravity_field->failed_validation);
        $this->assertStringContainsString('between 1 and 5', $fc->by_field_id(10)->gravity_field->validation_message);
    }

    public function test_num_students_at_max_boundary_passes(): void
    {
        $fc = $this->buildBoundCollection(['num_students' => '10']);
        $result = $this->buildValidationResult(['10']);

        $result = $this->invokeMethod('validate_num_students', [$result, $fc, 5, 10]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_num_students_skipped_when_max_is_zero(): void
    {
        $this->setProperty('config', [
            'max_group_size' => 0,
            'finger_print'   => 'test',
        ]);

        $fc = $this->buildBoundCollection(['num_students' => '10']);
        $result = $this->buildValidationResult(['10']);

        $result = $this->invokeMethod('validate_num_students', [$result, $fc, 99, 10]);

        $this->assertTrue($result['is_valid']);
    }

    /** Private and household lessons have distinct authoritative maxima. */
    public function test_num_students_uses_selected_lesson_kind_maximum(): void
    {
        $fc = $this->buildBoundCollection(['num_students' => '10']);

        $private = ['duration' => 'single-day'];
        foreach ([1, 3] as $count) {
            $result = $this->invokeMethod(
                'validate_num_students',
                [$this->buildValidationResult(['10']), $fc, $count, 10, $private]
            );
            $this->assertTrue($result['is_valid'], "Private count {$count} should pass.");
        }

        $result = $this->invokeMethod(
            'validate_num_students',
            [$this->buildValidationResult(['10']), $fc, 4, 10, $private]
        );
        $this->assertFalse($result['is_valid']);
        $this->assertStringContainsString('between 1 and 3', $fc->by_field_id(10)->gravity_field->validation_message);

        $household = ['duration' => 'multi-day'];
        $result = $this->invokeMethod(
            'validate_num_students',
            [$this->buildValidationResult(['10']), $fc, 5, 10, $household]
        );
        $this->assertTrue($result['is_valid']);

        $result = $this->invokeMethod(
            'validate_num_students',
            [$this->buildValidationResult(['10']), $fc, 6, 10, $household]
        );
        $this->assertFalse($result['is_valid']);
        $this->assertStringContainsString('between 1 and 5', $fc->by_field_id(10)->gravity_field->validation_message);

        $this->assertSame(5, $this->invokeMethod('student_limit_for_lesson', [null]));
        $this->assertSame(5, $this->invokeMethod('student_limit_for_lesson', [['duration' => 'unexpected']]));
    }

    /** Field 89 exposes the selected lesson kind's range without schema drift. */
    public function test_student_limit_updates_only_number_field_range(): void
    {
        $form = [
            'id' => 1,
            'fields' => [
                ['id' => 89, 'type' => 'number', 'label' => 'Number of Students', 'rangeMin' => 0, 'rangeMax' => 99],
                ['id' => 90, 'type' => 'text', 'label' => 'Unrelated'],
            ],
        ];

        $private = $this->invokeMethod('apply_student_limit', [$form, ['duration' => 'single-day']]);
        $this->assertSame(1, $private['fields'][0]['rangeMin']);
        $this->assertSame(3, $private['fields'][0]['rangeMax']);
        $this->assertSame($form['fields'][1], $private['fields'][1]);
        $this->assertSame($private, $this->invokeMethod('apply_student_limit', [$private, ['duration' => 'single-day']]));

        $householdField = new \stdClass();
        $householdField->id = 89;
        $householdField->type = 'number';
        $householdField->label = 'Number of Students';
        $householdField->rangeMin = 0;
        $householdField->rangeMax = 99;
        $household = $this->invokeMethod(
            'apply_student_limit',
            [['id' => 1, 'fields' => [$householdField]], ['duration' => 'multi-day']]
        );
        $this->assertSame(1, $household['fields'][0]->rangeMin);
        $this->assertSame(5, $household['fields'][0]->rangeMax);
        $this->assertSame(99, $householdField->rangeMax, 'The input form object remains untouched.');

        $fallback = $this->invokeMethod('apply_student_limit', [$form, null]);
        $this->assertSame(5, $fallback['fields'][0]['rangeMax']);
    }

    // ------------------------------------------------------------------
    // validate_youth_requirements
    // ------------------------------------------------------------------

    public function test_youth_valid_age_and_birthdate(): void
    {
        $fc = $this->buildBoundCollection([
            'age_range'   => '30',
            'student_age' => '31',
            'birth_date'  => '32',
        ]);
        $result = $this->buildValidationResult(['30', '31', '32']);

        $_POST['input_30'] = '17 years or younger';
        $_POST['input_31'] = '12';
        $_POST['input_32'] = '03/2014';

        $result = $this->invokeMethod('validate_youth_requirements', [$result, $fc, 1]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_youth_missing_age_fails(): void
    {
        $fc = $this->buildBoundCollection([
            'age_range'   => '30',
            'student_age' => '31',
            'birth_date'  => '32',
        ]);
        $result = $this->buildValidationResult(['30', '31', '32']);

        $_POST['input_30'] = '17 years or younger';
        $_POST['input_31'] = '0';
        $_POST['input_32'] = '03/2014';

        $result = $this->invokeMethod('validate_youth_requirements', [$result, $fc, 1]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_youth_missing_birthdate_fails(): void
    {
        $fc = $this->buildBoundCollection([
            'age_range'   => '30',
            'student_age' => '31',
            'birth_date'  => '32',
        ]);
        $result = $this->buildValidationResult(['30', '31', '32']);

        $_POST['input_30'] = '17 years or younger';
        $_POST['input_31'] = '12';
        $_POST['input_32'] = '';

        $result = $this->invokeMethod('validate_youth_requirements', [$result, $fc, 1]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_youth_invalid_birthdate_format_fails(): void
    {
        $fc = $this->buildBoundCollection([
            'age_range'   => '30',
            'student_age' => '31',
            'birth_date'  => '32',
        ]);
        $result = $this->buildValidationResult(['30', '31', '32']);

        $_POST['input_30'] = '17 years or younger';
        $_POST['input_31'] = '12';
        $_POST['input_32'] = '2014-03';

        $result = $this->invokeMethod('validate_youth_requirements', [$result, $fc, 1]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(32)->gravity_field->failed_validation);
    }

    public function test_youth_invalid_month_13_fails(): void
    {
        $fc = $this->buildBoundCollection([
            'age_range'   => '30',
            'student_age' => '31',
            'birth_date'  => '32',
        ]);
        $result = $this->buildValidationResult(['30', '31', '32']);

        $_POST['input_30'] = '17 years or younger';
        $_POST['input_31'] = '12';
        $_POST['input_32'] = '13/2014';

        $result = $this->invokeMethod('validate_youth_requirements', [$result, $fc, 1]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_adult_skips_youth_requirements(): void
    {
        $fc = $this->buildBoundCollection([
            'age_range'   => '30',
            'student_age' => '31',
            'birth_date'  => '32',
        ]);
        $result = $this->buildValidationResult(['30', '31', '32']);

        $_POST['input_30'] = '18 years and older';
        $_POST['input_31'] = '';
        $_POST['input_32'] = '';

        $result = $this->invokeMethod('validate_youth_requirements', [$result, $fc, 1]);

        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // validate_student_name
    // ------------------------------------------------------------------

    public function test_student_name_missing_first_fails(): void
    {
        $fc = $this->buildBoundCollection(['student_name' => '70']);
        $result = $this->buildValidationResult(['70']);

        $_POST['input_70_3'] = '';
        $_POST['input_70_6'] = 'Smith';

        $result = $this->invokeMethod('validate_student_name', [$result, $fc, 1]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_student_name_missing_last_fails(): void
    {
        $fc = $this->buildBoundCollection(['student_name' => '70']);
        $result = $this->buildValidationResult(['70']);

        $_POST['input_70_3'] = 'John';
        $_POST['input_70_6'] = '';

        $result = $this->invokeMethod('validate_student_name', [$result, $fc, 1]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_student_name_both_present_passes(): void
    {
        $fc = $this->buildBoundCollection(['student_name' => '70']);
        $result = $this->buildValidationResult(['70']);

        $_POST['input_70_3'] = 'John';
        $_POST['input_70_6'] = 'Smith';

        $result = $this->invokeMethod('validate_student_name', [$result, $fc, 1]);

        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // validate_household_lesson_selected (scenario #7)
    // ------------------------------------------------------------------

    public function test_lesson_selected_with_priv_ski_passes(): void
    {
        $fc = $this->buildBoundCollection([
            'priv_ski'   => '130',
            'priv_sb'    => '131',
            'multi_ski'  => '132',
            'multi_sb'   => '133',
            'discipline' => '15',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133', '15']);

        $_POST['input_130'] = 'Sat Jan 10, 1:00-3:15 PM';
        $_POST['input_131'] = '';
        $_POST['input_132'] = '';
        $_POST['input_133'] = '';

        $result = $this->invokeMethod('validate_household_lesson_selected', [$result, $fc]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_lesson_selected_with_pipe_value_passes(): void
    {
        $fc = $this->buildBoundCollection([
            'priv_ski'   => '130',
            'priv_sb'    => '131',
            'multi_ski'  => '132',
            'multi_sb'   => '133',
            'discipline' => '15',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133', '15']);

        $_POST['input_130'] = 'Sat Jan 10|320';

        $result = $this->invokeMethod('validate_household_lesson_selected', [$result, $fc]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_no_lesson_selected_fails(): void
    {
        $fc = $this->buildBoundCollection([
            'priv_ski'   => '130',
            'priv_sb'    => '131',
            'multi_ski'  => '132',
            'multi_sb'   => '133',
            'discipline' => '15',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133', '15']);

        $_POST['input_130'] = '';
        $_POST['input_131'] = '';
        $_POST['input_132'] = '';
        $_POST['input_133'] = '';

        $result = $this->invokeMethod('validate_household_lesson_selected', [$result, $fc]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(15)->gravity_field->failed_validation);
        $this->assertStringContainsString('Discipline', $fc->by_field_id(15)->gravity_field->validation_message);
    }

    public function test_no_lesson_selected_without_discipline_still_fails(): void
    {
        $fc = $this->buildBoundCollection([
            'priv_ski'  => '130',
            'priv_sb'   => '131',
            'multi_ski' => '132',
            'multi_sb'  => '133',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133']);

        $_POST['input_130'] = '';
        $_POST['input_131'] = '';
        $_POST['input_132'] = '';
        $_POST['input_133'] = '';

        $result = $this->invokeMethod('validate_household_lesson_selected', [$result, $fc]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_multiple_lesson_selections_fail_authoritative_validation(): void
    {
        $fc = $this->buildBoundCollection([
            'priv_ski'   => '130',
            'priv_sb'    => '131',
            'multi_ski'  => '132',
            'multi_sb'   => '133',
            'discipline' => '15',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133', '15']);

        $_POST['input_130'] = 'Private Ski';
        $_POST['input_131'] = '';
        $_POST['input_132'] = 'Household Ski';
        $_POST['input_133'] = '';

        $result = $this->invokeMethod('validate_household_lesson_selected', [$result, $fc]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(15)->gravity_field->failed_validation);
        $this->assertSame(
            'Please select exactly one lesson before submitting.',
            $fc->by_field_id(15)->gravity_field->validation_message
        );
    }

    /**
     * @dataProvider selectionCountProvider
     */
    public function test_requires_exactly_one_normal_or_waitlist_selection(array $values, bool $valid): void
    {
        $fc = $this->buildBoundCollection([
            'priv_ski' => '130',
            'priv_sb' => '131',
            'multi_ski' => '132',
            'multi_sb' => '133',
            'discipline' => '15',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133', '15']);
        foreach ([130, 131, 132, 133] as $index => $fieldId) {
            $_POST["input_{$fieldId}"] = $values[$index] ?? '';
        }

        $result = $this->invokeMethod('validate_household_lesson_selected', [$result, $fc]);

        $this->assertSame($valid, $result['is_valid']);
    }

    public static function selectionCountProvider(): iterable
    {
        yield 'one normal' => [['Normal Lesson', '', '', ''], true];
        yield 'one waitlist' => [['', 'Saturday Waitlist', '', ''], true];
        yield 'two including waitlist' => [['Normal Lesson', 'Saturday Waitlist', '', ''], false];
        yield 'three' => [['A', 'B', 'C', ''], false];
        yield 'four' => [['A', 'B', 'C', 'D'], false];
    }

    // ------------------------------------------------------------------
    // validate_lesson_capacity (scenario #8)
    // ------------------------------------------------------------------

    public function test_capacity_under_limit_passes(): void
    {
        $this->stubCapacityDeps(used: 9, limit: 10);

        $fc = $this->buildBoundCollection([
            'priv_ski'    => '130',
            'priv_sb'     => '131',
            'multi_ski'   => '132',
            'multi_sb'    => '133',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133']);

        $_POST['input_130'] = 'Sat Jan 10, 1:00-3:15 PM';

        $result = $this->invokeMethod('validate_lesson_capacity', [$result, $fc]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_capacity_exceeded_fails(): void
    {
        $this->stubCapacityDeps(used: 10, limit: 10);

        $fc = $this->buildBoundCollection([
            'priv_ski'    => '130',
            'priv_sb'     => '131',
            'multi_ski'   => '132',
            'multi_sb'    => '133',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133']);

        $_POST['input_130'] = 'Sat Jan 10, 1:00-3:15 PM';

        $result = $this->invokeMethod('validate_lesson_capacity', [$result, $fc]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(130)->gravity_field->failed_validation);
        $this->assertSame(
            'Sorry, "Sat Jan 10, 1:00-3:15 PM" is full (registration limit 10; 0 registration slots remaining). Please choose another lesson or the Waitlist.',
            $fc->by_field_id(130)->gravity_field->validation_message
        );
    }

    public function test_capacity_zero_limit_means_uncapped(): void
    {
        $this->stubCapacityDeps(used: 100, limit: 0);

        $fc = $this->buildBoundCollection([
            'priv_ski'    => '130',
            'priv_sb'     => '131',
            'multi_ski'   => '132',
            'multi_sb'    => '133',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133']);

        $_POST['input_130'] = 'Sat Jan 10, 1:00-3:15 PM';

        $result = $this->invokeMethod('validate_lesson_capacity', [$result, $fc]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_capacity_waitlist_is_exempt(): void
    {
        $this->stubCapacityDeps(used: 100, limit: 5);

        $fc = $this->buildBoundCollection([
            'priv_ski'    => '130',
            'priv_sb'     => '131',
            'multi_ski'   => '132',
            'multi_sb'    => '133',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133']);

        $_POST['input_130'] = 'Saturday Waitlist 1:00 PM';

        $result = $this->invokeMethod('validate_lesson_capacity', [$result, $fc]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_capacity_unknown_label_passes(): void
    {
        // find_by_label returns null for unknown labels
        $this->stubCapacityDeps(used: 0, limit: 5, labelFound: false);

        $fc = $this->buildBoundCollection([
            'priv_ski'    => '130',
            'priv_sb'     => '131',
            'multi_ski'   => '132',
            'multi_sb'    => '133',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133']);

        $_POST['input_130'] = 'Some Unknown Lesson';

        $result = $this->invokeMethod('validate_lesson_capacity', [$result, $fc]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_capacity_exactly_full_fails(): void
    {
        $this->stubCapacityDeps(used: 10, limit: 10);

        $fc = $this->buildBoundCollection([
            'priv_ski'    => '130',
            'priv_sb'     => '131',
            'multi_ski'   => '132',
            'multi_sb'    => '133',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133']);

        $_POST['input_130'] = 'Sat Jan 10, 1:00-3:15 PM';

        $result = $this->invokeMethod('validate_lesson_capacity', [$result, $fc]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(130)->gravity_field->failed_validation);
        $this->assertStringContainsString('full', $fc->by_field_id(130)->gravity_field->validation_message);
    }

    /**
     * @dataProvider capacityBoundaryProvider
     */
    public function test_registration_capacity_boundaries_ignore_party_size(
        int $used,
        int $limit,
        string $postedStudents,
        bool $valid
    ): void {
        $this->stubCapacityDeps($used, $limit);
        $fc = $this->buildBoundCollection([
            'priv_ski' => '130',
            'priv_sb' => '131',
            'multi_ski' => '132',
            'multi_sb' => '133',
            'num_students' => '89',
        ]);
        $result = $this->buildValidationResult(['130', '131', '132', '133', '89']);
        $_POST['input_130'] = 'Sat Jan 10, 1:00-3:15 PM';
        $_POST['input_89'] = $postedStudents;

        $result = $this->invokeMethod('validate_lesson_capacity', [$result, $fc]);

        $this->assertSame($valid, $result['is_valid']);
    }

    public static function capacityBoundaryProvider(): iterable
    {
        yield 'last slot one student' => [9, 10, '1', true];
        yield 'last slot five students' => [9, 10, '5', true];
        yield 'full missing students' => [10, 10, '', false];
        yield 'full zero students' => [10, 10, '0', false];
        yield 'full nonnumeric students' => [10, 10, 'many', false];
        yield 'limit one free' => [0, 1, '5', true];
        yield 'limit one full' => [1, 1, '1', false];
        yield 'overused' => [11, 10, '3', false];
    }

    public function test_best_effort_validation_uses_only_observed_inventory(): void
    {
        $fc = $this->buildBoundCollection([
            'priv_ski' => '130',
            'priv_sb' => '131',
            'multi_ski' => '132',
            'multi_sb' => '133',
        ]);
        $_POST['input_130'] = 'Sat Jan 10, 1:00-3:15 PM';

        $this->stubCapacityDeps(0, 1);
        $this->assertTrue($this->invokeMethod(
            'validate_lesson_capacity',
            [$this->buildValidationResult(['130', '131', '132', '133']), $fc]
        )['is_valid']);
        $this->assertTrue($this->invokeMethod(
            'validate_lesson_capacity',
            [$this->buildValidationResult(['130', '131', '132', '133']), $fc]
        )['is_valid']);

        $this->stubCapacityDeps(1, 1);
        $this->assertFalse($this->invokeMethod(
            'validate_lesson_capacity',
            [$this->buildValidationResult(['130', '131', '132', '133']), $fc]
        )['is_valid']);
    }

    // ------------------------------------------------------------------
    // Capacity test helpers
    // ------------------------------------------------------------------

    private function stubCapacityDeps(int $used, int $limit, bool $labelFound = true): void
    {
        Functions\stubs([
            'esc_html' => fn($s) => $s,
        ]);

        // Seed GFAPI::get_entries to return $used registrations.
        \GFAPI::$next_entries = [];
        if ($used > 0) {
            // One synthetic active registration per used slot.
            for ($i = 0; $i < $used; $i++) {
                \GFAPI::$next_entries[] = [
                    'id'  => (string) (1000 + $i),
                    '130' => 'Sat Jan 10, 1:00-3:15 PM',
                    '89'  => '1',
                ];
            }
        }

        // Seed LessonCatalog singleton
        \skibacs\coaching\LessonCatalog::reset();
        $catalogRef = new \ReflectionClass(\skibacs\coaching\LessonCatalog::class);

        // Create instance without calling constructor
        $inst = $catalogRef->newInstanceWithoutConstructor();
        $lessonsProp = $catalogRef->getProperty('lessons');
        $lessonsProp->setAccessible(true);

        if ($labelFound) {
            $lessonsProp->setValue($inst, [
                [
                    'slug'      => 'sat-jan-10-ski',
                    'select'    => 'priv_ski',
                    'label'     => 'Sat Jan 10, 1:00-3:15 PM',
                    'sport'     => 'ski',
                    'duration'  => 'single-day',
                    'time_slot' => 'Saturday Afternoon',
                    'limit'     => $limit,
                ],
                [
                    'slug'      => 'sat-waitlist-ski',
                    'select'    => 'priv_ski',
                    'label'     => 'Saturday Waitlist 1:00 PM',
                    'sport'     => 'ski',
                    'duration'  => 'single-day',
                    'time_slot' => 'Saturday Afternoon',
                    'limit'     => $limit,
                ],
            ]);
        } else {
            $lessonsProp->setValue($inst, []);
        }

        $singletonProp = $catalogRef->getProperty('instance');
        $singletonProp->setAccessible(true);
        $singletonProp->setValue(null, $inst);
    }

    public function test_confirmation_escapes_entry_values(): void
    {
        Functions\stubs([
            'esc_html' => static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); },
        ]);
        $session = $this->buildMockSession();
        $session->fields = new \skibacs\coaching\core\FieldMetaCollection([
            'member_name' => ['field_id' => '3'],
            'note'        => ['field_id' => '4'],
        ]);
        $this->setProperty('session', $session);
        $message = $this->invokeMethod('replace_variables', [
            '<b>{note}</b> {confirmation_number}', [], ['id' => 9, '3.6' => '<i>Doe', '4' => '<script>x</script>'],
        ]);
        $this->assertSame('<b>&lt;script&gt;x&lt;/script&gt;</b> &lt;i&gt;Doe-9', $message);
    }
}
