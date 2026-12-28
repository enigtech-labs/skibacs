<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LessonSummaryReport
 *
 * One row per (lesson select, lesson label) with household + student counts.
 */
class LessonSummaryReport extends LessonReportBase
{
    protected const NAME = 'Registration Summary';

    private array $tally = [];

    protected function initialize_extraction()
    {
        $this->tally = [];
    }

    protected function extract_row_data(array $entry): array
    {
        $fc = $this->session->fields;
        $info = $this->extract_household_lesson($entry, $fc);
        if ($info['label'] === '') {
            return [];
        }

        $key = $info['select'] . '::' . $info['label'];
        if (!isset($this->tally[$key])) {
            $this->tally[$key] = [
                'select'         => $info['select'],
                'duration'       => $info['duration'],
                'sport'          => $info['sport'],
                'lesson_label'   => $info['label'],
                'household_count' => 0,
                'student_count'   => 0,
            ];
        }
        $this->tally[$key]['household_count']++;
        $this->tally[$key]['student_count'] += $this->extract_num_students($entry, $fc);

        return [];
    }

    protected function process_rows(array $rows): array
    {
        $out = [];
        foreach ($this->tally as $row) {
            $out[] = (object) $row;
        }
        usort($out, function ($a, $b) {
            return [$a->select, $a->lesson_label] <=> [$b->select, $b->lesson_label];
        });
        return $out;
    }
}
