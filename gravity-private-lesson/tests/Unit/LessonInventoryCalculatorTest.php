<?php

namespace Tests\Unit;

use skibacs\coaching\LessonInventoryCalculator;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Real field metadata drives
 * deterministic per-lesson registration inventory arithmetic.
 */
class LessonInventoryCalculatorTest extends TestCase
{
    protected function tearDown(): void
    {
        \GFAPI::reset();
        parent::tearDown();
    }

    public function test_counts_one_registration_for_selected_lesson_and_normalizes_label(): void
    {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields([
            'num_students' => 10,
            'priv_ski' => 11,
        ]);

        $counts = $calculator->count_people_by_section([
            '10' => '3',
            '11' => '  Adult Half-Day Ski Lesson | 199.00  ',
        ], $fields);

        $this->assertSame([
            'priv_ski::Adult Half-Day Ski Lesson' => 1,
        ], $counts);
    }

    public function test_counts_each_populated_historical_lesson_selection_once(): void
    {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields([
            'num_students' => 10,
            'priv_ski' => 11,
            'priv_sb' => 12,
            'multi_ski' => 13,
            'multi_sb' => 14,
        ]);

        $counts = $calculator->count_people_by_section([
            '10' => '5',
            '11' => 'Private Ski',
            '12' => 'Private Snowboard',
            '13' => 'Multi Ski',
            '14' => 'Multi Snowboard',
        ], $fields);

        $this->assertSame([
            'priv_ski::Private Ski' => 1,
            'priv_sb::Private Snowboard' => 1,
            'multi_ski::Multi Ski' => 1,
            'multi_sb::Multi Snowboard' => 1,
        ], $counts);
    }

    /**
     * @dataProvider nonPositiveStudentQuantityProvider
     */
    public function test_student_quantity_never_changes_registration_count(
        array $fieldMeta,
        array $entry
    ): void {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields($fieldMeta);

        $counts = $calculator->count_people_by_section($entry, $fields);

        $this->assertSame([
            'priv_ski::Private Ski' => 1,
        ], $counts);
    }

    public static function nonPositiveStudentQuantityProvider(): iterable
    {
        yield 'student metadata absent' => [
            ['priv_ski' => 11],
            ['11' => 'Private Ski'],
        ];
        yield 'student metadata has zero field id' => [
            ['num_students' => 0, 'priv_ski' => 11],
            ['11' => 'Private Ski'],
        ];
        yield 'student value absent' => [
            ['num_students' => 10, 'priv_ski' => 11],
            ['11' => 'Private Ski'],
        ];
        yield 'student value is zero' => [
            ['num_students' => 10, 'priv_ski' => 11],
            ['10' => '0', '11' => 'Private Ski'],
        ];
        yield 'student value is negative' => [
            ['num_students' => 10, 'priv_ski' => 11],
            ['10' => '-2', '11' => 'Private Ski'],
        ];
        yield 'student value is nonnumeric' => [
            ['num_students' => 10, 'priv_ski' => 11],
            ['10' => 'many', '11' => 'Private Ski'],
        ];
    }

    public function test_ignores_unusable_lesson_metadata_blank_labels_and_waitlists(): void
    {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields([
            'num_students' => 10,
            'priv_ski' => 0,
            'priv_sb' => 12,
            'multi_ski' => 13,
            'multi_sb' => 14,
        ]);

        $counts = $calculator->count_people_by_section([
            '10' => '2',
            '11' => 'Unmapped Lesson',
            '12' => ' | 100.00',
            '13' => '   ',
            '14' => 'Saturday WAITLIST',
        ], $fields);

        $this->assertSame([], $counts);
    }

    public function test_preserves_select_identity_and_input_bytes(): void
    {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields(['priv_ski' => 11, 'multi_ski' => 13, 'multi_sb' => 14]);
        $entry = [
            '11' => 'Same Label|100',
            '13' => 'Same Label|200',
            '14' => 'Mixed Waitlist',
        ];
        $before = $entry;

        $this->assertSame([
            'priv_ski::Same Label' => 1,
            'multi_ski::Same Label' => 1,
        ], $calculator->count_people_by_section($entry, $fields));
        $this->assertSame($before, $entry);
    }

    /**
     * @dataProvider paginationCountProvider
     */
    public function test_paginates_active_entries_and_counts_each_registration_once(
        int $entryCount,
        array $expectedOffsets
    ): void
    {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields(['priv_ski' => 11]);
        $entries = [];
        for ($i = 0; $i < $entryCount; $i++) {
            $entries[] = [
                'id' => (string) ($i + 1),
                '11' => 'Private Ski',
                '10' => (string) (($i % 5) + 1),
                'payment_status' => ['Paid', 'Refunded', 'Processing'][$i % 3],
            ];
        }

        \GFAPI::$entries_callback = static function ($formId, $criteria, $sorting, &$paging) use ($entries) {
            return array_slice($entries, $paging['offset'], $paging['page_size']);
        };

        $expected = $entryCount === 0 ? [] : ['priv_ski::Private Ski' => $entryCount];
        $this->assertSame($expected, $calculator->calculate_lesson_inventory($fields));
        $this->assertSame($expectedOffsets, array_column(array_column(\GFAPI::$get_entries_calls, 'paging'), 'offset'));
        foreach (\GFAPI::$get_entries_calls as $call) {
            $this->assertSame(43, $call['form_id']);
            $this->assertSame(['status' => 'active'], $call['criteria']);
            $this->assertSame(200, $call['paging']['page_size']);
        }
    }

    public static function paginationCountProvider(): iterable
    {
        yield 'zero' => [0, [0]];
        yield '199' => [199, [0]];
        yield '200' => [200, [0, 200]];
        yield '201' => [201, [0, 200]];
        yield '400' => [400, [0, 200, 400]];
    }

    public function test_remaining_capacity_uses_registration_counts_and_omits_waitlists(): void
    {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields(['priv_ski' => 11, 'multi_ski' => 13]);
        \GFAPI::$next_entries = [
            ['id' => '1', '11' => 'Known Lesson', '10' => '5'],
            ['id' => '2', '11' => 'Known Lesson', '10' => '1'],
            ['id' => '3', '11' => 'Open Lesson', '10' => '3'],
            ['id' => '4', '13' => 'Unknown Lesson', '10' => '3'],
            ['id' => '5', '11' => 'Known Waitlist', '10' => '2'],
        ];
        $this->seedCatalog([
            [
                'slug' => 'known',
                'select' => 'priv_ski',
                'label' => 'Known Lesson',
                'duration' => 'single-day',
                'sport' => 'ski',
                'time_slot' => 'Saturday',
                'limit' => 2,
            ],
            [
                'slug' => 'open',
                'select' => 'priv_ski',
                'label' => 'Open Lesson',
                'duration' => 'single-day',
                'sport' => 'ski',
                'time_slot' => 'Sunday',
                'limit' => 10,
            ],
        ]);

        $rows = $calculator->calculate_remaining_capacity($fields);

        $this->assertSame(2, $rows['priv_ski::Known Lesson']['used']);
        $this->assertSame(0, $rows['priv_ski::Known Lesson']['remaining']);
        $this->assertSame('known', $rows['priv_ski::Known Lesson']['slug']);
        $this->assertSame(1, $rows['priv_ski::Open Lesson']['used']);
        $this->assertSame(9, $rows['priv_ski::Open Lesson']['remaining']);
        $this->assertNull($rows['multi_ski::Unknown Lesson']['slug']);
        $this->assertSame(1, $rows['multi_ski::Unknown Lesson']['used']);
        $this->assertSame('N/A', $rows['multi_ski::Unknown Lesson']['limit']);
        $this->assertSame('N/A', $rows['multi_ski::Unknown Lesson']['remaining']);
        $this->assertArrayNotHasKey('priv_ski::Known Waitlist', $rows);
    }

    public function test_used_for_label_counts_registrations_and_excludes_exact_entry(): void
    {
        $calculator = $this->makeCalculator();
        $fields = $this->makeFields(['priv_ski' => 11]);
        \GFAPI::$next_entries = [
            ['id' => '101', '11' => 'Private Ski', '10' => '5'],
            ['id' => '102', '11' => 'Private Ski', '10' => '1'],
            ['id' => '103', '11' => 'Other Ski', '10' => '3'],
            ['id' => '104', '11' => 'Private Ski Waitlist', '10' => '2'],
        ];

        $this->assertSame(2, $calculator->used_for_label('priv_ski', 'Private Ski', $fields));
        $this->assertSame(1, $calculator->used_for_label('priv_ski', 'Private Ski', $fields, 101));
        $this->assertSame(1, $calculator->used_for_label('priv_ski', 'Private Ski', $fields, '101'));
        $this->assertSame(2, $calculator->used_for_label('priv_ski', 'Private Ski', $fields, 999));
        $this->assertSame(0, $calculator->used_for_label('priv_ski', 'Private Ski Waitlist', $fields));
    }

    private function makeCalculator(): LessonInventoryCalculator
    {
        $session = new \stdClass();
        $session->form_id = 43;

        return new LessonInventoryCalculator($session);
    }

    private function makeFields(array $shortNameToFieldId): FieldMetaCollection
    {
        $metadata = [];
        foreach ($shortNameToFieldId as $shortName => $fieldId) {
            $metadata[$shortName] = ['field_id' => $fieldId];
        }

        return new FieldMetaCollection($metadata);
    }

    private function seedCatalog(array $lessons): void
    {
        \skibacs\coaching\LessonCatalog::reset();
        $reflection = new \ReflectionClass(\skibacs\coaching\LessonCatalog::class);
        $instance = $reflection->newInstanceWithoutConstructor();
        $lessonsProperty = $reflection->getProperty('lessons');
        $lessonsProperty->setAccessible(true);
        $lessonsProperty->setValue($instance, $lessons);
        $instanceProperty = $reflection->getProperty('instance');
        $instanceProperty->setAccessible(true);
        $instanceProperty->setValue(null, $instance);
    }
}
