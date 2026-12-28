<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\lesson\GravityLessonRegistration;
use skibacs\core\FieldMetaCollection;

/**
 * Tests for GravityLessonRegistration validation rules.
 *
 * The validation methods are private, so we use ReflectionMethod to invoke
 * them directly, passing controlled inputs. This avoids heavy refactoring
 * while testing business-critical validation logic.
 */
class GravityLessonValidationTest extends TestCase
{
    /** @var GravityLessonRegistration */
    private $sut;

    /** @var \ReflectionClass */
    private $reflection;

    protected function setUp(): void
    {
        parent::setUp();

        // Stub WP functions the constructor / registration chain calls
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
            'get_user_meta'       => function () { return []; },
        ]);

        // Build a minimal session mock
        $session = $this->buildMockSession();

        // Create the SUT bypassing the constructor's hook registration
        $this->reflection = new \ReflectionClass(GravityLessonRegistration::class);
        $this->sut = $this->reflection->newInstanceWithoutConstructor();

        // Set required properties
        $this->setProperty('session', $session);
        $this->setProperty('config_section', 'group-lesson-registration');
        $this->setProperty('form_id', 1);

        // Clear $_POST between tests
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = [];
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
            'group-lesson-registration' => [
                'form_id'      => 1,
                'finger_print' => 'test',
                'fid_map'      => [],
                'role_attributes' => [
                    'member' => [
                        'pricing_tier'   => 'member',
                        'max_group_size' => 6,
                    ],
                    'guest' => [
                        'pricing_tier'   => 'guest',
                        'max_group_size' => 2,
                    ],
                    'instructor' => [
                        'pricing_tier'   => 'instructor',
                        'max_group_size' => 6,
                    ],
                ],
            ],
        ];

        // Add get_indexed_short_name to the mock
        $session = \Mockery::mock($session);
        $session->shouldReceive('get_indexed_short_name')
            ->andReturnUsing(function (int $index, string $base) {
                $suffix = ($index === 1) ? '' : "_{$index}";
                return $base . $suffix;
            });

        return $session;
    }

    private function setProperty(string $name, $value): void
    {
        // Walk up the class hierarchy to find the property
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

    /**
     * Build a FieldMetaCollection with gravity_field set on each FieldMeta.
     *
     * @param array $fieldMap  short_name => field_id pairs
     * @return FieldMetaCollection
     */
    private function buildBoundCollection(array $fieldMap, array $pageMap = []): FieldMetaCollection
    {
        $raw = [];
        foreach ($fieldMap as $sn => $fid) {
            $raw[$sn] = ['field_id' => $fid];
            if (isset($pageMap[$sn])) {
                $raw[$sn]['page_name'] = $pageMap[$sn];
            }
        }
        $fc = new FieldMetaCollection($raw);

        // Simulate bind() by manually setting gravity_field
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
    // Rule 1: validate_num_people
    // ------------------------------------------------------------------

    public function test_validate_num_people_valid_within_range(): void
    {
        $fc = $this->buildBoundCollection(['num_people' => '10']);
        $result = $this->buildValidationResult(['10']);

        // Force role_attributes so get_role_attribute works
        $this->setRoleAttributes('member', 6, 'member');

        $result = $this->invokeMethod('validate_num_people', [$result, $fc, 3, '10']);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($fc->by_field_id(10)->gravity_field->failed_validation);
    }

    public function test_validate_num_people_zero_is_invalid(): void
    {
        $fc = $this->buildBoundCollection(['num_people' => '10']);
        $result = $this->buildValidationResult(['10']);
        $this->setRoleAttributes('member', 6, 'member');

        $result = $this->invokeMethod('validate_num_people', [$result, $fc, 0, '10']);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(10)->gravity_field->failed_validation);
    }

    public function test_validate_num_people_exceeds_max(): void
    {
        $fc = $this->buildBoundCollection(['num_people' => '10']);
        $result = $this->buildValidationResult(['10']);
        $this->setRoleAttributes('guest', 2, 'guest');

        $result = $this->invokeMethod('validate_num_people', [$result, $fc, 5, '10']);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(10)->gravity_field->failed_validation);
        $this->assertStringContainsString('between 1 and 2', $fc->by_field_id(10)->gravity_field->validation_message);
    }

    public function test_validate_num_people_at_max_boundary(): void
    {
        $fc = $this->buildBoundCollection(['num_people' => '10']);
        $result = $this->buildValidationResult(['10']);
        $this->setRoleAttributes('member', 6, 'member');

        $result = $this->invokeMethod('validate_num_people', [$result, $fc, 6, '10']);

        $this->assertTrue($result['is_valid']);
    }

    public function test_validate_num_people_skipped_when_max_is_zero(): void
    {
        $fc = $this->buildBoundCollection(['num_people' => '10']);
        $result = $this->buildValidationResult(['10']);
        $this->setRoleAttributes('unknown', 0, 'none');

        // max_group_size=0 means no range check (handled by membership auth)
        $result = $this->invokeMethod('validate_num_people', [$result, $fc, 99, '10']);

        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // Rule 8: validate_membership_authorization
    // ------------------------------------------------------------------

    public function test_authorized_member_passes(): void
    {
        $fc = $this->buildBoundCollection(['member_name' => '20']);
        $result = $this->buildValidationResult(['20']);
        $this->setRoleAttributes('member', 6, 'member');

        $result = $this->invokeMethod('validate_membership_authorization', [$result, $fc, '20']);

        $this->assertTrue($result['is_valid']);
    }

    public function test_unauthorized_user_fails(): void
    {
        $fc = $this->buildBoundCollection(['member_name' => '20']);
        $result = $this->buildValidationResult(['20']);
        $this->setRoleAttributes('subscriber', 0, 'none');

        $result = $this->invokeMethod('validate_membership_authorization', [$result, $fc, '20']);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(20)->gravity_field->failed_validation);
        $this->assertStringContainsString('not eligible', $fc->by_field_id(20)->gravity_field->validation_message);
    }

    public function test_zero_max_group_size_blocks_registration(): void
    {
        $fc = $this->buildBoundCollection(['member_name' => '20']);
        $result = $this->buildValidationResult(['20']);
        $this->setRoleAttributes('guest', 0, 'guest');

        $result = $this->invokeMethod('validate_membership_authorization', [$result, $fc, '20']);

        $this->assertFalse($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // Rule 2: validate_youth_requirements
    // ------------------------------------------------------------------

    public function test_youth_valid_age_and_birthdate(): void
    {
        $fc = $this->buildBoundCollection(['student_age' => '30', 'birth_date' => '31']);
        $result = $this->buildValidationResult(['30', '31']);

        $result = $this->invokeMethod('validate_youth_requirements', [
            $result,
            '17 years or younger', 12,
            $fc->by_field_id(30),
            '03/2014',
            $fc->by_field_id(31),
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_youth_missing_age_fails(): void
    {
        $fc = $this->buildBoundCollection(['student_age' => '30', 'birth_date' => '31']);
        $result = $this->buildValidationResult(['30', '31']);

        $result = $this->invokeMethod('validate_youth_requirements', [
            $result,
            '17 years or younger', 0,
            $fc->by_field_id(30),
            '03/2014',
            $fc->by_field_id(31),
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(30)->gravity_field->failed_validation);
    }

    public function test_youth_missing_birthdate_fails(): void
    {
        $fc = $this->buildBoundCollection(['student_age' => '30', 'birth_date' => '31']);
        $result = $this->buildValidationResult(['30', '31']);

        $result = $this->invokeMethod('validate_youth_requirements', [
            $result,
            '17 years or younger', 12,
            $fc->by_field_id(30),
            '',
            $fc->by_field_id(31),
        ]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_youth_invalid_birthdate_format_fails(): void
    {
        $fc = $this->buildBoundCollection(['student_age' => '30', 'birth_date' => '31']);
        $result = $this->buildValidationResult(['30', '31']);

        $result = $this->invokeMethod('validate_youth_requirements', [
            $result,
            '17 years or younger', 12,
            $fc->by_field_id(30),
            '2014-03',  // Wrong format (should be MM/YYYY)
            $fc->by_field_id(31),
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(31)->gravity_field->failed_validation);
        $this->assertStringContainsString('MM/YYYY', $fc->by_field_id(31)->gravity_field->validation_message);
    }

    public function test_youth_invalid_month_13_fails(): void
    {
        $fc = $this->buildBoundCollection(['student_age' => '30', 'birth_date' => '31']);
        $result = $this->buildValidationResult(['30', '31']);

        $result = $this->invokeMethod('validate_youth_requirements', [
            $result,
            '17 years or younger', 12,
            $fc->by_field_id(30),
            '13/2014',
            $fc->by_field_id(31),
        ]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_adult_skips_youth_requirements(): void
    {
        $fc = $this->buildBoundCollection(['student_age' => '30', 'birth_date' => '31']);
        $result = $this->buildValidationResult(['30', '31']);

        // age_group is adult → youth validation should be skipped
        $result = $this->invokeMethod('validate_youth_requirements', [
            $result,
            '18 years and older', 0,
            $fc->by_field_id(30),
            '',
            $fc->by_field_id(31),
        ]);

        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // Rules 3-5: validate_lesson_group
    // ------------------------------------------------------------------

    public function test_adult_cannot_select_youth_group(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Youth Group',
            $fc->by_field_id(40),
            '18 years and older',
            25,
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertStringContainsString('cannot register for Youth or Jetsters', $fc->by_field_id(40)->gravity_field->validation_message);
    }

    public function test_adult_cannot_select_jetsters_group(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Jetsters Group',
            $fc->by_field_id(40),
            '18 years and older',
            25,
        ]);

        $this->assertFalse($result['is_valid']);
    }

    public function test_adult_can_select_adult_group(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Adult Group',
            $fc->by_field_id(40),
            '18 years and older',
            25,
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_age_15_17_must_select_youth_or_adult(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Jetsters Group',
            $fc->by_field_id(40),
            '17 years or younger',
            16,
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertStringContainsString('15–17', $fc->by_field_id(40)->gravity_field->validation_message);
    }

    public function test_age_16_youth_group_passes(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Youth Group',
            $fc->by_field_id(40),
            '17 years or younger',
            16,
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_age_16_adult_group_passes(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Adult Group',
            $fc->by_field_id(40),
            '17 years or younger',
            16,
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_age_10_cannot_select_jetsters(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Jetsters Group',
            $fc->by_field_id(40),
            '17 years or younger',
            10,
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertStringContainsString('aged 5–6', $fc->by_field_id(40)->gravity_field->validation_message);
    }

    public function test_age_10_cannot_select_adult_group(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Adult Group',
            $fc->by_field_id(40),
            '17 years or younger',
            10,
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertStringContainsString('less than 15', $fc->by_field_id(40)->gravity_field->validation_message);
    }

    public function test_age_10_youth_group_passes(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Youth Group',
            $fc->by_field_id(40),
            '17 years or younger',
            10,
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_age_5_must_select_jetsters(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Youth Group',
            $fc->by_field_id(40),
            '17 years or younger',
            5,
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertStringContainsString('5–6 must register for Jetsters', $fc->by_field_id(40)->gravity_field->validation_message);
    }

    public function test_age_6_jetsters_passes(): void
    {
        $fc = $this->buildBoundCollection(['lesson_group' => '40']);
        $result = $this->buildValidationResult(['40']);

        $result = $this->invokeMethod('validate_lesson_group', [
            $result,
            'Jetsters Group',
            $fc->by_field_id(40),
            '17 years or younger',
            6,
        ]);

        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // Page-scoped validation: a field may only raise an error once the page
    // holding it has been submitted.
    // ------------------------------------------------------------------

    /** Fields for one student, all on the same page. */
    private function buildStudentPageCollection(int $i, string $page): FieldMetaCollection
    {
        $suffix = ($i === 1) ? '' : "_{$i}";
        $map = [
            "student_name{$suffix}"       => (string) (10 * $i + 1),
            "lesson_group{$suffix}"       => (string) (10 * $i + 2),
            "adult_group_lesson{$suffix}" => (string) (10 * $i + 3),
        ];
        $pages = array_fill_keys(array_keys($map), $page);
        return $this->buildBoundCollection($map, $pages);
    }

    public function test_unsubmitted_student_page_raises_no_validation_error(): void
    {
        $fc = $this->buildStudentPageCollection(2, 'page3');
        $result = $this->buildValidationResult(['21', '22', '23']);

        // User is submitting page 1; student 2 lives on page 3 and has not been
        // shown yet, so nothing about that student may be reported.
        $result = $this->invokeMethod('validate_student', [$result, $fc, 2, 1]);

        $this->assertTrue($result['is_valid']);
        foreach (['21', '22', '23'] as $fid) {
            $gf = $fc->by_field_id((int) $fid)->gravity_field;
            $this->assertFalse($gf->failed_validation, "field {$fid} must not be flagged");
            $this->assertSame('', $gf->validation_message);
        }
    }

    public function test_submitted_student_page_still_reports_missing_lesson(): void
    {
        $fc = $this->buildStudentPageCollection(2, 'page3');
        $result = $this->buildValidationResult(['21', '22', '23']);

        // Student 2's page has been submitted with a group but no lesson.
        $_POST['input_22'] = 'Adult Group';

        $result = $this->invokeMethod('validate_student', [$result, $fc, 2, 3]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(23)->gravity_field->failed_validation);
        $this->assertStringContainsString(
            'Please select a lesson',
            $fc->by_field_id(23)->gravity_field->validation_message
        );
    }

    public function test_single_page_submission_validates_every_student(): void
    {
        $fc = $this->buildStudentPageCollection(2, 'page3');
        $result = $this->buildValidationResult(['21', '22', '23']);
        $_POST['input_22'] = 'Adult Group';

        // source page 0 => not a multi-page advance; nothing may be skipped.
        $result = $this->invokeMethod('validate_student', [$result, $fc, 2, 0]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(23)->gravity_field->failed_validation);
    }

    public function test_paging_backwards_skips_validation(): void
    {
        $fc = $this->buildStudentPageCollection(1, 'page2');
        $result = $this->buildValidationResult(['11', '12', '13']);

        // Previous button: target page is behind the source page.
        $_POST['gform_source_page_number_1'] = '3';
        $_POST['gform_target_page_number_1'] = '2';

        $session = $this->buildMockSession();
        $session->fields = $fc;
        $this->setProperty('session', $session);

        $result = $this->invokeMethod('validate_post_data', [$result]);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($fc->by_field_id(11)->gravity_field->failed_validation);
    }

    // ------------------------------------------------------------------
    // Rule 6: validate_lesson_required
    // ------------------------------------------------------------------

    public function test_lesson_required_when_group_selected(): void
    {
        $fc = $this->buildBoundCollection(['adult_group_lesson' => '50']);
        $result = $this->buildValidationResult(['50']);

        // No POST data for the lesson field → should fail
        $result = $this->invokeMethod('validate_lesson_required', [
            $result, $fc, 1, 'Adult Group',
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(50)->gravity_field->failed_validation);
        $this->assertStringContainsString('Please select a lesson', $fc->by_field_id(50)->gravity_field->validation_message);
    }

    public function test_lesson_required_passes_when_selected(): void
    {
        $fc = $this->buildBoundCollection(['adult_group_lesson' => '50']);
        $result = $this->buildValidationResult(['50']);

        $_POST['input_50'] = 'Beginner|$50.00';

        $result = $this->invokeMethod('validate_lesson_required', [
            $result, $fc, 1, 'Adult Group',
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_lesson_required_skipped_when_no_group(): void
    {
        $fc = $this->buildBoundCollection(['adult_group_lesson' => '50']);
        $result = $this->buildValidationResult(['50']);

        // Empty lesson_group → skip validation
        $result = $this->invokeMethod('validate_lesson_required', [
            $result, $fc, 1, '',
        ]);

        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // Rule 7: validate_student_level (Boomers)
    // ------------------------------------------------------------------

    public function test_boomers_requires_level_4(): void
    {
        $fc = $this->buildBoundCollection(['ability_level' => '60']);
        $result = $this->buildValidationResult(['60']);

        $result = $this->invokeMethod('validate_student_level', [
            $result,
            'Boomers Ski',
            3,
            $fc->by_field_id(60),
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($fc->by_field_id(60)->gravity_field->failed_validation);
        $this->assertStringContainsString('Level 4', $fc->by_field_id(60)->gravity_field->validation_message);
    }

    public function test_boomers_level_4_passes(): void
    {
        $fc = $this->buildBoundCollection(['ability_level' => '60']);
        $result = $this->buildValidationResult(['60']);

        $result = $this->invokeMethod('validate_student_level', [
            $result,
            'Boomers Snowboard',
            4,
            $fc->by_field_id(60),
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_boomers_level_5_passes(): void
    {
        $fc = $this->buildBoundCollection(['ability_level' => '60']);
        $result = $this->buildValidationResult(['60']);

        $result = $this->invokeMethod('validate_student_level', [
            $result,
            'Boomers Advanced',
            5,
            $fc->by_field_id(60),
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_non_boomers_lesson_skips_level_check(): void
    {
        $fc = $this->buildBoundCollection(['ability_level' => '60']);
        $result = $this->buildValidationResult(['60']);

        $result = $this->invokeMethod('validate_student_level', [
            $result,
            'Beginner Ski',
            1,
            $fc->by_field_id(60),
        ]);

        $this->assertTrue($result['is_valid']);
    }

    public function test_empty_lesson_name_skips_level_check(): void
    {
        $fc = $this->buildBoundCollection(['ability_level' => '60']);
        $result = $this->buildValidationResult(['60']);

        $result = $this->invokeMethod('validate_student_level', [
            $result,
            '',
            0,
            $fc->by_field_id(60),
        ]);

        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // Student name validation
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
    // Helper: set role_attributes on the SUT
    // ------------------------------------------------------------------

    private function setRoleAttributes(string $membership, int $maxGroupSize, string $matchedRole): void
    {
        $attrs = [
            'pricing_tier'   => $membership === 'instructor' ? 'instructor' : ($membership === 'member' ? 'member' : 'guest'),
            'max_group_size' => $maxGroupSize,
            'membership'     => $membership,
            'matched_role'   => $matchedRole,
        ];

        $this->setProperty('role_attributes', $attrs);
    }

    // ------------------------------------------------------------------
    // Submitted values are escaped in HTML
    // ------------------------------------------------------------------

    private function useEscaping(FieldMetaCollection $fc): void
    {
        Functions\stubs([
            'esc_html'   => static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); },
            'get_option' => static function ($key, $default = false) { return $default; },
        ]);
        $session = $this->buildMockSession();
        $session->fields = $fc;
        $this->setProperty('session', $session);
    }

    public function test_order_summary_escapes_submitted_values(): void
    {
        $fc = $this->buildBoundCollection([
            'order_summary' => '50', 'num_people' => '10', 'student_name' => '71',
            'age_group' => '72', 'age' => '73', 'lesson_group' => '74', 'adult_group_lesson' => '75',
        ]);
        $this->useEscaping($fc);
        $_POST = ['input_10' => '1', 'input_71_3' => '<img src=x onerror=alert(1)>', 'input_71_6' => "O'Neil"];
        foreach ([72, 73, 74, 75] as $id) {
            $_POST["input_$id"] = '<script>alert(1)</script>';
        }
        $summary = (object) ['id' => 50, 'content' => ''];
        $this->invokeMethod('populate_order_summary', [['id' => 1, 'currency' => 'USD', 'fields' => [$summary]]]);

        $this->assertStringContainsString('&lt;img', $summary->content);
        $this->assertStringNotContainsString('<img', $summary->content);
        $this->assertStringNotContainsString('<script', $summary->content);
        $this->assertStringContainsString('<table', $summary->content);
    }

    public function test_confirmation_escapes_entry_values(): void
    {
        $this->useEscaping($this->buildBoundCollection(['last_name' => '3', 'note' => '4']));
        $message = $this->invokeMethod('replace_variables', [
            '<b>{note}</b> {confirmation_number}', [], ['id' => 9, '3' => '<i>Doe', '4' => '<script>x</script>'],
        ]);
        $this->assertSame('<b>&lt;script&gt;x&lt;/script&gt;</b> &lt;i&gt;Doe-9', $message);
    }
}
