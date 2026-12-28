<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) {
    exit;
}

require_once LR_PLUGIN_DIR . 'include/report/lesson-base-report.php';

use skibacs\core\FieldMetaCollection;

/**
 * AbilitySummaryReport
 * Summarizes student counts per lesson and ability level.
 */
class AbilitySummaryReport extends ClassReportBase
{
    protected const NAME = 'Ability Summary Report';

    /**
     * Cached GF fields collection
     * @var ?FieldMetaCollection
     */
    protected ?FieldMetaCollection $field_meta = null;

    /**
     * Optional filter (?time_slot=Friday Night or POST time_slot)
     * normalized to lowercase trimmed
     * @var string
     */
    protected string $filter_time_slot = '';

    /**
     * Called once before GravityReport starts fetching entries.
     */
    protected function initialize_extraction(): void
    {
        $this->field_meta = $this->session->fields;

        // Optional filter (?time_slot=Friday Night) or POST
        $filter = '';
        if (!empty($_GET['time_slot'])) {
            $filter = sanitize_text_field($_GET['time_slot']);
        } elseif (!empty($_POST['time_slot'])) {
            $filter = sanitize_text_field($_POST['time_slot']);
        }

        $this->filter_time_slot = $filter !== ''
            ? strtolower(trim($filter))
            : '';
    }

    /**
     * Called for each GF entry.
     * Returns an array of per-student "raw" rows for this entry.
     * These rows will later be aggregated in process_rows().
     */
    protected function extract_row_data(array $entry): array
    {
        $session = $this->session;
        $meta    = $this->field_meta;

        $rows = [];

        $num_people = intval($entry[$meta->fid('num_people')] ?? 0);

        for ($i = 1; $i <= $num_people; $i++) {
            $ability_sn      = $session->get_indexed_short_name($i, 'ability_level');
            $lesson_group_sn = $session->get_indexed_short_name($i, 'lesson_group');
            $adult_sn        = $session->get_indexed_short_name($i, 'adult_group_lesson');
            $youth_sn        = $session->get_indexed_short_name($i, 'youth_group_lesson');
            $jet_sn          = $session->get_indexed_short_name($i, 'jetsters_group_lesson');
            $override_sn     = $session->get_indexed_short_name($i, 'group_lesson_admin_override');

            $lesson_group = $entry[$meta->fid($lesson_group_sn)] ?? '';
            $adult_lesson = $entry[$meta->fid($adult_sn)] ?? '';
            $youth_lesson = $entry[$meta->fid($youth_sn)] ?? '';
            $jet_lesson   = $entry[$meta->fid($jet_sn)] ?? '';
            $override     = trim($entry[$meta->fid($override_sn)] ?? '');
            $ability      = (int)($entry[$meta->fid($ability_sn)] ?? 0);

            // Resolve lesson key
            $lesson_key = '';
            if (!empty($override)) {
                if (stripos($override, 'Adult - ') === 0) {
                    $lesson_group = 'Adult Group';
                    $lesson_key   = substr($override, 8);
                } elseif (stripos($override, 'Youth - ') === 0) {
                    $lesson_group = 'Youth Group';
                    $lesson_key   = substr($override, 8);
                } elseif (stripos($override, 'Jetsters - ') === 0) {
                    $lesson_group = 'Jetsters Group';
                    $lesson_key   = substr($override, 10);
                } else {
                    $lesson_key = $override;
                }
            } else {
                if (stripos($lesson_group, 'Adult') !== false) {
                    $lesson_key = $adult_lesson;
                } elseif (stripos($lesson_group, 'Youth') !== false) {
                    $lesson_key = $youth_lesson;
                } elseif (stripos($lesson_group, 'Jetster') !== false) {
                    $lesson_key = $jet_lesson;
                }
            }

            if ($lesson_key === '') {
                continue;
            }

            // Strip price part if formatted as "Lesson | $245"
            if (strpos($lesson_key, '|') !== false) {
                [$lesson_key] = array_map('trim', explode('|', $lesson_key, 2));
            }

            // Resolve label and slot
            $lesson_label = $this->resolve_lesson_label($lesson_group, $lesson_key);
            $time_slot    = $this->find_time_slot($lesson_group, $lesson_key);
            $sport_type   = $this->detect_sport($lesson_key);

            // Apply optional time_slot filter
            if (!empty($this->filter_time_slot) && strtolower($time_slot) !== $this->filter_time_slot) {
                continue;
            }

            // Raw row; aggregation happens in process_rows()
            $rows[] = (object)[
                'lesson_group'  => $lesson_group,
                'lesson_name'   => $lesson_label,
                'time_slot'     => $time_slot,
                'sport_type'    => $sport_type,
                'ability_level' => $ability,
            ];
        }

        return $rows;
    }

    /**
     * Called once after all entries are processed.
     * Aggregates by (lesson_group, lesson_name) and ability, then sorts.
     */
    protected function process_rows(array $rows): array
    {
        $summary = [];

        // Aggregate counts
        foreach ($rows as $row) {
            if (!$row) {
                continue;
            }

            $lesson_group = $row->lesson_group;
            $lesson_name  = $row->lesson_name;
            $time_slot    = $row->time_slot;
            $sport_type   = $row->sport_type;
            $ability      = (int)$row->ability_level;

            $key = "{$lesson_group}|{$lesson_name}";

            if (!isset($summary[$key])) {
                $summary[$key] = [
                    'lesson_group' => $lesson_group,
                    'lesson_name'  => $lesson_name,
                    'time_slot'    => $time_slot,
                    'sport_type'   => $sport_type,
                    'abilities'    => [],
                ];
            }

            if (!isset($summary[$key]['abilities'][$ability])) {
                $summary[$key]['abilities'][$ability] = 0;
            }

            $summary[$key]['abilities'][$ability]++;
        }

        // Flatten summary
        $out = [];
        foreach ($summary as $rec) {
            ksort($rec['abilities'], SORT_NUMERIC);
            foreach ($rec['abilities'] as $ability => $count) {
                $out[] = (object)[
                    'time_slot'     => $rec['time_slot'],
                    'sport_type'    => $rec['sport_type'],
                    'lesson_group'  => $rec['lesson_group'],
                    'lesson_name'   => $rec['lesson_name'],
                    'ability_level' => $ability,
                    'student_count' => $count,
                ];
            }
        }

        // Sort exactly like before
        usort($out, function ($a, $b) {
            $order_day   = ['monday'=>1,'tuesday'=>2,'wednesday'=>3,'thursday'=>4,'friday'=>5,'saturday'=>6,'sunday'=>7];
            $order_time  = ['morning'=>1,'afternoon'=>2,'night'=>3];
            $order_group = ['adult group'=>1,'youth group'=>2,'jetsters group'=>3];

            $parse_slot = function ($slot) use ($order_day, $order_time) {
                $slot = strtolower(trim($slot));
                $parts = preg_split('/\s+/', $slot);
                $d = $order_day[$parts[0] ?? ''] ?? 99;
                $t = $order_time[$parts[1] ?? ''] ?? 99;
                return [$d, $t];
            };

            [$a_day, $a_time] = $parse_slot($a->time_slot);
            [$b_day, $b_time] = $parse_slot($b->time_slot);

            if ($a_day !== $b_day) return $a_day <=> $b_day;
            if ($a_time !== $b_time) return $a_time <=> $b_time;

            $sport_cmp = strcasecmp($a->sport_type, $b->sport_type);
            if ($sport_cmp !== 0) return $sport_cmp;

            $a_g = $order_group[strtolower($a->lesson_group)] ?? 99;
            $b_g = $order_group[strtolower($b->lesson_group)] ?? 99;
            if ($a_g !== $b_g) return $a_g <=> $b_g;

            $lesson_cmp = strcasecmp($a->lesson_name, $b->lesson_name);
            if ($lesson_cmp !== 0) return $lesson_cmp;

            return $a->ability_level <=> $b->ability_level;
        });

        return $out;
    }
}
