<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\lesson\GravityLessonRegistration;
use Mockery;

/**
 * Tests for Lesson #18: validate_lesson_capacity().
 *
 * This private method checks whether the requested lesson quantities exceed
 * the remaining capacity. It uses session->get_inventory_calculator() to
 * retrieve remaining counts and marks product fields invalid when over-capacity.
 */
class LessonCapacityValidationTest extends TestCase
{
    /** @var GravityLessonRegistration */
    private $sut;

    /** @var \ReflectionClass */
    private $reflection;

    /** @var object Mockery mock for session */
    private $session;

    /** @var object Mockery mock for inventory calculator */
    private $calculator;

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

        $this->calculator = Mockery::mock();
        $this->session = Mockery::mock();
        $this->session->fields = new \skibacs\core\FieldMetaCollection([]);
        $this->session->shouldReceive('get_inventory_calculator')
            ->andReturn($this->calculator);

        $this->reflection = new \ReflectionClass(GravityLessonRegistration::class);
        $this->sut = $this->reflection->newInstanceWithoutConstructor();

        $this->setProperty('session', $this->session);
        $this->setProperty('config_section', 'group-lesson-registration');
        $this->setProperty('form_id', 1);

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

    /**
     * Build a product field object.
     */
    private function makeProductField(int $id, string $label): object
    {
        $f = new \stdClass();
        $f->id = $id;
        $f->type = 'product';
        $f->label = $label;
        $f->failed_validation = false;
        $f->validation_message = '';
        return $f;
    }

    /**
     * Build a minimal validation_result array with given fields.
     */
    private function buildValidationResult(array $fields): array
    {
        return [
            'is_valid' => true,
            'form'     => ['id' => 1, 'fields' => $fields],
        ];
    }

    // ------------------------------------------------------------------
    // Tests: validate_lesson_capacity
    // ------------------------------------------------------------------

    /**
     * When requested quantity is within remaining capacity, validation passes.
     */
    public function test_capacity_valid_when_within_limit(): void
    {
        $field = $this->makeProductField(10, 'Adult Group Lesson');

        $_POST['input_10']   = 'Skiing 101|50.00';
        $_POST['input_10.3'] = '2';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'adult - skiing 101' => ['lesson' => 'Skiing 101', 'limit' => 10, 'used' => 5, 'remaining' => 5],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($field->failed_validation);
    }

    /**
     * When requested quantity exceeds remaining capacity, the field is marked invalid.
     */
    public function test_capacity_invalid_when_over_limit(): void
    {
        $field = $this->makeProductField(10, 'Adult Group Lesson');

        $_POST['input_10']   = 'Skiing 101|50.00';
        $_POST['input_10.3'] = '4';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'adult - skiing 101' => ['lesson' => 'Skiing 101', 'limit' => 10, 'used' => 8, 'remaining' => 2],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($field->failed_validation);
        $this->assertStringContainsString('2 spot(s) remaining', $field->validation_message);
        $this->assertStringContainsString('You requested 4', $field->validation_message);
    }

    /**
     * When quantity is not provided in POST, defaults to 1.
     */
    public function test_capacity_defaults_to_quantity_one(): void
    {
        $field = $this->makeProductField(10, 'Youth Group Lesson');

        $_POST['input_10'] = 'Snowboarding|40.00';
        // no input_10.3 → quantity defaults to 1

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'youth - snowboarding' => ['lesson' => 'Snowboarding', 'limit' => 5, 'used' => 4, 'remaining' => 1],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($field->failed_validation);
    }

    /**
     * When quantity defaults to 1 but remaining is 0, validation fails.
     */
    public function test_capacity_fails_with_default_quantity_when_full(): void
    {
        $field = $this->makeProductField(10, 'Youth Group Lesson');

        $_POST['input_10'] = 'Snowboarding|40.00';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'youth - snowboarding' => ['lesson' => 'Snowboarding', 'limit' => 5, 'used' => 5, 'remaining' => 0],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($field->failed_validation);
    }

    /**
     * Multiple product fields for different categories aggregate correctly.
     * Adult and Youth fields with the same lesson name are tracked separately.
     */
    public function test_capacity_tracks_categories_independently(): void
    {
        $adultField = $this->makeProductField(10, 'Adult Group Lesson');
        $youthField = $this->makeProductField(20, 'Youth Group Lesson');

        $_POST['input_10']   = 'Skiing 101|50.00';
        $_POST['input_10.3'] = '3';
        $_POST['input_20']   = 'Skiing 101|30.00';
        $_POST['input_20.3'] = '2';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'adult - skiing 101' => ['lesson' => 'Skiing 101', 'limit' => 10, 'used' => 5, 'remaining' => 5],
                'youth - skiing 101' => ['lesson' => 'Skiing 101', 'limit' => 8,  'used' => 5, 'remaining' => 3],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$adultField, $youthField]),
        ]);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($adultField->failed_validation);
        $this->assertFalse($youthField->failed_validation);
    }

    /**
     * Jetster prefix is correctly applied ('jetsters - ').
     */
    public function test_capacity_applies_jetster_prefix(): void
    {
        $field = $this->makeProductField(10, 'Jetsters Group Lesson');

        $_POST['input_10']   = 'Snow Fun|25.00';
        $_POST['input_10.3'] = '2';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'jetsters - snow fun' => ['lesson' => 'Snow Fun', 'limit' => 6, 'used' => 5, 'remaining' => 1],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertFalse($result['is_valid']);
        $this->assertTrue($field->failed_validation);
        $this->assertStringContainsString('1 spot(s) remaining', $field->validation_message);
    }

    /**
     * Fields with unknown label prefix use empty prefix key.
     */
    public function test_capacity_no_prefix_for_unknown_label(): void
    {
        $field = $this->makeProductField(10, 'Special Lesson');

        $_POST['input_10']   = 'Private Training|100.00';
        $_POST['input_10.3'] = '1';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'private training' => ['lesson' => 'Private Training', 'limit' => 3, 'used' => 2, 'remaining' => 1],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($field->failed_validation);
    }

    /**
     * Non-product fields are skipped entirely.
     */
    public function test_capacity_skips_non_product_fields(): void
    {
        $textField = new \stdClass();
        $textField->id = 5;
        $textField->type = 'text';
        $textField->label = 'Name';
        $textField->failed_validation = false;
        $textField->validation_message = '';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$textField]),
        ]);

        $this->assertTrue($result['is_valid']);
    }

    /**
     * When a lesson key has no matching entry in remaining capacity,
     * validation passes (unknown lesson is not rejected).
     */
    public function test_capacity_passes_for_unknown_lesson_key(): void
    {
        $field = $this->makeProductField(10, 'Adult Group Lesson');

        $_POST['input_10']   = 'Mystery Lesson|50.00';
        $_POST['input_10.3'] = '5';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'adult - skiing 101' => ['lesson' => 'Skiing 101', 'limit' => 10, 'used' => 0, 'remaining' => 10],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($field->failed_validation);
    }

    /**
     * Exact capacity usage (remaining == requested) passes.
     */
    public function test_capacity_passes_at_exact_limit(): void
    {
        $field = $this->makeProductField(10, 'Adult Group Lesson');

        $_POST['input_10']   = 'Skiing 101|50.00';
        $_POST['input_10.3'] = '3';

        $this->calculator->shouldReceive('calculate_remaining_capacity')
            ->once()
            ->andReturn([
                'adult - skiing 101' => ['lesson' => 'Skiing 101', 'limit' => 10, 'used' => 7, 'remaining' => 3],
            ]);

        $result = $this->invokeMethod('validate_lesson_capacity', [
            $this->buildValidationResult([$field]),
        ]);

        $this->assertTrue($result['is_valid']);
        $this->assertFalse($field->failed_validation);
    }
}
