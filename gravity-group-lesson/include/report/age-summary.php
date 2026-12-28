<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) {
    exit;
}

require_once LR_PLUGIN_DIR . 'include/report/lesson-base-report.php';

use skibacs\core\FieldMetaCollection;

/**
 * AgeSummaryReport
 * Summarizes student counts per lesson, ability, and age.
 */
class AgeSummaryReport extends ClassReportBase
{
    protected const NAME = 'Age Summary Report';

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
            // Short names
            $lesson_group_sn = $session->get_indexed_short_name($i, 'lesson_group');
            $adult_sn        = $session->get_indexed_short_name($i, 'adult_group_lesson');
            $youth_sn        = $session->get_indexed_short_name($i, 'youth_group_lesson');
            $jet_sn          = $session->get_indexed_short_name($i, 'jetsters_group_lesson');
            $override_sn     = $session->get_indexed_short_name($i, 'group_lesson_admin_override');
            $ability_sn      = $session->get_indexed_short_name($i, 'ability_level');

            // Age fields
            $age_group_sn   = $session->get_indexed_short_name($i, 'age_group');
            $student_age_sn = $session->get_indexed_short_name($i, 'student_age');

            // Values
            $lesson_group = $entry[$meta->fid($lesson_group_sn)] ?? '';
            $adult_lesson = $entry[$meta->fid($adult_sn)] ?? '';
            $youth_lesson = $entry[$meta->fid($youth_sn)] ?? '';
            $jet_lesson   = $entry[$meta->fid($jet_sn)] ?? '';
            $override     = trim($entry[$meta->fid($override_sn)] ?? '');
            $ability      = (int)($entry[$meta->fid($ability_sn)] ?? 0);

            // Age = age_group, unless age_group == "17 years or younger" → student_age (if present)
            $age_group_val   = $entry[$meta->fid($age_group_sn)] ?? '';
            $student_age_val = $entry[$meta->fid($student_age_sn)] ?? '';
            $age_key = $age_group_val;
            if (!empty($age_group_val) && strcasecmp(trim($age_group_val), '17 years or younger') === 0) {
                $age_key = ($student_age_val !== '' ? $student_age_val : $age_group_val);
            }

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

            if (strpos($lesson_key, '|') !== false) {
                [$lesson_key] = array_map('trim', explode('|', $lesson_key, 2));
            }

            // Resolve label and slot
            $lesson_label = $this->resolve_lesson_label($lesson_group, $lesson_key);
            $time_slot    = $this->find_time_slot($lesson_group, $lesson_key);
            $sport_type   = $this->detect_sport($lesson_key);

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
                'age'           => $age_key,
            ];
        }

        return $rows;
    }

    /**
     * Called once after all entries are processed.
     * Aggregates by (lesson_group, lesson_name, time_slot, sport_type, ability_level, age),
     * then sorts.
     */
    protected function process_rows(array $rows): array
    {
        $summary = [];

        // Aggregate counts
        foreach ($rows as $row) {
            if (!$row) {
                continue;
            }

            $lesson_group  = $row->lesson_group;
            $lesson_name   = $row->lesson_name;
            $time_slot     = $row->time_slot;
            $sport_type    = $row->sport_type;
            $ability       = (int)$row->ability_level;
            $age_key       = $row->age;

            // group by lesson_group, lesson_name, time_slot, sport_type, ability_level
            $key = implode('|', [
                $lesson_group,
                $lesson_name,
                $time_slot,
                $sport_type,
                $ability,
            ]);

            if (!isset($summary[$key])) {
                $summary[$key] = [
                    'lesson_group'  => $lesson_group,
                    'lesson_name'   => $lesson_name,
                    'time_slot'     => $time_slot,
                    'sport_type'    => $sport_type,
                    'ability_level' => $ability,
                    'ages'          => [],
                ];
            }

            if (!isset($summary[$key]['ages'][$age_key])) {
                $summary[$key]['ages'][$age_key] = 0;
            }

            $summary[$key]['ages'][$age_key]++;
        }

        // Helper to classify age for sorting
        $classify_age = function ($val) {
            // Type 0: special non-numeric ("17 years or younger")
            if (is_string($val) && strcasecmp(trim($val), '17 years or younger') === 0) {
                return 0;
            }
            // Type 1: numeric ages
            if (is_numeric($val)) {
                return 1;
            }
            // Type 2: other string labels
            return 2;
        };

        // Flatten summary into rows
        $out = [];

        foreach ($summary as $rec) {
            $ages = $rec['ages'];

            // Sort age buckets:
            //  type 0 ("17 years or younger"),
            //  then numeric DESC,
            //  then other strings A→Z
            uksort($ages, function ($a, $b) use ($classify_age) {
                $ta = $classify_age($a);
                $tb = $classify_age($b);

                if ($ta !== $tb) {
                    return $ta <=> $tb;
                }

                // Same type
                if ($ta === 1) { // numeric → descending
                    return (float)$b <=> (float)$a;
                }

                // strings (type 0 or 2) alphabetical
                return strcasecmp((string)$a, (string)$b);
            });

            foreach ($ages as $age => $count) {
                $out[] = (object)[
                    'time_slot'     => $rec['time_slot'],
                    'sport_type'    => $rec['sport_type'],
                    'lesson_group'  => $rec['lesson_group'],
                    'lesson_name'   => $rec['lesson_name'],
                    'ability_level' => $rec['ability_level'],
                    'age'           => $age,
                    'student_count' => $count,
                ];
            }
        }

        // Sort rows overall:
        // time_slot → sport_type → lesson_group → lesson_name → ability_level → age
        usort($out, function ($a, $b) use ($classify_age) {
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

            // ability_level next
            if ($a->ability_level !== $b->ability_level) {
                return $a->ability_level <=> $b->ability_level;
            }

            // Age comparison with same classification:
            // type 0 special, then numeric DESC, then other strings A→Z
            $ta = $classify_age($a->age);
            $tb = $classify_age($b->age);

            if ($ta !== $tb) {
                return $ta <=> $tb;
            }

            if ($ta === 1) { // numeric → descending
                return (float)$b->age <=> (float)$a->age;
            }

            return strcasecmp((string)$a->age, (string)$b->age);
        });

        return $out;
    }
}
