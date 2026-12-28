<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) {
    exit;
}

require_once LR_PLUGIN_DIR . 'include/report/lesson-base-report.php';

use skibacs\core\FieldMetaCollection;

/**
 * ClassReport
 * Generates a per-student class listing report.
 */
class ClassReport extends ClassReportBase
{
    protected const NAME = 'Class Report';

    /**
     * Cached GF fields collection
     * @var ?FieldMetaCollection
     */
    protected ?FieldMetaCollection $field_meta = null;

    /**
     * Optional time_slot filter (normalized to lowercase, trimmed).
     * Example: "friday night"
     *
     * @var string
     */
    protected string $filter_time_slot = '';

    /**
     * Called once before GravityReport starts fetching entries.
     */
    protected function initialize_extraction(): void
    {
        $this->field_meta = $this->session->fields;

        // Optional time_slot filter (?time_slot=Friday Night)
        $this->filter_time_slot = isset($_GET['time_slot'])
            ? strtolower(trim((string) $_GET['time_slot']))
            : '';
    }

    /**
     * Called for each GF entry.
     * Returns an array of per-student row objects for this entry.
     */
    protected function extract_row_data(array $entry): array
    {
        $session = $this->session;
        $meta    = $this->field_meta;

        $rows = [];

        // Registration-level fields
        $member_fid   = $meta->fid('member_name');
        $member_first = trim($entry["{$member_fid}.3"] ?? '');
        $member_last  = trim($entry["{$member_fid}.6"] ?? '');
        $member_name  = trim("{$member_first} {$member_last}");

        $email          = $entry[$meta->fid('email')] ?? '';
        $contact_phone  = $entry[$meta->fid('contact_phone')] ?? '';
        $day_phone      = $entry[$meta->fid('lesson_phone')] ?? '';
        $referred_by    = $entry[$meta->fid('referred_by')] ?? '';
        $comment        = $entry[$meta->fid('comments')] ?? '';
        $payment_amt    = $entry['payment_amount'] ?? '';
        $payment_status = $entry['payment_status'] ?? '';
        $payment_date   = $entry['payment_date'] ?? '';
        $num_people     = intval($entry[$meta->fid('num_people')] ?? 0);

        // Iterate through each student
        for ($i = 1; $i <= $num_people; $i++) {
            $student_sn  = $session->get_indexed_short_name($i, 'student_name');
            $ability_sn  = $session->get_indexed_short_name($i, 'ability_level');
            $lesson_group_sn          = $session->get_indexed_short_name($i, 'lesson_group');
            $group_lesson_admin_override_sn = $session->get_indexed_short_name($i, 'group_lesson_admin_override');
            $adult_group_lesson_sn    = $session->get_indexed_short_name($i, 'adult_group_lesson');
            $youth_group_lesson_sn    = $session->get_indexed_short_name($i, 'youth_group_lesson');
            $jetsters_group_lesson_sn = $session->get_indexed_short_name($i, 'jetsters_group_lesson');
            $age_group_sn = $session->get_indexed_short_name($i, 'age_group');
            $student_age_sn = $session->get_indexed_short_name($i, 'student_age');

            $student_fid = $meta->fid($student_sn) ?: null;
            if (!$student_fid) {
                continue;
            }

            $student_first = trim($entry["{$student_fid}.3"] ?? '');
            $student_last  = trim($entry["{$student_fid}.6"] ?? '');
            $student_name  = trim("{$student_first} {$student_last}");
            if (empty($student_name)) {
                continue;
            }

            $lesson_group = $entry[$meta->fid($lesson_group_sn)] ?? '';
            $adult_lesson = $entry[$meta->fid($adult_group_lesson_sn)] ?? '';
            $youth_lesson = $entry[$meta->fid($youth_group_lesson_sn)] ?? '';
            $jet_lesson   = $entry[$meta->fid($jetsters_group_lesson_sn)] ?? '';
            $override     = trim($entry[$meta->fid($group_lesson_admin_override_sn)] ?? '');
            $ability      = (int)($entry[$meta->fid($ability_sn)] ?? 0);
            $age_group   = $entry[$meta->fid($age_group_sn)] ?? '';
            $student_age = $entry[$meta->fid($student_age_sn)] ?? '';

            // Always normalize adult age group
            if (stripos((string)$age_group, '18 years and older') !== false) {
                $student_age = '18+';
            }

            // Determine correct lesson key and group
            $lesson_key = '';
            $overridden = '';
            if (!empty($override)) {
                $overridden = 'Yes';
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

            // Extract price (if formatted as "Lesson | $245")
            $price = '';
            if (strpos($lesson_key, '|') !== false) {
                [$lesson_key, $price] = array_map('trim', explode('|', $lesson_key, 2));
            }

            // Resolve the display label from pricing
            $lesson_label = $this->resolve_lesson_label($lesson_group, $lesson_key);

            // Derived info
            $time_slot  = $this->find_time_slot($lesson_group, $lesson_key);
            $sport_type = $this->detect_sport($lesson_key);

            // Apply optional filter
            if (!empty($this->filter_time_slot)) {
                $normalized = strtolower(trim($time_slot));
                if ($normalized !== $this->filter_time_slot) {
                    continue;
                }
            }

            $rows[] = (object)[
                'time_slot'      => $time_slot,
                'sport_type'     => $sport_type,
                'lesson_group'   => $lesson_group,
                'lesson_name'    => $lesson_label,
                'overridden'     => $overridden,
                'student_name'   => $student_name,
                'student_age'    => $student_age,
                'ability_level'  => $ability,
                'day_phone'      => $day_phone,
                'comment'        => $comment,
                'member_name'    => $member_name,
                'email'          => $email,
                'contact_phone'  => $contact_phone,
                'referred_by'    => $referred_by,
                'price'          => $price,
                'payment_date'   => $payment_date,
            ];
        }

        return $rows;
    }

    /**
     * Called once after all entries are processed.
     * Here we sort rows: time_slot → sport → group → lesson → ability → member.
     */
    protected function process_rows(array $rows): array
    {
        usort($rows, function ($a, $b) {
            $order_day  = ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7];
            $order_time = ['morning' => 1, 'afternoon' => 2, 'night' => 3];
            $order_group = ['adult group' => 1, 'youth group' => 2, 'jetsters group' => 3];

            $parse_slot = function ($slot) use ($order_day, $order_time) {
                $slot = strtolower(trim($slot));
                $parts = preg_split('/\s+/', $slot);
                $day_val  = $order_day[$parts[0] ?? ''] ?? 99;
                $time_val = $order_time[$parts[1] ?? ''] ?? 99;
                return [$day_val, $time_val];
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

            $ability_cmp = $a->ability_level <=> $b->ability_level;
            if ($ability_cmp !== 0) return $ability_cmp;

            return strcasecmp($a->member_name, $b->member_name);
        });

        return $rows;
    }
}
