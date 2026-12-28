<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) {
    exit;
}

use skibacs\core\GravityReport;

/**
 * LessonBaseReport
 *
 * Common helper logic shared by all lesson-based reports
 * (ClassReport, AbilitySummaryReport, LessonDetailReport, LessonSummaryReport).
 */
abstract class LessonReportBase extends GravityReport
{
    public function __construct($session, $meta)
    {
        parent::__construct($session, $meta);
        $this->REPORT_VIEWER = LR_PLUGIN_DIR . 'template/lesson-report-viewer.php';
    }

    /**
     * Resolve the normalized group key: 'adult', 'youth', or 'jetsters'
     */
    protected function resolve_group_key(string $lesson_group): ?string
    {
        $g = strtolower($lesson_group);
        if (strpos($g, 'adult') !== false)    return 'adult';
        if (strpos($g, 'youth') !== false)    return 'youth';
        if (strpos($g, 'jetster') !== false)  return 'jetsters';
        return null;
    }

    /**
     * Normalize group name for display
     */
    protected function normalize_group_name(string $label): string
    {
        $label = strtolower($label);
        if (strpos($label, 'adult') !== false) return 'Adult';
        if (strpos($label, 'youth') !== false) return 'Youth';
        if (strpos($label, 'jetster') !== false) return 'Jetsters';
        return 'Other';
    }

    /**
     * Normalize a lesson name string (remove plurals, trim spaces)
     */
    protected function normalize(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('/\s+/', ' ', $s);
        $s = str_replace(['mornings', 'nights', 'afternoons'], ['morning', 'night', 'afternoon'], $s);
        return $s;
    }

    /**
     * Resolve time_slot from pricing array based on lesson group and name
     */
    protected function find_time_slot(string $lesson_group, string $lesson_name): string
    {
        $session = $this->session;
        $pricing = $session->pricing;
        $group_key = $this->resolve_group_key($lesson_group);
        if (!$group_key || empty($pricing[$group_key]['choices'])) {
            return '';
        }

        $lesson_norm = $this->normalize($lesson_name);

        // Exact match first
        foreach ($pricing[$group_key]['choices'] as $choice_key => $choice) {
            if ($lesson_norm === $this->normalize($choice_key)) {
                return $choice['time_slot'] ?? '';
            }
        }

        // Partial match fallback
        foreach ($pricing[$group_key]['choices'] as $choice_key => $choice) {
            $choice_norm = $this->normalize($choice_key);
            if (strpos($lesson_norm, $choice_norm) !== false || strpos($choice_norm, $lesson_norm) !== false) {
                return $choice['time_slot'] ?? '';
            }
        }

        return '';
    }

    /**
     * Resolve the display label from pricing array
     */
    protected function resolve_lesson_label(string $lesson_group, string $lesson_key): string
    {
        $session = $this->session;
        $pricing = $session->pricing;
        $group_key = $this->resolve_group_key($lesson_group);

        if (!$group_key || empty($pricing[$group_key]['choices'])) {
            return $lesson_key;
        }

        // Exact match
        foreach ($pricing[$group_key]['choices'] as $choice_key => $lesson) {
            if (strcasecmp($choice_key, $lesson_key) === 0) {
                return $lesson['label'] ?? $lesson_key;
            }
        }

        // Partial match
        foreach ($pricing[$group_key]['choices'] as $choice_key => $lesson) {
            if (stripos($lesson_key, $choice_key) !== false || stripos($choice_key, $lesson_key) !== false) {
                return $lesson['label'] ?? $lesson_key;
            }
        }

        return $lesson_key;
    }

    /**
     * Detect sport type from the lesson name
     */
    protected function detect_sport(string $lesson_name): string
    {
        $ln = strtolower($lesson_name);
        return (strpos($ln, 'snowboard') !== false) ? 'Snowboard' : 'Ski';
    }

    /**
     * Safely extract entry value by field id
     */
    protected function get_entry_value(array $entry, ?int $field_id)
    {
        if (!$field_id) return '';
        $val = $entry[(string)$field_id] ?? '';
        if (is_array($val)) {
            return implode(', ', array_filter($val));
        }
        return trim((string)$val);
    }
}



/**
 * ClassReportBase
 *
 * Base class for lesson/class reports that should exclude
 * admin-withdrawal rows (LR_WITHDRAWAL).
 *
 * IMPORTANT:
 * - We filter by the override column because Withdrawal only exists in admin override.
 * - This assumes the concrete report includes 'Group Lesson Admin Override' in its row output.
 */
abstract class ClassReportBase extends LessonReportBase
{
    public function get_data($start_date, $end_date): array
    {
        // Let the normal GravityReport pipeline run (fetch entries -> extract rows -> process_rows)
        $rows = parent::get_data($start_date, $end_date);

        if (empty($rows)) {
            return [];
        }

        $filtered = array_filter($rows, function ($row) {
            if (!is_object($row)) {
                return false;
            }

            // Prefer filtering via override (since Withdrawal only comes from override)
            $override = $row->{'lesson_name'} ?? '';
            $override = is_string($override) ? trim($override) : '';

            if ($override === LR_WITHDRAWAL) {
                return false; // exclude withdrawal rows
            }

            return true;
        });

        return array_values($filtered);
    }
}
