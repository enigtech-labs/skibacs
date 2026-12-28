<?php

namespace Tests\Unit;

use skibacs\lesson\LessonInventoryCalculator;
use skibacs\core\FieldMetaCollection;

/**
 * Comprehensive tests for LessonInventoryCalculator::count_people_by_section().
 *
 * Covers: multi-group pages, override routing (adult/youth/jetsters/withdrawal),
 * quantity handling, empty entries, multiple pages, and edge cases.
 */
class LessonInventoryCalculatorExpandedTest extends TestCase
{
    private function makeCalculator(): LessonInventoryCalculator
    {
        $session = new \stdClass();
        $session->form_id = 1;
        return new LessonInventoryCalculator($session);
    }

    // ------------------------------------------------------------------
    // Basic counting
    // ------------------------------------------------------------------

    public function test_youth_lesson_is_counted(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'youth_group_lesson' => ['field_id' => '7', 'page_name' => 'page1'],
        ];
        $entry = [
            '7'         => 'Youth - Intermediate',
            'input_7.3' => '1',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['youth - intermediate' => 1], $counts);
    }

    public function test_jetsters_lesson_is_counted(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'jetsters_group_lesson' => ['field_id' => '9', 'page_name' => 'page1'],
        ];
        $entry = [
            '9'         => 'Jetsters - Beginner',
            'input_9.3' => '3',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['jetsters - beginner' => 3], $counts);
    }

    public function test_quantity_defaults_to_1_when_missing(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson' => ['field_id' => '5', 'page_name' => 'page1'],
        ];
        $entry = [
            '5' => 'Adult - Advanced',
            // no input_5.3 key
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['adult - advanced' => 1], $counts);
    }

    public function test_quantity_defaults_to_1_when_empty_string(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson' => ['field_id' => '5', 'page_name' => 'page1'],
        ];
        $entry = [
            '5'         => 'Adult - Advanced',
            'input_5.3' => '',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['adult - advanced' => 1], $counts);
    }

    // ------------------------------------------------------------------
    // Empty / missing data
    // ------------------------------------------------------------------

    public function test_empty_entry_returns_empty_counts(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson' => ['field_id' => '5', 'page_name' => 'page1'],
        ];
        $entry = [];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame([], $counts);
    }

    public function test_empty_meta_returns_empty_counts(): void
    {
        $calc = $this->makeCalculator();

        $entry = ['5' => 'Adult - Beginner', 'input_5.3' => '2'];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection([]));

        $this->assertSame([], $counts);
    }

    public function test_blank_lesson_value_is_skipped(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson' => ['field_id' => '5', 'page_name' => 'page1'],
        ];
        $entry = [
            '5'         => '',
            'input_5.3' => '2',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame([], $counts);
    }

    // ------------------------------------------------------------------
    // Multi-page support
    // ------------------------------------------------------------------

    public function test_multiple_pages_aggregate_independently(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson'   => ['field_id' => '5', 'page_name' => 'page1'],
            'adult_group_lesson_2' => ['field_id' => '15', 'page_name' => 'page2'],
        ];
        $entry = [
            '5'          => 'Adult - Beginner',
            'input_5.3'  => '2',
            '15'         => 'Adult - Beginner',
            'input_15.3' => '3',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        // Both pages' counts should aggregate to same key
        $this->assertSame(['adult - beginner' => 5], $counts);
    }

    public function test_multiple_pages_different_lessons(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson'   => ['field_id' => '5', 'page_name' => 'page1'],
            'youth_group_lesson_2' => ['field_id' => '17', 'page_name' => 'page2'],
        ];
        $entry = [
            '5'          => 'Adult - Advanced',
            'input_5.3'  => '1',
            '17'         => 'Youth - Beginner',
            'input_17.3' => '2',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame([
            'adult - advanced' => 1,
            'youth - beginner' => 2,
        ], $counts);
    }

    // ------------------------------------------------------------------
    // Override logic
    // ------------------------------------------------------------------

    public function test_adult_override_replaces_adult_lesson(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'adult_group_lesson'          => ['field_id' => '5',  'page_name' => 'page1'],
        ];
        $entry = [
            '10'        => 'Adult - Expert Level',
            '5'         => 'Adult - Beginner',
            'input_5.3' => '2',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        // Override targets adult, so normal adult lesson replaced
        $this->assertArrayHasKey('adult - expert level', $counts);
        $this->assertSame(2, $counts['adult - expert level']);
        $this->assertArrayNotHasKey('adult - beginner', $counts);
    }

    public function test_youth_override_replaces_youth_lesson(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'youth_group_lesson'          => ['field_id' => '7',  'page_name' => 'page1'],
        ];
        $entry = [
            '10'        => 'Youth - Special Class',
            '7'         => 'Youth - Beginner',
            'input_7.3' => '1',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertArrayHasKey('youth - special class', $counts);
        $this->assertArrayNotHasKey('youth - beginner', $counts);
    }

    public function test_jetsters_override_replaces_jetsters_lesson(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'jetsters_group_lesson'       => ['field_id' => '9',  'page_name' => 'page1'],
        ];
        $entry = [
            '10'        => 'Jetsters - Advanced',
            '9'         => 'Jetsters - Beginner',
            'input_9.3' => '2',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertArrayHasKey('jetsters - advanced', $counts);
        $this->assertArrayNotHasKey('jetsters - beginner', $counts);
    }

    public function test_override_does_not_affect_other_groups(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'adult_group_lesson'          => ['field_id' => '5',  'page_name' => 'page1'],
            'youth_group_lesson'          => ['field_id' => '7',  'page_name' => 'page1'],
        ];
        $entry = [
            '10'        => 'Adult - Expert',
            '5'         => 'Adult - Beginner',
            'input_5.3' => '1',
            '7'         => 'Youth - Intermediate',
            'input_7.3' => '3',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        // Adult overridden, youth untouched
        $this->assertArrayHasKey('adult - expert', $counts);
        $this->assertSame(1, $counts['adult - expert']);
        $this->assertArrayHasKey('youth - intermediate', $counts);
        $this->assertSame(3, $counts['youth - intermediate']);
    }

    public function test_withdrawal_override_from_youth_field(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'youth_group_lesson'          => ['field_id' => '7',  'page_name' => 'page1'],
        ];
        $entry = [
            '10'        => 'Withdrawal',
            '7'         => 'Youth - Beginner',
            'input_7.3' => '4',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['withdrawal' => 4], $counts);
    }

    public function test_withdrawal_defaults_qty_1_when_no_group_field(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
        ];
        $entry = [
            '10' => 'Withdrawal',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['withdrawal' => 1], $counts);
    }

    public function test_withdrawal_with_pipe_format(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'adult_group_lesson'          => ['field_id' => '5',  'page_name' => 'page1'],
        ];
        $entry = [
            '10'        => 'Withdrawal|extra',
            '5'         => 'Adult - Beginner',
            'input_5.3' => '2',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['withdrawal' => 2], $counts);
    }

    public function test_override_with_pipe_price_format(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'adult_group_lesson'          => ['field_id' => '5',  'page_name' => 'page1'],
        ];
        $entry = [
            '10'        => 'Adult - Expert|$50.00',
            '5'         => 'Adult - Beginner',
            'input_5.3' => '1',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertArrayHasKey('adult - expert', $counts);
        $this->assertSame(1, $counts['adult - expert']);
    }

    // ------------------------------------------------------------------
    // Suffix numbering on field names
    // ------------------------------------------------------------------

    public function test_numbered_suffix_fields_work(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson_3'          => ['field_id' => '25', 'page_name' => 'page3'],
            'group_lesson_admin_override_3' => ['field_id' => '30', 'page_name' => 'page3'],
        ];
        $entry = [
            '25'         => 'Adult - Beginner',
            'input_25.3' => '2',
            '30'         => '',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame(['adult - beginner' => 2], $counts);
    }

    // ------------------------------------------------------------------
    // Mixed groups on same page
    // ------------------------------------------------------------------

    public function test_all_three_groups_on_same_page(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson'    => ['field_id' => '5', 'page_name' => 'page1'],
            'youth_group_lesson'    => ['field_id' => '7', 'page_name' => 'page1'],
            'jetsters_group_lesson' => ['field_id' => '9', 'page_name' => 'page1'],
        ];
        $entry = [
            '5'         => 'Adult - Advanced',
            'input_5.3' => '1',
            '7'         => 'Youth - Intermediate',
            'input_7.3' => '2',
            '9'         => 'Jetsters - Beginner',
            'input_9.3' => '1',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame([
            'adult - advanced'      => 1,
            'youth - intermediate'  => 2,
            'jetsters - beginner'   => 1,
        ], $counts);
    }

    // ------------------------------------------------------------------
    // Field ID edge cases
    // ------------------------------------------------------------------

    public function test_field_with_empty_field_id_is_skipped(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'adult_group_lesson' => ['field_id' => '', 'page_name' => 'page1'],
        ];
        $entry = [
            '' => 'Adult - Beginner',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        $this->assertSame([], $counts);
    }

    public function test_multiple_withdrawals_across_pages_aggregate(): void
    {
        $calc = $this->makeCalculator();

        $meta = [
            'group_lesson_admin_override'   => ['field_id' => '10', 'page_name' => 'page1'],
            'adult_group_lesson'            => ['field_id' => '5',  'page_name' => 'page1'],
            'group_lesson_admin_override_2' => ['field_id' => '20', 'page_name' => 'page2'],
            'youth_group_lesson_2'          => ['field_id' => '17', 'page_name' => 'page2'],
        ];
        $entry = [
            '10'         => 'Withdrawal',
            '5'          => 'Adult - Beginner',
            'input_5.3'  => '2',
            '20'         => 'Withdrawal',
            '17'         => 'Youth - Beginner',
            'input_17.3' => '3',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        // Both pages produce withdrawals that should aggregate
        $this->assertSame(['withdrawal' => 5], $counts);
    }

    // ------------------------------------------------------------------
    // Lesson name prefix stripping
    // ------------------------------------------------------------------

    public function test_lesson_value_with_redundant_prefix_gets_stripped(): void
    {
        $calc = $this->makeCalculator();

        // Entry value has "Adult - " prefix which matches the adult group
        // The add_count_from_field strips the prefix and rebuilds as "adult - <lesson>"
        $meta = [
            'adult_group_lesson' => ['field_id' => '5', 'page_name' => 'page1'],
        ];
        $entry = [
            '5'         => 'Adult - Beginner',
            'input_5.3' => '1',
        ];

        $counts = $calc->count_people_by_section($entry, new FieldMetaCollection($meta));

        // Key should be lowercase "adult - beginner"
        $this->assertArrayHasKey('adult - beginner', $counts);
    }
}
