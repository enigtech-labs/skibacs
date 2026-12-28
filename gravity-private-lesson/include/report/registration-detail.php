<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LessonDetailReport
 *
 * One row per student. Shows household-level lesson info + per-student
 * profile fields (name, age, ability).
 */
class LessonDetailReport extends LessonReportBase
{
    protected const NAME = 'Registration Detail';

    protected function extract_row_data(array $entry): array
    {
        $fc = $this->session->fields;
        $info = $this->extract_household_lesson($entry, $fc);
        $member = $this->extract_member_name($entry, $fc);
        $discipline = $this->extract_discipline($entry, $fc);

        $rows = [];
        foreach ($this->iterate_students($entry, $fc) as $student) {
            $rows[] = (object) [
                'entry_id'      => (int) ($entry['id'] ?? 0),
                'member_name'   => $member,
                'discipline'    => $discipline,
                'lesson_select' => $info['select'],
                'duration'      => $info['duration'],
                'sport'         => $info['sport'],
                'lesson_label'  => $info['label'],
                'student_index' => $student['index'],
                'student_name'  => $student['name'],
                'age_range'     => $student['age_range'],
                'student_age'   => $student['student_age'],
                'birth_date'    => $student['birth_date'],
                'ability_level' => $student['ability_level'],
                'leveling'      => $student['leveling'],
            ];
        }
        return $rows;
    }

    protected function process_rows(array $rows): array
    {
        usort($rows, function ($a, $b) {
            return [$a->lesson_label, $a->member_name, $a->student_index]
                <=> [$b->lesson_label, $b->member_name, $b->student_index];
        });
        return $rows;
    }
}
