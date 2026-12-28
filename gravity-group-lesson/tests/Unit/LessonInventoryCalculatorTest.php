<?php

namespace Tests\Unit;

use skibacs\lesson\LessonInventoryCalculator;
use skibacs\core\FieldMetaCollection;

/**
 * Smoke tests for LessonInventoryCalculator::count_people_by_section().
 *
 * These verify the test framework is wired correctly and that the pure
 * counting logic works without WordPress or GravityForms. Real coverage
 * of calculate_lesson_inventory() (which calls GFAPI) belongs in future tests.
 */
class LessonInventoryCalculatorTest extends TestCase
{
    private function makeCalculator(): LessonInventoryCalculator
    {
        $session = new \stdClass();
        $session->form_id = 1;
        return new LessonInventoryCalculator($session);
    }

    public function test_single_adult_lesson_is_counted(): void
    {
        $calc = $this->makeCalculator();

        $fc = new FieldMetaCollection([
            'adult_group_lesson' => ['field_id' => '5', 'page_name' => 'page1'],
        ]);
        $entry = [
            '5'         => 'Adult - Beginner',
            'input_5.3' => '2',
        ];

        $counts = $calc->count_people_by_section($entry, $fc);

        $this->assertSame(['adult - beginner' => 2], $counts);
    }

    public function test_withdrawal_override_routes_to_withdrawal_bucket(): void
    {
        $calc = $this->makeCalculator();

        $fc = new FieldMetaCollection([
            'group_lesson_admin_override' => ['field_id' => '10', 'page_name' => 'page1'],
            'adult_group_lesson'          => ['field_id' => '5',  'page_name' => 'page1'],
        ]);
        $entry = [
            '10'        => 'Withdrawal',
            '5'         => 'Adult - Beginner',
            'input_5.3' => '3',
        ];

        $counts = $calc->count_people_by_section($entry, $fc);

        $this->assertArrayHasKey('withdrawal', $counts);
        $this->assertSame(3, $counts['withdrawal']);
        // The normal lesson bucket must not be populated when override is Withdrawal
        $this->assertArrayNotHasKey('adult - beginner', $counts);
    }
}
