<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

use skibacs\coaching\core\GravityReport;

/**
 * LessonReportBase
 *
 * Helpers shared by every private-lesson report.
 *
 * Schema reminders:
 *   - Lesson selection is HOUSEHOLD-level. Page 1 has Discipline + four
 *     mutually-exclusive selects (priv_ski, priv_sb, multi_ski, multi_sb)
 *     and only the one matching Discipline + duration is populated.
 *   - Per-student fields use the SHORT_NAMES convention: bare for student 1
 *     (`student_name`, `age_range`, ...) and `_2`/`_3`/`_4`/`_5` suffixes
 *     for students 2-5 (driven by num_students).
 *   - Pricing now lives in the form; reports do not consult any PHP-side
 *     pricing array.
 */
abstract class LessonReportBase extends GravityReport
{
    public const LESSON_SELECTS = ['priv_ski', 'priv_sb', 'multi_ski', 'multi_sb'];

    protected $rendering_time_slots = false;

    public function render($start_date, $end_date): void
    {
        $show_time_slots = in_array($this->get_report_key(), [
            'signup_report', 'class_report', 'ability_summary_report', 'age_summary_report',
        ], true);
        $this->rendering_time_slots = $show_time_slots;
        try {
            $data = $this->get_data($start_date, $end_date);
        } finally {
            $this->rendering_time_slots = false;
        }
        $time_slots = [];
        if ($show_time_slots) {
            foreach ($data as &$row) {
                $row = (array) $row;
                $time_slots[] = $row['_report_time_slot']
                    ?? $this->lesson_time_slot($row['lesson_select'] ?? '', $row['lesson_label'] ?? '');
                unset($row['_report_time_slot']);
            }
            unset($row);
        }
        [$headers, $rows] = $this->build_table($data);
        $title = $this->meta['title'];
        $empty_message = $this->meta['empty_message'] ?? __('No data available.', 'default');
        $email = false;
        $query = ['page' => $this->meta['slug'], 'view' => $this->get_report_key()];
        if ($start_date !== null && $end_date !== null) {
            $query['start_date'] = $start_date;
            $query['end_date'] = $end_date;
        }
        $refresh_url = add_query_arg($query, admin_url('admin.php'));
        include PL_PLUGIN_DIR . 'build/scoped/template/report-table.php';
        if ($show_time_slots) {
            echo '<div id="pl-report-time-slots" hidden data-slots="' .
                esc_attr(wp_json_encode($time_slots)) . '"></div>';
        }
    }

    protected function lesson_time_slot(string $select, string $label): string
    {
        $lesson = LessonCatalog::get_instance()->find_by_label($select, $label);
        return $lesson['time_slot'] ?? '';
    }

    /** Discipline label (e.g. "Alpine Skiing"). */
    protected function extract_discipline(array $entry, $fc): string
    {
        if (!$fc->has('discipline')) {
            return '';
        }
        return $this->get_entry_value($entry, $fc->fid('discipline'));
    }

    /**
     * Returns the household-level lesson info:
     *   ['select' => 'priv_ski'|'priv_sb'|'multi_ski'|'multi_sb'|'',
     *    'label'  => '<lesson choice text>'|'',
     *    'duration' => 'single-day'|'multi-day'|'',
     *    'sport'    => 'ski'|'snowboard'|'']
     */
    protected function extract_household_lesson(array $entry, $fc): array
    {
        foreach (self::LESSON_SELECTS as $sn) {
            if (!$fc->has($sn)) {
                continue;
            }
            $raw = $this->get_entry_value($entry, $fc->fid($sn));
            if ($raw === '') {
                continue;
            }
            $label = trim(explode('|', $raw, 2)[0]);
            if ($label === '') {
                continue;
            }
            return [
                'select'   => $sn,
                'label'    => $label,
                'duration' => strpos($sn, 'multi_') === 0 ? 'multi-day' : 'single-day',
                'sport'    => substr($sn, -3) === '_sb' ? 'snowboard' : 'ski',
            ];
        }
        return ['select' => '', 'label' => '', 'duration' => '', 'sport' => ''];
    }

    protected function extract_member_name(array $entry, $fc): string
    {
        if (!$fc->has('member_name')) {
            return '';
        }
        $fid = $fc->fid('member_name');
        $first = trim((string) ($entry["{$fid}.3"] ?? ''));
        $last = trim((string) ($entry["{$fid}.6"] ?? ''));
        $combined = trim("$first $last");
        if ($combined === '' && isset($entry[(string) $fid])) {
            $combined = trim((string) $entry[(string) $fid]);
        }
        return $combined;
    }

    protected function extract_contact_phone(array $entry, $fc): string
    {
        if (!$fc->has('contact_phone')) {
            return '';
        }
        return $this->get_entry_value($entry, $fc->fid('contact_phone'));
    }

    protected function extract_num_students(array $entry, $fc): int
    {
        if (!$fc->has('num_students')) {
            return 0;
        }
        $val = $entry[(string) $fc->fid('num_students')] ?? 0;
        return max(0, (int) $val);
    }

    /**
     * Yields one row per active student:
     *   ['index', 'name', 'age_range', 'student_age', 'birth_date',
     *    'ability_level', 'leveling']
     */
    protected function iterate_students(array $entry, $fc): array
    {
        $rows = [];
        $session = $this->session;
        $n = $this->extract_num_students($entry, $fc);

        for ($i = 1; $i <= $n; $i++) {
            $name_sn = $session->get_indexed_short_name($i, 'student_name');
            $age_range_sn = $session->get_indexed_short_name($i, 'age_range');
            $age_sn = $session->get_indexed_short_name($i, 'student_age');
            $birth_sn = $session->get_indexed_short_name($i, 'birth_date');
            $ability_sn = $session->get_indexed_short_name($i, 'ability_level');
            $leveling_sn = $session->get_indexed_short_name($i, 'leveling');

            $name_field = $fc->by_short_name($name_sn);
            $name = '';
            if ($name_field) {
                $nfid = $name_field->field_id;
                $first = trim((string) ($entry["{$nfid}.3"] ?? ''));
                $last = trim((string) ($entry["{$nfid}.6"] ?? ''));
                $name = trim("$first $last");
            }

            $age_range = $fc->has($age_range_sn) ? $this->get_entry_value($entry, $fc->fid($age_range_sn)) : '';
            $student_age = $fc->has($age_sn) ? $this->get_entry_value($entry, $fc->fid($age_sn)) : '';
            $birth_date = $fc->has($birth_sn) ? $this->get_entry_value($entry, $fc->fid($birth_sn)) : '';
            $ability_level = $fc->has($ability_sn) ? $this->get_entry_value($entry, $fc->fid($ability_sn)) : '';
            $leveling = $fc->has($leveling_sn) ? $this->get_entry_value($entry, $fc->fid($leveling_sn)) : '';

            // Skip empty student rows (page activated but unfilled)
            if ($name === '' && $age_range === '' && $ability_level === '') {
                continue;
            }

            $rows[] = [
                'index'         => $i,
                'name'          => $name,
                'age_range'     => $age_range,
                'student_age'   => $student_age,
                'birth_date'    => $birth_date,
                'ability_level' => $ability_level,
                'leveling'      => $leveling,
            ];
        }

        return $rows;
    }

    protected function get_entry_value(array $entry, ?int $field_id): string
    {
        if (!$field_id) {
            return '';
        }
        $val = $entry[(string) $field_id] ?? '';
        if (is_array($val)) {
            return implode(', ', array_filter($val));
        }
        return trim((string) $val);
    }

    /**
     * Returns true when the household lesson label looks like a waitlist
     * choice. Used by reports that filter out (or only include) waitlists.
     */
    protected function is_waitlist_label(string $label): bool
    {
        return $label !== '' && stripos($label, 'waitlist') !== false;
    }
}
