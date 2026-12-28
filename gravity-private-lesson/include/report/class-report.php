<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * ClassReport
 *
 * Like LessonDetailReport but excludes waitlist rows so coaches see only
 * confirmed attendees. Sorted by lesson then student name.
 */
class ClassReport extends LessonReportBase
{
    protected const NAME = 'Class Report';

    protected function extract_row_data(array $entry): array
    {
        $fc = $this->session->fields;
        $info = $this->extract_household_lesson($entry, $fc);
        if ($info['label'] === '' || $this->is_waitlist_label($info['label'])) {
            return [];
        }

        $member = $this->extract_member_name($entry, $fc);
        $discipline = $this->extract_discipline($entry, $fc);

        $rows = [];
        foreach ($this->iterate_students($entry, $fc) as $student) {
            $rows[] = (object) [
                'lesson_select' => $info['select'],
                'lesson_label'  => $info['label'],
                'duration'      => $info['duration'],
                'sport'         => $info['sport'],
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
            return [$a->lesson_label, $a->student_name] <=> [$b->lesson_label, $b->student_name];
        });
        return $rows;
    }
}
