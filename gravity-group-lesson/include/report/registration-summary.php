<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) {
    exit;
}

require_once LR_PLUGIN_DIR . 'include/report/lesson-base-report.php';

/**
 * LessonSummaryReport
 * Summarizes capacity, enrollment, and remaining spots per lesson.
 */
class LessonSummaryReport extends LessonReportBase
{
    protected const NAME = 'Lesson Summary';

    public function get_data($start_date, $end_date): array
    {
        $session = $this->session;
        $fc      = $session->fields;
        $pricing = $session->pricing;

        $calculator = $session->get_inventory_calculator();
        $remaining_data = $calculator->calculate_remaining_capacity($fc);

        $report = [];

        foreach ($pricing as $group_key => $pdata) {
            $normalized_group = $this->normalize_group_name($pdata['label']);

            foreach ($pdata['choices'] as $lesson_key => $choice) {
                // ❌ removed waitlist exclusion
                // if (stripos($lesson_key, 'waitlist') !== false) continue;

                $lesson_label = $choice['label']
                    ?? $this->resolve_lesson_label($normalized_group, $lesson_key);

                $key_lower = strtolower("$group_key - $lesson_key");

                $stats = $remaining_data[$key_lower] ?? [
                    'limit'     => $choice['limit'] ?? null,
                    'used'      => 0,
                    'remaining' => $choice['limit'] ?? null,
                ];

                $report[] = (object)[
                    'lesson_group' => $normalized_group,
                    'lesson_name'  => $lesson_label,
                    'capacity'     => $stats['limit'],
                    'count'        => $stats['used'],
                    'available'    => $stats['remaining'],
                ];
            }
        }

        // Append Withdrawal row (lesson_group = "(all)")
        $wstats = $remaining_data['withdrawal'] ?? [
            'limit'     => 0,
            'used'      => 0,
            'remaining' => 0,
        ];

        $report[] = (object)[
            'lesson_group' => '(all)',
            'lesson_name'  => LR_WITHDRAWAL,
            'capacity'     => 0,
            'count'        => $wstats['used'],
            'available'    => 0,
        ];

        return $report;
    }

    protected function extract_row_data(array $entry): array
    {
        return [];
    }
}
