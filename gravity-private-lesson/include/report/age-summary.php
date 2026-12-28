<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AgeSummaryReport
 *
 * Counts students grouped by (lesson_label, age_range). When age_range is
 * "17 years or younger" the student_age is folded into the row.
 */
class AgeSummaryReport extends LessonReportBase
{
    protected const NAME = 'Age Summary';

    private array $tally = [];

    protected function initialize_extraction()
    {
        $this->tally = [];
    }

    protected function extract_row_data(array $entry): array
    {
        $fc = $this->session->fields;
        $info = $this->extract_household_lesson($entry, $fc);
        if ($info['label'] === '' || $this->is_waitlist_label($info['label'])) {
            return [];
        }

        foreach ($this->iterate_students($entry, $fc) as $student) {
            $age_range = $student['age_range'] !== '' ? $student['age_range'] : '(unspecified)';
            $age_label = $age_range;
            if ($age_range === '17 years or younger' && $student['student_age'] !== '') {
                $age_label = "17 or younger / age {$student['student_age']}";
            }

            $key = $info['select'] . '::' . $info['label'] . '::' . $age_label;
            if (!isset($this->tally[$key])) {
                $this->tally[$key] = [
                    'lesson_select' => $info['select'],
                    'lesson_label'  => $info['label'],
                    'sport'         => $info['sport'],
                    'duration'      => $info['duration'],
                    'age_bucket'    => $age_label,
                    'student_count' => 0,
                ];
            }
            $this->tally[$key]['student_count']++;
        }

        return [];
    }

    protected function process_rows(array $rows): array
    {
        $out = [];
        foreach ($this->tally as $row) {
            $out[] = (object) $row;
        }
        usort($out, function ($a, $b) {
            return [$a->lesson_label, $a->age_bucket] <=> [$b->lesson_label, $b->age_bucket];
        });
        return $out;
    }
}
