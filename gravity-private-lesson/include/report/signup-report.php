<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * SignupReport
 *
 * One row per active signup, grouped by lesson kind and sorted by lesson date.
 */
class SignupReport extends LessonReportBase
{
    protected const NAME = 'Signup Report';

    protected function extract_row_data(array $entry): array
    {
        $fc = $this->session->fields;
        $info = $this->extract_household_lesson($entry, $fc);
        if ($info['label'] === '' || $this->is_waitlist_label($info['label'])) {
            return [];
        }

        $group = strpos($info['select'], 'multi_') === 0 ? 'Household' : 'Private';
        if ($group !== 'Household' && $group !== 'Private') {
            return [];
        }

        $row = [
            'lesson_group' => $group,
            'lesson_date_time' => $info['label'],
            'member_name' => $this->extract_member_name($entry, $fc),
            'contact_phone' => $this->extract_contact_phone($entry, $fc),
            'recorded_student_count' => $this->extract_num_students($entry, $fc),
        ];
        if ($this->rendering_time_slots) {
            $row['_report_time_slot'] = $this->lesson_time_slot($info['select'], $info['label']);
        }

        for ($i = 1; $i <= 5; $i++) {
            $student = $this->extract_filled_student($entry, $fc, $i);
            $row["student_{$i}_name"] = $student['name'];
            $row["student_{$i}_age"] = $student['student_age'] !== ''
                ? $student['student_age']
                : $student['age_range'];
            $row["student_{$i}_ability"] = $student['ability_level'];
        }

        $row['_sort_timestamp'] = $this->lesson_sort_timestamp($info['label']);
        return [(object) $row];
    }

    protected function extract_filled_student(array $entry, $fc, int $index): array
    {
        $session = $this->session;
        $name_sn = $session->get_indexed_short_name($index, 'student_name');
        $age_range_sn = $session->get_indexed_short_name($index, 'age_range');
        $age_sn = $session->get_indexed_short_name($index, 'student_age');
        $ability_sn = $session->get_indexed_short_name($index, 'ability_level');

        $name = '';
        $name_field = $fc->by_short_name($name_sn);
        if ($name_field) {
            $fid = $name_field->field_id;
            $first = trim((string) ($entry["{$fid}.3"] ?? ''));
            $last = trim((string) ($entry["{$fid}.6"] ?? ''));
            $name = trim("$first $last");
        }

        $age_range = $fc->has($age_range_sn) ? $this->get_entry_value($entry, $fc->fid($age_range_sn)) : '';
        $student_age = $fc->has($age_sn) ? $this->get_entry_value($entry, $fc->fid($age_sn)) : '';
        $ability_level = $fc->has($ability_sn) ? $this->get_entry_value($entry, $fc->fid($ability_sn)) : '';

        return [
            'name' => $name,
            'age_range' => $age_range,
            'student_age' => $student_age,
            'ability_level' => $ability_level,
        ];
    }

    protected function lesson_sort_timestamp(string $label): int
    {
        if (!preg_match(
            '/\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun)\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+(\d{1,2})\b/i',
            $label,
            $matches
        )) {
            return 0;
        }
        $timestamp = strtotime($matches[2] . ' ' . $matches[3] . ' 2000');
        return $timestamp === false ? 0 : $timestamp;
    }

    protected function process_rows(array $rows): array
    {
        usort($rows, function ($a, $b) {
            $group_order = ['Private' => 0, 'Household' => 1];
            $group_compare = $group_order[$a->lesson_group] <=> $group_order[$b->lesson_group];
            if ($group_compare !== 0) {
                return $group_compare;
            }

            $a_missing = $a->_sort_timestamp === 0;
            $b_missing = $b->_sort_timestamp === 0;
            if ($a_missing !== $b_missing) {
                return $a_missing ? 1 : -1;
            }
            if ($a->_sort_timestamp !== $b->_sort_timestamp) {
                return $a->_sort_timestamp <=> $b->_sort_timestamp;
            }
            return strcmp($a->lesson_date_time, $b->lesson_date_time);
        });

        foreach ($rows as $row) {
            unset($row->_sort_timestamp);
        }
        return $rows;
    }
}
