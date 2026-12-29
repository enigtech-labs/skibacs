<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\LessonPricing;
use skibacs\coaching\LessonCatalog;
use skibacs\coaching\LessonInventoryCalculator;
use skibacs\coaching\PricingFormAdapter;
use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Household and private lesson pricing with eight administered rates,
 * including options saved with the earlier four rates.
 *
 * Unit tests only: WordPress options and seed I/O are substituted.
 * Gravity Forms itself does not run here.
 */
class HouseholdPricingTest extends TestCase
{
    /** Eight distinct administered rates, so no cell can pass for another. */
    private const CENTS = [
        'private_weekday_base_cents'   => 10111,
        'private_weekend_base_cents'   => 20222,
        'private_weekday_addl_cents'   => 333,
        'private_weekend_addl_cents'   => 444,
        'household_weekday_base_cents' => 30555,
        'household_weekend_base_cents' => 40666,
        'household_weekday_addl_cents' => 777,
        'household_weekend_addl_cents' => 888,
    ];

    /** The same eight rates as posted decimals, in the order of the pricing form. */
    private const DECIMALS = [
        'private_weekday_base'   => '101.11',
        'private_weekend_base'   => '202.22',
        'private_weekday_addl'   => '3.33',
        'private_weekend_addl'   => '4.44',
        'household_weekday_base' => '305.55',
        'household_weekend_base' => '406.66',
        'household_weekday_addl' => '7.77',
        'household_weekend_addl' => '8.88',
    ];

    /** An older option: the four legacy keys only. */
    private const LEGACY_CENTS = [
        'weekday_base_cents' => 12345,
        'weekend_base_cents' => 23456,
        'weekday_addl_cents' => 789,
        'weekend_addl_cents' => 1234,
    ];

    /** Short name => Gravity Forms field id, as the live form is wired. */
    private const FIELD_MAP = [
        'priv_ski' => 130, 'priv_sb' => 131, 'multi_ski' => 132, 'multi_sb' => 133,
        'num_students' => 89, 'single_day_product' => 136,
        'three_day_product' => 137, 'addl_student_product' => 138,
    ];

    private $stored;
    private $writes = [];
    private $savedPost;

    /** Controlled catalog rows; null uses the default four-row fixture. */
    private $catalogRows = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedPost = $_POST;
        $_POST = [];
        $this->stored = self::CENTS;
        $this->writes = [];
        Functions\when('get_option')->alias(function ($key, $default = false) {
            if ($key === 'pl_lesson_pricing') {
                return $this->stored;
            }
            if ($key === 'pl_lesson_catalog') {
                return $this->catalog();
            }
            return $default;
        });
        Functions\when('update_option')->alias(function ($key, $value, $autoload = null) {
            $this->writes[] = [$key, $value, $autoload];
            if ($key === 'pl_lesson_pricing') {
                $this->stored = $value;
            }
            return true;
        });
        $this->catalogRows = null;
        LessonCatalog::reset();
        if (class_exists(LessonPricing::class, false)) {
            LessonPricing::reset();
        }
    }

    protected function tearDown(): void
    {
        $_POST = $this->savedPost;
        LessonCatalog::reset();
        if (class_exists(LessonPricing::class, false)) {
            LessonPricing::reset();
        }
        parent::tearDown();
    }

    private function pricing(): LessonPricing
    {
        $path = dirname(__DIR__, 2) . '/include/cls-lesson-pricing.php';
        $this->assertFileExists($path, 'The LessonPricing implementation file is missing.');
        require_once $path;
        return LessonPricing::get_instance();
    }

    private function loadAdapter(): void
    {
        $this->pricing();
        $path = dirname(__DIR__, 2) . '/include/cls-pricing-adapter.php';
        $this->assertFileExists($path, 'The PricingFormAdapter implementation file is missing.');
        require_once $path;
    }

    private function seed(?array $pricing): void
    {
        // Shadow only the pricing component's unqualified file calls. No
        // product file, deployment seed or global filesystem is modified.
        Functions\when('skibacs\\coaching\\is_readable')->alias(
            function ($path) use ($pricing) {
                return basename($path) === 'lesson-pricing.json'
                    ? $pricing !== null : \is_readable($path);
            }
        );
        Functions\when('skibacs\\coaching\\file_get_contents')->alias(
            function ($path) use ($pricing) {
                return basename($path) === 'lesson-pricing.json'
                    ? json_encode(['pricing' => $pricing]) : \file_get_contents($path);
            }
        );
    }

    public function test_save_zero_trimmed_decimals_and_reload_as_integer_cents(): void
    {
        $pricing = $this->pricing();
        $decimals = self::DECIMALS;
        $decimals['private_weekday_base'] = ' 101.11 ';
        $decimals['household_weekday_addl'] = '0.00';
        $decimals['private_weekday_addl'] = '0.01';
        $pricing->save($decimals);

        $expected = self::CENTS;
        $expected['household_weekday_addl_cents'] = 0;
        $expected['private_weekday_addl_cents'] = 1;

        $this->assertSame([['pl_lesson_pricing', $expected, false]], $this->writes);
        LessonPricing::reset();
        $this->assertSame($expected, LessonPricing::get_instance()->all());
        $this->assertSame(
            ['base' => 40666, 'fee' => 888, 'additional' => 1776, 'total' => 42442],
            LessonPricing::get_instance()->price_cents('household', 'weekend', 3)
        );
    }

    public function invalidSaves(): array
    {
        $out = [];
        foreach (array_keys(self::DECIMALS) as $key) {
            foreach (['missing' => null, 'text' => 'invalid', 'negative' => '-0.01'] as $kind => $value) {
                $out[$key . '-' . $kind] = [$key, $value];
            }
        }
        return $out;
    }

    /** @dataProvider invalidSaves */
    public function test_invalid_member_rejects_entire_save(string $key, ?string $bad): void
    {
        $pricing = $this->pricing();
        $values = self::DECIMALS;
        if ($bad === null) {
            unset($values[$key]);
        } else {
            $values[$key] = $bad;
        }
        $caught = null;
        try {
            $pricing->save($values);
        } catch (\Exception $e) {
            $caught = $e;
        }
        $this->assertInstanceOf(\Exception::class, $caught);
        $this->assertNotSame('', $caught->getMessage());
        $this->assertSame([], $this->writes, 'One invalid member must not partially save the other seven.');
        $this->assertSame(self::CENTS, $this->stored);
        $this->assertSame(self::CENTS, $pricing->all());
    }

    public function test_decimal_boundary_round_trips_without_float_totals(): void
    {
        $pricing = $this->pricing();
        foreach (['0.00' => 0, '0.01' => 1, '0.29' => 29, '12.34' => 1234] as $decimal => $cents) {
            $this->assertSame($cents, $pricing->to_cents($decimal));
            $this->assertSame($decimal, $pricing->to_decimal($cents));
        }
    }

    public function test_stored_then_nonzero_seed_then_zero_is_per_member_and_read_only(): void
    {
        // No legacy key is present, so an invalid stored member falls straight
        // through to the seed and then to zero.
        $this->stored = [
            'private_weekday_base_cents'   => 101,
            'private_weekend_base_cents'   => -1,
            'private_weekday_addl_cents'   => 'bad',
            'household_weekend_base_cents' => 202,
        ];
        $this->seed([
            'private_weekend_base'   => '22.22',
            'private_weekday_addl'   => 'invalid',
            'private_weekend_addl'   => '0.33',
            'household_weekday_base' => '44.44',
            'household_weekday_addl' => '0.55',
        ]);
        $this->assertSame([
            'private_weekday_base_cents'   => 101,
            'private_weekend_base_cents'   => 2222,
            'private_weekday_addl_cents'   => 0,
            'private_weekend_addl_cents'   => 33,
            'household_weekday_base_cents' => 4444,
            'household_weekend_base_cents' => 202,
            'household_weekday_addl_cents' => 55,
            'household_weekend_addl_cents' => 0,
        ], $this->pricing()->all());
        $this->assertSame([], $this->writes, 'Never persist a booking-time normalization repair.');
    }

    public function absentOrMalformedOptions(): array
    {
        return ['absent' => [null], 'scalar' => ['broken'], 'partial' => [[]]];
    }

    /** @dataProvider absentOrMalformedOptions */
    public function test_absent_or_malformed_option_uses_seed_without_booking_write($stored): void
    {
        $this->stored = $stored;
        $seed = [];
        $expected = [];
        $n = 1;
        foreach (LessonPricing::MEMBERS as $decimal => $cents) {
            $seed[$decimal] = number_format($n / 100, 2, '.', '');
            $expected[$cents] = $n;
            $n++;
        }
        $this->seed($seed);
        $this->assertSame($expected, $this->pricing()->all());
        $this->assertSame([], $this->writes);
    }

    public function test_missing_seed_and_invalid_members_terminate_at_zero(): void
    {
        $this->stored = ['private_weekday_base_cents' => -1, 'household_weekend_base_cents' => 'bad'];
        $this->seed(null);
        $this->assertSame(array_fill_keys(array_keys(self::CENTS), 0), $this->pricing()->all());
        $this->assertSame([], $this->writes);
    }

    public function test_day_type_matrix_and_every_seeded_row(): void
    {
        $this->pricing();
        $cases = [
            ['Monday Morning', 'weekday'], ['Tuesday', 'weekday'], ['Wednesday', 'weekday'],
            ['Thursday', 'weekday'], ['Friday Evening', 'weekday'], ['Saturday Afternoon', 'weekend'],
            ['Sunday Afternoon', 'weekend'], ['  fRiDaY Evening', 'weekday'],
            ['  sUnDaY Afternoon', 'weekend'], ['', 'weekend'], ['   ', 'weekend'],
            ['Unknown slot', 'weekend'],
        ];
        foreach ($cases as [$slot, $expected]) {
            // Duration does not influence the day type.
            foreach (['single-day', 'multi-day', '', 'nonsense'] as $duration) {
                $this->assertSame(
                    $expected,
                    LessonPricing::resolve_day_type(['duration' => $duration, 'time_slot' => $slot]),
                    $duration . '/' . $slot
                );
            }
        }
        $expectedSlots = ['Saturday Afternoon' => 'weekend', 'Sunday Afternoon' => 'weekend', 'Friday Evening' => 'weekday', '' => 'weekend'];
        foreach (['sample'] as $env) {
            $seed = json_decode(file_get_contents(dirname(__DIR__, 2) . '/sample/env/lesson-catalog.json'), true);
            $this->assertCount(44, $seed['lessons'], $env);
            foreach ($seed['lessons'] as $row) {
                $this->assertArrayHasKey($row['time_slot'], $expectedSlots, 'Review new seed slots explicitly.');
                $this->assertSame($expectedSlots[$row['time_slot']], LessonPricing::resolve_day_type($row), $env . ':' . $row['slug']);
            }
        }
    }

    public function test_single_php_quote_matrix_in_integer_cents(): void
    {
        $pricing = $this->pricing();
        $additionalCounts = [-1 => 0, 0 => 0, 1 => 0, 2 => 1, 3 => 2, 5 => 4];
        $cells = [
            'private:weekday'   => [10111, 333],
            'private:weekend'   => [20222, 444],
            'household:weekday' => [30555, 777],
            'household:weekend' => [40666, 888],
        ];
        foreach ($cells as $cell => [$base, $fee]) {
            [$kind, $day] = explode(':', $cell);
            foreach ($additionalCounts as $students => $additionalCount) {
                $additional = $additionalCount * $fee;
                $this->assertSame(
                    ['base' => $base, 'fee' => $fee, 'additional' => $additional, 'total' => $base + $additional],
                    $pricing->price_cents($kind, $day, $students),
                    $cell . ':' . $students
                );
            }
        }
        $this->stored = array_fill_keys(array_keys(self::CENTS), 0);
        LessonPricing::reset();
        $this->assertSame(
            ['base' => 0, 'fee' => 0, 'additional' => 0, 'total' => 0],
            LessonPricing::get_instance()->price_cents('private', 'weekend', 5)
        );
        $this->assertSame([], $this->writes);
    }

    private function form(): array
    {
        $export = json_decode(file_get_contents(dirname(__DIR__, 2) . '/build/form/private-lesson-autogen.json'), true);
        $form = $export[0];
        $form['fields'] = array_map(function ($field) { return (object) $field; }, $form['fields']);
        return $form;
    }

    private function fields(array $form): array
    {
        $out = [];
        foreach ($form['fields'] as $field) {
            $field = (array) $field;
            $out[(int) $field['id']] = $field;
        }
        return $out;
    }

    private function nonPriceFootprint(array $form): array
    {
        $form['fields'] = $this->fields($form);
        foreach ([136, 137] as $id) {
            unset($form['fields'][$id]['label'], $form['fields'][$id]['basePrice']);
        }
        unset($form['fields'][138]['basePrice'], $form['fields'][138]['calculationFormula']);
        return $form;
    }

    private function catalog(): array
    {
        if ($this->catalogRows !== null) {
            return $this->catalogRows;
        }
        $out = [];
        foreach (['priv_ski', 'priv_sb', 'multi_ski', 'multi_sb'] as $select) {
            $out[] = [
                'slug' => $select . '_controlled', 'select' => $select,
                'label' => $select . ' controlled lesson',
                'sport' => strpos($select, 'ski') !== false ? 'ski' : 'snowboard',
                'duration' => strpos($select, 'multi_') === 0 ? 'multi-day' : 'single-day',
                'time_slot' => 'Friday Evening', 'limit' => 5,
            ];
        }
        return $out;
    }

    /** The registration hook object, wired to the controlled field map. */
    private function registration(bool $withInventory = false): GravityPrivateLessonRegistration
    {
        $metadata = [];
        foreach (self::FIELD_MAP as $name => $id) {
            $metadata[$name] = ['field_id' => $id];
        }
        $session = (object) ['fields' => new FieldMetaCollection($metadata), 'form_id' => 33];
        if ($withInventory) {
            // Existing Mockery seam, real calculator, existing GFAPI controls.
            $calculator = new LessonInventoryCalculator($session);
            $session = \Mockery::mock($session);
            $session->fields = new FieldMetaCollection($metadata);
            $session->form_id = 33;
            $session->shouldReceive('get_inventory_calculator')->andReturn($calculator);
        }
        $ref = new \ReflectionClass(GravityPrivateLessonRegistration::class);
        $sut = $ref->newInstanceWithoutConstructor();
        foreach ([
            'session' => $session,
            'form_id' => 33,
            'config_section' => 'private-lesson-registration',
            'config' => ['max_group_size' => 5],
        ] as $name => $value) {
            $property = $name === 'config'
                ? $ref->getParentClass()->getProperty($name)
                : $ref->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($sut, $value);
        }
        return $sut;
    }

    /**
     * Choices show the current availability of every lesson.
     * @dataProvider availabilityProvider
     */
    public function test_availability_values_and_metadata(
        int $limit,
        int $used,
        bool $waitlist,
        string $suffix
    ): void {
        \GFAPI::reset();
        try {
            $rows = $this->catalog();
            $this->catalogRows = [];
            $entry = ['89' => '3']; // Three students still consume one registration.
            $expected = [];
            foreach ($rows as $row) {
                $row['limit'] = $limit;
                if ($waitlist) {
                    $row['label'] .= ' WaItLiSt';
                }
                $this->catalogRows[] = $row;
                $second = $row;
                $second['slug'] .= '_second';
                $second['label'] .= ' second';
                $second['limit'] = 0;
                $this->catalogRows[] = $second;
                $fid = self::FIELD_MAP[$row['select']];
                $entry[(string) $fid] = $row['label'];
                $expected[$fid] = [
                    ['text' => $row['label'] . $suffix, 'value' => $row['label'], 'isSelected' => false],
                    ['text' => $second['label'], 'value' => $second['label'], 'isSelected' => false],
                ];
            }
            \GFAPI::$next_entries = array_fill(0, $used, $entry);
            $catalogBefore = $this->catalogRows;
            $form = $this->form();
            $before = $this->fields($form);
            $actual = $this->fields($this->registration(true)->handle_admin_pre_rendering($form));
            $observed = [];
            foreach ($expected as $fid => $choices) {
                $observed[$fid] = $actual[$fid]['choices'];
                unset($before[$fid]['choices'], $actual[$fid]['choices']);
            }
            $this->assertSame($before, $actual, 'Field order, ids, inputs, conditional logic and other metadata');
            $this->assertSame($catalogBefore, $this->catalogRows);
            $this->assertSame([], $this->writes);
            $this->assertSame([], \GFAPI::$write_calls);
            $this->assertSame($expected, $observed, 'Exact text, raw values, choice order and selection flags');
            // Fewer than 200 entries: one real calculator snapshot is one GFAPI page.
            $this->assertCount(1, \GFAPI::$get_entries_calls, 'One snapshot, not one per select/choice');
            $this->assertSame(33, \GFAPI::$get_entries_calls[0]['form_id']);
            $this->assertSame(['status' => 'active'], \GFAPI::$get_entries_calls[0]['criteria']);
        } finally {
            \GFAPI::reset();
        }
    }

    public static function availabilityProvider(): array
    {
        return [
            'no entries means full capacity' => [5, 0, false, ' (5 left)'],
            'last registration slot' => [5, 4, false, ' (1 left)'],
            'exactly full remains present' => [5, 5, false, ' (Sold Out)'],
            'overfull clamps to sold out' => [5, 6, false, ' (Sold Out)'],
            'mixed case waitlist exempt' => [5, 6, true, ''],
            'zero limit uncapped' => [0, 6, false, ''],
        ];
    }

    /**
     * Every public caller, including pre-validation, shows current values.
     * @dataProvider availabilityPopulationHandlers
     */
    public function test_population_is_current_and_self_healing(string $handler): void
    {
        \GFAPI::reset();
        try {
            $this->loadAdapter();
            $sut = $this->registration(true);
            $rows = $this->catalog();
            $_POST = ['input_130' => $rows[0]['label'], 'input_89' => '1'];
            $posted = $_POST;
            $form = $this->form();
            $first = $sut->{$handler}($form);
            $firstBytes = serialize($first);
            $firstFields = $this->fields($first);
            $twice = $sut->{$handler}($first);
            $this->assertSame($firstBytes, serialize($twice), 'Repeated population does not accumulate suffixes');
            // Reuse the decorated form as an editor-saved definition on the next call.
            \GFAPI::$next_entries = [['130' => $rows[0]['label'], '89' => '3']];
            $current = $this->fields($sut->{$handler}($twice));
            $expectedFirst = [];
            $expectedCurrent = [];
            $observedFirst = [];
            $observedCurrent = [];
            foreach ($rows as $index => $row) {
                $fid = self::FIELD_MAP[$row['select']];
                $expectedFirst[$fid] = [
                    ['text' => $row['label'] . ' (5 left)', 'value' => $row['label'], 'isSelected' => false],
                ];
                $expectedCurrent[$fid] = [
                    ['text' => $row['label'] . ($index === 0 ? ' (4 left)' : ' (5 left)'),
                     'value' => $row['label'], 'isSelected' => false],
                ];
                $observedFirst[$fid] = $firstFields[$fid]['choices'];
                $observedCurrent[$fid] = $current[$fid]['choices'];
                unset($firstFields[$fid]['choices'], $current[$fid]['choices']);
            }
            $this->assertSame($firstFields, $current, 'Inventory changes do not alter pricing or field metadata');
            $this->assertSame($posted, $_POST, 'Submitted selection is untouched');
            $this->assertSame($rows, $this->catalog());
            $this->assertSame([], $this->writes);
            $this->assertSame([], \GFAPI::$write_calls);
            $this->assertSame($expectedFirst, $observedFirst, 'Initial full-capacity text and raw value');
            $this->assertSame($expectedCurrent, $observedCurrent, 'Exactly one current suffix, raw value, correct select');
            $this->assertCount(3, \GFAPI::$get_entries_calls, 'One fresh snapshot on each of three populations');
        } finally {
            \GFAPI::reset();
        }
    }

    public static function availabilityPopulationHandlers(): array
    {
        return [
            'front end' => ['handle_pre_rendering'],
            'submission' => ['handle_pre_submission_filter'],
            'validation' => ['handle_pre_validation'],
            'admin self healing' => ['handle_admin_pre_rendering'],
        ];
    }

    /** Without inventory data the visitor sees the choices without numbers. */
    public function test_failed_snapshot_degrades_to_raw_catalog_choices(): void
    {
        \GFAPI::reset();
        try {
            \GFAPI::$entries_callback = static function () {
                throw new \RuntimeException('Controlled inventory read failure');
            };
            $form = $this->form();
            $before = $this->fields($form);
            // A previously decorated form must not advertise stale finite capacity.
            foreach ($form['fields'] as $field) {
                if (in_array((int) $field->id, [130, 131, 132, 133], true)) {
                    $field->choices = [['text' => 'stale (99 left)', 'value' => 'stale', 'isSelected' => false]];
                }
            }
            $actual = $this->fields($this->registration(true)->handle_admin_pre_rendering($form));
            foreach ($this->catalog() as $row) {
                $fid = self::FIELD_MAP[$row['select']];
                $this->assertSame(
                    [['text' => $row['label'], 'value' => $row['label'], 'isSelected' => false]],
                    $actual[$fid]['choices'],
                    'Failed snapshot is unknown availability, not zero usage'
                );
                unset($before[$fid]['choices'], $actual[$fid]['choices']);
            }
            $this->assertSame($before, $actual);
            $this->assertSame([], $this->writes);
            $this->assertSame([], \GFAPI::$write_calls);
            $this->assertCount(1, \GFAPI::$get_entries_calls, 'Failure path must actually reach the inventory read');
        } finally {
            \GFAPI::reset();
        }
    }

    public function test_plugin_header_has_the_expected_version(): void
    {
        $header = file_get_contents(dirname(__DIR__, 2) . '/private-lesson-registration.php');
        $this->assertSame(1, preg_match_all('/^\s*(?:\*\s*)?Version:\s*(\S+)\s*$/m', $header, $matches));
        $this->assertSame(['1.11.1'], $matches[1], 'Update this together with the plugin version.');
    }

    public function test_explicit_adapter_prices_labels_preservation_and_idempotence(): void
    {
        $this->loadAdapter();
        $signature = new \ReflectionMethod(PricingFormAdapter::class, 'apply');
        $this->assertTrue($signature->isStatic());
        $this->assertSame(
            5,
            $signature->getNumberOfRequiredParameters(),
            'Form plus the private base, household base, fee and party size the caller already resolved.'
        );
        // Deliberately conflict with the explicit inputs.
        $_POST = ['input_130' => 'not the input lesson|9999', 'input_89' => '99'];
        $form = $this->form();
        $before = $this->nonPriceFootprint($form);
        $once = PricingFormAdapter::apply($form, 10111, 30555, 333, 3);
        $fields = $this->fields($once);
        $this->assertSame('Private Lesson', $fields[136]['label']);
        $this->assertSame('Household Group Lesson', $fields[137]['label']);
        $this->assertSame('$101.11', $fields[136]['basePrice']);
        $this->assertSame('$305.55', $fields[137]['basePrice']);
        $this->assertSame('$3.33', $fields[138]['basePrice']);
        $this->assertStringContainsString(':89}', $fields[138]['calculationFormula']);
        $this->assertMatchesRegularExpression('/(?<![0-9.])3\.33(?![0-9.])/', $fields[138]['calculationFormula']);
        $this->assertSame($before, $this->nonPriceFootprint($once));
        $serialized = serialize($once);
        $this->assertSame($serialized, serialize(PricingFormAdapter::apply($once, 10111, 30555, 333, 3)));
        $this->assertSame([], $this->writes);
    }

    public function test_request_extraction_and_three_handlers_share_explicit_application(): void
    {
        $this->loadAdapter();
        $sut = $this->registration();
        $map = self::FIELD_MAP;
        $calls = [];
        // Observe arguments while retaining the actual implementation. Patchwork
        // is already the interception dependency of the existing Brain Monkey runner.
        $handle = \Patchwork\redefine(PricingFormAdapter::class . '::apply', function ($form, $private, $household, $fee, $students) use (&$calls) {
            $calls[] = [$private, $household, $fee, $students];
            return \Patchwork\relay();
        });
        try {
            foreach ($this->catalog() as $row) {
                $kind = strpos($row['select'], 'multi_') === 0 ? 'household' : 'private';
                $day = 'weekday'; // every controlled row is Friday Evening
                $expectedCall = [
                    self::CENTS['private_' . $day . '_base_cents'],
                    self::CENTS['household_' . $day . '_base_cents'],
                    self::CENTS[$kind . '_' . $day . '_addl_cents'],
                ];
                foreach (['3' => 3, '' => 1, 'invalid' => 1] as $rawCount => $expectedCount) {
                    $_POST = ['input_' . $map[$row['select']] => $row['label'] . '|9999', 'input_89' => (string) $rawCount];
                    $expected = PricingFormAdapter::apply(
                        $this->form(),
                        $expectedCall[0],
                        $expectedCall[1],
                        $expectedCall[2],
                        $expectedCount
                    );
                    $expectedFields = $this->fields($expected);
                    $calls = [];
                    foreach (['handle_pre_rendering', 'handle_pre_validation', 'handle_pre_submission_filter'] as $handler) {
                        $actualFields = $this->fields($sut->{$handler}($this->form()));
                        foreach ([136, 137, 138] as $id) {
                            $this->assertSame($expectedFields[$id], $actualFields[$id], $handler . ':' . $id);
                        }
                    }
                    $this->assertSame(array_fill(0, 3, array_merge($expectedCall, [$expectedCount])), $calls);
                    $form = $sut->handle_pre_rendering($this->form());
                    $first = serialize($form);
                    $form = $sut->handle_pre_validation($form);
                    $this->assertSame($first, serialize($form));
                    $form = $sut->handle_pre_submission_filter($form);
                    $this->assertSame($first, serialize($form));
                }
            }
        } finally {
            \Patchwork\restore($handle);
        }
        $this->assertSame([], $this->writes);
    }

    // ------------------------------------------------------------------
    // Eight rates
    // ------------------------------------------------------------------

    /**
     * Eight distinct rates, four cells, independently configurable.
     * Expectations are enumerated here rather than derived from the selector.
     */
    public function test_eight_cells_quote_independently_without_mixing(): void
    {
        $pricing = $this->pricing();

        $this->assertSame(array_keys(self::DECIMALS), array_keys(LessonPricing::MEMBERS), 'Order of the pricing form.');
        $this->assertSame(array_keys(self::CENTS), array_values(LessonPricing::MEMBERS));

        $cells = [
            ['private', 'weekday', 10111, 333],
            ['private', 'weekend', 20222, 444],
            ['household', 'weekday', 30555, 777],
            ['household', 'weekend', 40666, 888],
        ];
        foreach ($cells as [$kind, $day, $base, $fee]) {
            $this->assertSame($base, $pricing->base_cents($kind, $day), "$kind/$day base");
            $this->assertSame($fee, $pricing->additional_cents($kind, $day), "$kind/$day fee");
            foreach ([-1 => 0, 0 => 0, 1 => 0, 2 => 1, 3 => 2, 5 => 4] as $students => $extra) {
                $this->assertSame(
                    ['base' => $base, 'fee' => $fee, 'additional' => $extra * $fee, 'total' => $base + $extra * $fee],
                    $pricing->price_cents($kind, $day, $students),
                    "$kind/$day/$students"
                );
            }
        }

        // Change one member at a time; the other seven and every other cell hold.
        foreach (self::DECIMALS as $member => $_) {
            $this->stored = self::CENTS;
            LessonPricing::reset();
            $values = self::DECIMALS;
            $values[$member] = '99.99';
            LessonPricing::get_instance()->save($values);
            $expected = self::CENTS;
            $expected[LessonPricing::MEMBERS[$member]] = 9999;
            LessonPricing::reset();
            $this->assertSame($expected, LessonPricing::get_instance()->all(), $member);
        }

        $this->stored = array_fill_keys(array_keys(self::CENTS), 0);
        LessonPricing::reset();
        foreach ($cells as [$kind, $day]) {
            $this->assertSame(
                ['base' => 0, 'fee' => 0, 'additional' => 0, 'total' => 0],
                LessonPricing::get_instance()->price_cents($kind, $day, 5)
            );
        }
    }

    /** Lesson kind and day type resolve independently and totally. */
    public function test_lesson_kind_and_day_type_resolve_independently(): void
    {
        $this->pricing();

        $this->assertSame('private', LessonPricing::PRIVATE_KIND);
        $this->assertSame('household', LessonPricing::HOUSEHOLD_KIND);

        $kinds = [
            'single-day' => 'private',
            ' SINGLE-DAY ' => 'private',
            'multi-day' => 'household',
            'MULTI-DAY' => 'household',
            '' => 'household',
            '   ' => 'household',
            'three-day' => 'household',
            'nonsense' => 'household',
        ];
        $days = [
            'Monday Morning' => 'weekday', 'Tuesday' => 'weekday', 'Wednesday' => 'weekday',
            'Thursday' => 'weekday', 'Friday Evening' => 'weekday', '  fRiDaY Evening' => 'weekday',
            'Saturday Afternoon' => 'weekend', 'Sunday Afternoon' => 'weekend',
            '  sUnDaY Afternoon' => 'weekend', '' => 'weekend', '   ' => 'weekend',
            'Unknown slot' => 'weekend',
        ];
        foreach ($kinds as $duration => $expectedKind) {
            foreach ($days as $slot => $expectedDay) {
                $row = ['duration' => $duration, 'time_slot' => $slot, 'sport' => 'ski', 'limit' => 5];
                $before = $row;
                $this->assertSame($expectedKind, LessonPricing::resolve_lesson_kind($row), "$duration/$slot kind");
                $this->assertSame($expectedDay, LessonPricing::resolve_day_type($row), "$duration/$slot day");
                $this->assertSame($before, $row, 'Resolvers must not mutate the row.');
            }
        }

        // A household lesson on Friday is a weekday lesson.
        $this->assertSame('household', LessonPricing::resolve_lesson_kind(['duration' => 'multi-day']));
        $this->assertSame('weekday', LessonPricing::resolve_day_type(['duration' => 'multi-day', 'time_slot' => 'Friday Evening']));

        // Each resolver reads only its own field.
        $this->assertSame('weekend', LessonPricing::resolve_day_type(['duration' => 'single-day']));
        $this->assertSame('private', LessonPricing::resolve_lesson_kind(['duration' => 'single-day', 'time_slot' => 'Saturday Afternoon']));

        // Every seeded row, enumerated independently. The seeds contain no
        // private weekday row; controlled rows above prove that cell.
        $counts = [];
        foreach (['sample'] as $env) {
            $seed = json_decode(file_get_contents(dirname(__DIR__, 2) . '/sample/env/lesson-catalog.json'), true);
            $this->assertCount(44, $seed['lessons'], $env);
            $counts[$env] = [];
            foreach ($seed['lessons'] as $row) {
                $key = LessonPricing::resolve_lesson_kind($row) . ':' . LessonPricing::resolve_day_type($row);
                $counts[$env][$key] = ($counts[$env][$key] ?? 0) + 1;
            }
            ksort($counts[$env]);
        }
        foreach ($counts as $env => $observed) {
            $this->assertSame(
                ['household:weekday' => 4, 'household:weekend' => 10, 'private:weekend' => 30],
                $observed,
                $env . ' seeded kind/day distribution'
            );
        }
    }

    /**
     * An option with the earlier four rates keeps charging what it charged, with no
     * migration and no write.
     */
    public function test_legacy_four_key_option_maps_per_member_without_writing(): void
    {
        $this->stored = self::LEGACY_CENTS;
        $this->seed(['private_weekday_base' => '99.99', 'household_weekend_addl' => '88.88']);
        $pricing = $this->pricing();

        $this->assertSame([
            'private_weekday_base_cents'   => 12345,
            'private_weekend_base_cents'   => 23456,
            'private_weekday_addl_cents'   => 789,
            'private_weekend_addl_cents'   => 1234,
            'household_weekday_base_cents' => 23456,
            'household_weekend_base_cents' => 23456,
            'household_weekday_addl_cents' => 1234,
            'household_weekend_addl_cents' => 1234,
        ], $pricing->all(), 'Household maps from the legacy weekend pair in both day types.');

        // Frozen v1.0 amounts: every multi-day lesson was weekend-priced, so no
        // charged total moves - including a Friday household lesson.
        $frozen = [
            'private:weekday' => [12345, 789],
            'private:weekend' => [23456, 1234],
            'household:weekday' => [23456, 1234],
            'household:weekend' => [23456, 1234],
        ];
        foreach ($frozen as $cell => [$base, $fee]) {
            [$kind, $day] = explode(':', $cell);
            foreach ([1, 2, 3, 5] as $students) {
                $additional = ($students - 1) * $fee;
                $this->assertSame(
                    ['base' => $base, 'fee' => $fee, 'additional' => $additional, 'total' => $base + $additional],
                    $pricing->price_cents($kind, $day, $students),
                    $cell . ':' . $students
                );
            }
        }

        // Reads never write, and the stored value stays byte-identical.
        $snapshot = serialize($this->stored);
        for ($i = 0; $i < 3; $i++) {
            LessonPricing::reset();
            LessonPricing::get_instance()->all();
        }
        $this->assertSame([], $this->writes);
        $this->assertSame($snapshot, serialize($this->stored));

        // Precedence: valid new cents (including zero) beat a valid mapped
        // legacy value, which beats a distinct nonzero seed, which beats zero.
        $this->stored = self::LEGACY_CENTS + [
            'private_weekday_base_cents' => 0,
            'private_weekend_base_cents' => 'bad',
            'household_weekday_addl_cents' => 5555,
        ];
        unset($this->stored['weekend_addl_cents']);
        $this->seed(['private_weekend_addl' => '6.66', 'household_weekend_addl' => '7.77']);
        LessonPricing::reset();
        $this->assertSame([
            'private_weekday_base_cents'   => 0,
            'private_weekend_base_cents'   => 23456,
            'private_weekday_addl_cents'   => 789,
            'private_weekend_addl_cents'   => 666,
            'household_weekday_base_cents' => 23456,
            'household_weekend_base_cents' => 23456,
            'household_weekday_addl_cents' => 5555,
            'household_weekend_addl_cents' => 777,
        ], LessonPricing::get_instance()->all());
        $this->assertSame([], $this->writes);

        // The first complete authorized save replaces the shape with exactly
        // the eight canonical keys; leftover legacy keys become inert.
        $this->stored = self::LEGACY_CENTS;
        LessonPricing::reset();
        $this->writes = [];
        LessonPricing::get_instance()->save(self::DECIMALS);
        $this->assertSame([['pl_lesson_pricing', self::CENTS, false]], $this->writes);
        $this->stored = array_merge($this->stored, self::LEGACY_CENTS);
        LessonPricing::reset();
        $this->assertSame(self::CENTS, LessonPricing::get_instance()->all(), 'A re-added legacy key cannot override a valid new member.');
    }

    /** Validate all eight, then write once, or write nothing. */
    public function test_atomic_eight_member_save_through_the_card_action(): void
    {
        $this->pricing();
        $path = dirname(__DIR__, 2) . '/include/card-setting/setting-lesson-pricing.php';
        $this->assertFileExists($path, 'The card implementation file is missing.');
        require_once $path;
        Functions\when('current_user_can')->justReturn(true);

        $card = new \skibacs\coaching\LessonPricingSetting((object) [], 'pl-lesson-admin', [
            'id' => 'lesson-pricing', 'action' => ['save_lesson_pricing'],
        ]);

        $card->handle_card_action(['price' => self::DECIMALS], 'save_lesson_pricing');
        $this->assertSame([['pl_lesson_pricing', self::CENTS, false]], $this->writes);
        $this->assertSame(array_keys(self::CENTS), array_keys($this->stored), 'Exactly the eight canonical cents keys.');

        // Every position, every invalid kind: reject with zero writes and the
        // original option byte-identical.
        foreach (array_keys(self::DECIMALS) as $member) {
            foreach (['', 'abc', '-0.01'] as $bad) {
                $this->stored = self::CENTS;
                $before = serialize($this->stored);
                LessonPricing::reset();
                $this->writes = [];
                $values = array_map(function ($v) { return (string) ((float) $v + 1); }, self::DECIMALS);
                $values[$member] = $bad;
                $error = null;
                try {
                    $card->handle_card_action(['price' => $values], 'save_lesson_pricing');
                } catch (\Exception $e) {
                    $error = $e;
                }
                $this->assertInstanceOf(\Exception::class, $error, $member . '/' . $bad);
                $this->assertNotSame('', $error->getMessage());
                $this->assertSame([], $this->writes, $member . '/' . $bad);
                $this->assertSame($before, serialize($this->stored));
            }
        }

        // An identical authorized resave keeps identical effective values.
        $this->stored = self::CENTS;
        LessonPricing::reset();
        $this->writes = [];
        $card->handle_card_action(['price' => self::DECIMALS], 'save_lesson_pricing');
        $card->handle_card_action(['price' => self::DECIMALS], 'save_lesson_pricing');
        $this->assertSame(self::CENTS, $this->stored);
        LessonPricing::reset();
        $this->assertSame(self::CENTS, LessonPricing::get_instance()->all());
    }

    /** The adapter prices each product field from its own kind's cell. */
    public function test_adapter_prices_each_kind_for_the_resolved_day(): void
    {
        $this->loadAdapter();
        $_POST = ['input_130' => 'unrelated|1', 'input_89' => '99', 'basePrice' => '$0.01'];

        $cases = [
            'private weekday'   => [10111, 30555, 333, '$101.11', '$305.55', '$3.33', '3.33'],
            'private weekend'   => [20222, 40666, 444, '$202.22', '$406.66', '$4.44', '4.44'],
            'household weekday' => [10111, 30555, 777, '$101.11', '$305.55', '$7.77', '7.77'],
            'household weekend' => [20222, 40666, 888, '$202.22', '$406.66', '$8.88', '8.88'],
        ];
        foreach ($cases as $name => [$private, $household, $fee, $b136, $b137, $b138, $decimal]) {
            $form = $this->form();
            $before = $this->nonPriceFootprint($form);
            $once = PricingFormAdapter::apply($form, $private, $household, $fee, 3);
            $fields = $this->fields($once);
            $this->assertSame($b136, $fields[136]['basePrice'], $name . ':136');
            $this->assertSame($b137, $fields[137]['basePrice'], $name . ':137');
            $this->assertSame($b138, $fields[138]['basePrice'], $name . ':138');
            $this->assertSame('Private Lesson', $fields[136]['label'], $name);
            $this->assertSame('Household Group Lesson', $fields[137]['label'], $name);
            $this->assertStringContainsString(':89}', $fields[138]['calculationFormula'], $name);
            $this->assertMatchesRegularExpression(
                '/(?<![0-9.])' . preg_quote($decimal, '/') . '(?![0-9.])/',
                $fields[138]['calculationFormula'],
                $name
            );
            $this->assertSame($before, $this->nonPriceFootprint($once), $name . ': non-price structure is untouched');
            $this->assertSame(35, (int) $this->fields($once)[35]['id'], 'total field 35 still present');
            $this->assertSame(serialize($once), serialize(PricingFormAdapter::apply($once, $private, $household, $fee, 3)), $name);
        }
        $this->assertSame([], $this->writes);
    }

    /**
     * The caller resolves kind and day once, all three handlers agree,
     * and the posted-price synchronization regression stays pinned.
     */
    public function test_caller_resolves_kind_and_day_once_for_every_handler(): void
    {
        $this->loadAdapter();
        $sut = $this->registration();

        $rows = [
            'household friday' => ['multi_ski', 'Friday Evening', 30555, 777, '$101.11', '$305.55', '$7.77'],
            'private friday'   => ['priv_ski', 'Friday Evening', 10111, 333, '$101.11', '$305.55', '$3.33'],
            'private sunday'   => ['priv_sb', 'Sunday Afternoon', 20222, 444, '$202.22', '$406.66', '$4.44'],
            'household sunday' => ['multi_sb', 'Sunday Afternoon', 40666, 888, '$202.22', '$406.66', '$8.88'],
        ];
        foreach ($rows as $name => [$select, $slot, $base, $fee, $b136, $b137, $b138]) {
            $this->catalogRows = [[
                'slug' => $select . '_controlled', 'select' => $select,
                'label' => $select . ' controlled lesson', 'sport' => 'ski',
                'duration' => strpos($select, 'multi_') === 0 ? 'multi-day' : 'single-day',
                'time_slot' => $slot, 'limit' => 5,
            ]];
            LessonCatalog::reset();
            foreach (['handle_pre_rendering', 'handle_pre_validation', 'handle_pre_submission_filter'] as $handler) {
                $_POST = [
                    'input_' . self::FIELD_MAP[$select] => $select . ' controlled lesson|9999',
                    'input_89' => '3',
                ];
                $fields = $this->fields($sut->{$handler}($this->form()));
                $this->assertSame('Private Lesson', $fields[136]['label'], '' . $name . '/' . $handler);
                $this->assertSame('Household Group Lesson', $fields[137]['label'], '' . $name . '/' . $handler);
                $this->assertSame($b136, $fields[136]['basePrice'], $name . '/' . $handler);
                $this->assertSame($b137, $fields[137]['basePrice'], $name . '/' . $handler);
                $this->assertSame($b138, $fields[138]['basePrice'], $name . '/' . $handler);
            }
        }

        // An unresolved row is presentation only. Both base prices still use
        // the weekend default, but the per-additional-person fee uses the
        // private rate: field 138 is shown only for a private discipline, and
        // the household default made the whole form render that fee at the
        // household rate before any lesson had been chosen.
        $_POST = [];
        $fields = $this->fields($sut->handle_pre_rendering($this->form()));
        $this->assertSame('$202.22', $fields[136]['basePrice']);
        $this->assertSame('$406.66', $fields[137]['basePrice']);
        $this->assertSame('$4.44', $fields[138]['basePrice']);

        // Posted-price synchronization: replace what the request carried, never
        // create a key, and leave a non-submission request alone.
        $this->catalogRows = [[
            'slug' => 'priv_ski_controlled', 'select' => 'priv_ski',
            'label' => 'priv_ski controlled lesson', 'sport' => 'ski',
            'duration' => 'single-day', 'time_slot' => 'Friday Evening', 'limit' => 5,
        ]];
        LessonCatalog::reset();
        $_POST = [
            'gform_submit' => '33',
            'input_130' => 'priv_ski controlled lesson|9999',
            'input_89' => '3',
            'input_136_2' => '$0.01',
            'input_138_2' => '$0.02',
            'input_35_2' => '$999.99',
        ];
        $sut->handle_pre_submission_filter($this->form());
        $this->assertSame('$101.11', $_POST['input_136_2']);
        $this->assertSame('$3.33', $_POST['input_138_2']);
        $this->assertArrayNotHasKey('input_137_2', $_POST, 'An absent posted key stays absent.');
        $this->assertSame('$999.99', $_POST['input_35_2'], 'Gravity Forms owns the total field.');

        unset($_POST['gform_submit']);
        $_POST['input_136_2'] = '$0.01';
        $sut->handle_pre_submission_filter($this->form());
        $this->assertSame('$0.01', $_POST['input_136_2'], 'A non-submission request is untouched.');

        $this->assertSame([], $this->writes);
    }

    public function test_all_handlers_recompute_student_range_for_array_and_object_fields(): void
    {
        $this->loadAdapter();
        $sut = $this->registration();

        foreach (['object', 'array'] as $representation) {
            foreach (['handle_pre_rendering', 'handle_pre_validation', 'handle_pre_submission_filter'] as $handler) {
                $form = $this->form();
                if ($representation === 'array') {
                    $form['fields'] = array_map(static function ($field): array {
                        return (array) $field;
                    }, $form['fields']);
                }
                $before = $this->fields($form)[89];

                $_POST = ['input_130' => 'priv_ski controlled lesson|9999', 'input_89' => '3'];
                $private = $sut->{$handler}($form);
                $privateField = $this->fields($private)[89];
                $this->assertSame(1, $privateField['rangeMin'], "{$representation}/{$handler}/private minimum");
                $this->assertSame(3, $privateField['rangeMax'], "{$representation}/{$handler}/private maximum");

                $withoutRange = $privateField;
                unset($withoutRange['rangeMin'], $withoutRange['rangeMax']);
                unset($before['rangeMin'], $before['rangeMax']);
                $this->assertSame($before, $withoutRange, "{$representation}/{$handler} changes only the range");

                $_POST = ['input_132' => 'multi_ski controlled lesson|9999', 'input_89' => '3'];
                $household = $sut->{$handler}($private);
                $householdField = $this->fields($household)[89];
                $this->assertSame(1, $householdField['rangeMin'], "{$representation}/{$handler}/household minimum");
                $this->assertSame(5, $householdField['rangeMax'], "{$representation}/{$handler}/household maximum");
                $this->assertSame(
                    serialize($household),
                    serialize($sut->{$handler}($household)),
                    "{$representation}/{$handler}/household idempotence"
                );
            }
        }
    }
}
