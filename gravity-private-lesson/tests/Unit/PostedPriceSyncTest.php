<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\LessonCatalog;
use skibacs\coaching\LessonPricing;
use skibacs\coaching\PricingFormAdapter;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Request-level contract for the administered price that is actually charged.
 *
 * Gravity Forms renders a product field's price into a submitted input and, on
 * every following page, repopulates the field from that submitted value rather
 * than from the current form definition. The registration form's first page is
 * rendered before any lesson is selected, so the price carried forward - and
 * stored with the entry - was the no-selection default rather than the rate the
 * administrator configured for the lesson the visitor chose.
 *
 * These tests post the exact request variables a browser sends, including the
 * stale `input_136_2` price, and assert the administered rate wins.
 */
class PostedPriceSyncTest extends TestCase
{
    private const FORM_ID = 43;

    private const STUDENT_COUNT_FIELD_ID = 89;
    private const LESSON_SELECT_FIELD_ID = 130;

    /**
     * Administered rates, in cents, in the earlier four-key shape.
     * Keeping this fixture legacy is deliberate: it also shows that
     * these charged amounts must not move when the eight-rate code reads an
     * option an administrator has not yet re-saved.
     */
    private const PRICING = [
        'weekday_base_cents' => 12345,
        'weekend_base_cents' => 23456,
        'weekday_addl_cents' => 789,
        'weekend_addl_cents' => 1011,
    ];

    private GravityPrivateLessonRegistration $sut;

    private \ReflectionClass $reflection;

    protected function setUp(): void
    {
        parent::setUp();

        $root = dirname(__DIR__, 2);
        require_once $root . '/include/cls-lesson-pricing.php';
        require_once $root . '/include/cls-pricing-adapter.php';

        Functions\stubs([
            'add_filter' => null,
            'add_action' => null,
            'esc_html' => function ($t) { return $t; },
        ]);
        Functions\when('get_option')->alias(function ($key, $default = null) {
            return $key === LessonPricing::OPTION_KEY ? self::PRICING : $default;
        });

        $this->reflection = new \ReflectionClass(GravityPrivateLessonRegistration::class);
        $this->sut = $this->reflection->newInstanceWithoutConstructor();

        $fields = $this->buildCollection([
            'priv_ski'     => self::LESSON_SELECT_FIELD_ID,
            'num_students' => self::STUDENT_COUNT_FIELD_ID,
        ]);
        $this->setProperty('session', $this->buildMockSession($fields));
        $this->setProperty('config_section', 'private-lesson-registration');
        $this->setProperty('form_id', self::FORM_ID);
        $this->setProperty('config', [
            'max_group_size' => 5,
            'finger_print'   => 'private-lesson-registration',
        ]);

        $this->seedLessonCatalog();
        LessonPricing::reset();

        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = [];
        LessonCatalog::reset();
        LessonPricing::reset();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Contracts
    // ------------------------------------------------------------------

    /**
     * The reported defect: a weekday booking displayed and stored the weekend
     * base rate because the price posted from the first render was reused.
     */
    public function test_a_stale_posted_price_is_replaced_by_the_administered_weekday_rate(): void
    {
        $this->postWeekdaySelection(1);
        $_POST['input_136_2'] = '$234.56';

        $this->applyPricing();

        $this->assertSame('$123.45', $_POST['input_136_2']);
    }

    public function test_a_weekend_booking_keeps_the_weekend_rate(): void
    {
        $this->postSelection('Sat Jan 10, 1:00-3:15 PM', 1);
        $_POST['input_136_2'] = '$123.45';

        $this->applyPricing();

        $this->assertSame('$234.56', $_POST['input_136_2']);
    }

    /**
     * The base rate and the per-additional-person fee must come from the same
     * day type. The defect signature was a weekend base combined with a
     * weekday fee.
     */
    public function test_every_priced_field_is_synchronised_to_one_day_type(): void
    {
        $this->postWeekdaySelection(3);
        $_POST['input_136_2'] = '$234.56';
        $_POST['input_137_2'] = '$234.56';
        $_POST['input_138_2'] = '$10.11';

        $form = $this->applyPricing();

        $this->assertSame('$123.45', $_POST['input_136_2'], 'single-day product');
        $this->assertSame(
            '$234.56',
            $_POST['input_137_2'],
            'The household base maps from the legacy weekend value in both day types.'
        );
        $this->assertSame('$7.89', $_POST['input_138_2'], 'additional-person fee');

        foreach ($form['fields'] as $field) {
            if ((int) $field['id'] === PricingFormAdapter::FIELD_SINGLE_DAY) {
                $this->assertSame($_POST['input_136_2'], $field['basePrice'], 'form and request agree');
            }
        }
    }

    /** Only the priced product inputs may be rewritten. */
    public function test_unrelated_posted_values_are_untouched(): void
    {
        $this->postWeekdaySelection(2);
        $_POST['input_136_2'] = '$234.56';
        $_POST['input_71_3'] = 'Student1';
        $_POST['input_35_2'] = '$999.99';

        $this->applyPricing();

        $this->assertSame('Student1', $_POST['input_71_3']);
        $this->assertSame('$999.99', $_POST['input_35_2'], 'the total field is calculated by Gravity Forms');
    }

    /**
     * A price the browser never submitted must not be invented: Gravity Forms
     * owns which inputs a page posts.
     */
    public function test_a_price_the_request_did_not_carry_is_not_created(): void
    {
        $this->postWeekdaySelection(1);

        $this->applyPricing();

        $this->assertArrayNotHasKey('input_136_2', $_POST);
    }

    /** A render that is not a submission must not touch the request. */
    public function test_a_non_submission_request_is_left_alone(): void
    {
        $this->postWeekdaySelection(1);
        unset($_POST['gform_submit']);
        $_POST['input_136_2'] = '$234.56';

        $this->applyPricing();

        $this->assertSame('$234.56', $_POST['input_136_2']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function applyPricing(): array
    {
        return $this->invokeMethod('apply_pricing', [$this->formArray()]);
    }

    private function postWeekdaySelection(int $students): void
    {
        $this->postSelection('Fri Jan 9, 1:00-3:15 PM', $students);
    }

    private function postSelection(string $label, int $students): void
    {
        $_POST = [
            'gform_submit' => (string) self::FORM_ID,
            'is_submit_' . self::FORM_ID => '1',
            'input_' . self::LESSON_SELECT_FIELD_ID => $label,
            'input_' . self::STUDENT_COUNT_FIELD_ID => (string) $students,
        ];
    }

    private function formArray(): array
    {
        $fields = [];
        foreach ([
            self::LESSON_SELECT_FIELD_ID => 'select',
            self::STUDENT_COUNT_FIELD_ID => 'number',
            PricingFormAdapter::FIELD_SINGLE_DAY => 'product',
            PricingFormAdapter::FIELD_MULTI_DAY => 'product',
            PricingFormAdapter::FIELD_ADDITIONAL => 'product',
            35 => 'total',
        ] as $id => $type) {
            $field = ['id' => $id, 'type' => $type, 'label' => 'Field ' . $id];
            if ($type === 'product') {
                $field['basePrice'] = '$0.00';
                $field['inputType'] = $id === PricingFormAdapter::FIELD_ADDITIONAL ? 'calculation' : 'singleproduct';
            }
            $fields[] = $field;
        }

        return ['id' => self::FORM_ID, 'fields' => $fields];
    }

    /** One weekday and one weekend lesson row, both uncapped. */
    private function seedLessonCatalog(): void
    {
        LessonCatalog::reset();
        $ref = new \ReflectionClass(LessonCatalog::class);
        $instance = $ref->newInstanceWithoutConstructor();

        $lessons = $ref->getProperty('lessons');
        $lessons->setAccessible(true);
        $lessons->setValue($instance, [
            [
                'slug' => 'fri-jan-9-ski', 'select' => 'priv_ski',
                'label' => 'Fri Jan 9, 1:00-3:15 PM', 'sport' => 'ski',
                'duration' => 'single-day', 'time_slot' => 'Friday Evening', 'limit' => 0,
            ],
            [
                'slug' => 'sat-jan-10-ski', 'select' => 'priv_ski',
                'label' => 'Sat Jan 10, 1:00-3:15 PM', 'sport' => 'ski',
                'duration' => 'single-day', 'time_slot' => 'Saturday Afternoon', 'limit' => 0,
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

    private function buildMockSession(FieldMetaCollection $fields)
    {
        $session = \Mockery::mock(new \stdClass());
        $session->shouldReceive('get_indexed_short_name')
            ->andReturnUsing(function (int $index, string $base) {
                return ($index === 1) ? $base : "{$base}_{$index}";
            });
        $session->form_id = self::FORM_ID;
        $session->config = [
            'private-lesson-registration' => [
                'form_id' => self::FORM_ID,
                'finger_print' => 'private-lesson-registration',
                'max_group_size' => 5,
            ],
        ];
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
