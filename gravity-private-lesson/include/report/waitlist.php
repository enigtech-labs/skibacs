<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WaitListReport
 *
 * One row per student belonging to a household whose selected lesson label
 * indicates "Waitlist". Useful when the form's choices contain
 * "Waitlist" / "Waitlist - <details>" entries.
 */
class WaitListReport extends LessonReportBase
{
    protected const NAME = 'WaitList';

    protected function extract_row_data(array $entry): array
    {
        $fc = $this->session->fields;
        $info = $this->extract_household_lesson($entry, $fc);
        if ($info['label'] === '' || !$this->is_waitlist_label($info['label'])) {
            return [];
        }

        $member = $this->extract_member_name($entry, $fc);
        $discipline = $this->extract_discipline($entry, $fc);

        $rows = [];
        foreach ($this->iterate_students($entry, $fc) as $student) {
            $rows[] = (object) [
                'lesson_select' => $info['select'],
                'lesson_label'  => $info['label'],
                'sport'         => $info['sport'],
                'duration'      => $info['duration'],
                'discipline'    => $discipline,
                'member_name'   => $member,
                'student_name'  => $student['name'],
                'age_range'     => $student['age_range'],
                'student_age'   => $student['student_age'],
                'ability_level' => $student['ability_level'],
            ];
        }
        return $rows;
    }

    protected function process_rows(array $rows): array
    {
        usort($rows, function ($a, $b) {
            return [$a->lesson_label, $a->member_name, $a->student_name]
                <=> [$b->lesson_label, $b->member_name, $b->student_name];
        });
        return $rows;
    }
}
