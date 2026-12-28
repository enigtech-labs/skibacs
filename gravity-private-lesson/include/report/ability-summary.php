<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AbilitySummaryReport
 *
 * Counts students grouped by (lesson_label, ability_level).
 */
class AbilitySummaryReport extends LessonReportBase
{
    protected const NAME = 'Ability Summary';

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
            $level = $student['ability_level'] !== '' ? $student['ability_level'] : '(unspecified)';
            $key = $info['select'] . '::' . $info['label'] . '::' . $level;
            if (!isset($this->tally[$key])) {
                $this->tally[$key] = [
                    'lesson_select' => $info['select'],
                    'lesson_label'  => $info['label'],
                    'sport'         => $info['sport'],
                    'duration'      => $info['duration'],
                    'ability_level' => $level,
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
            return [$a->lesson_label, $a->ability_level] <=> [$b->lesson_label, $b->ability_level];
        });
        return $out;
    }
}
