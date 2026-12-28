<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) exit;

require_once LR_PLUGIN_DIR . 'include/report/lesson-base-report.php';

use skibacs\core\FieldMetaCollection;

/**
 * LessonDetailReport
 * Detailed per-student listing report.
 */
class LessonDetailReport extends LessonReportBase
{
    protected const NAME = 'Lesson Detail (Per Student)';

    /**
     * Cached GF fields collection
     * @var ?FieldMetaCollection
     */
    protected ?FieldMetaCollection $field_meta = null;

    /**
     * Called once before GravityReport starts fetching entries.
     */
    protected function initialize_extraction(): void
    {
        $this->field_meta = $this->session->fields;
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

        // ---------- Registration-level ----------
        $date_created     = date('Y-m-d H:i', strtotime($entry['date_created'] ?? ''));
        $entry_id         = intval($entry['id'] ?? 0);
        $num_people       = intval($entry[$meta->fid('num_people')] ?? 1);
        $membership_type  = $this->get_entry_value($entry, $meta->fid('membership_type') ?: null);
        $email            = $this->get_entry_value($entry, $meta->fid('email') ?: null);
        $contact_phone    = $this->get_entry_value($entry, $meta->fid('contact_phone') ?: null);
        $referred_by      = $this->get_entry_value($entry, $meta->fid('referred_by') ?: null);
        $coupon           = $this->get_entry_value($entry, $meta->fid('coupon') ?: null);
        $total            = $this->get_entry_value($entry, $meta->fid('total') ?: null);
        $total_fmt        = is_numeric($total) ? sprintf('$%.2f', $total) : $total;
        $payment_status   = $entry['payment_status'] ?? '';
        $payment_date     = $entry['payment_date'] ?? '';
        $payment_date_fmt = $payment_date ? date('Y-m-d H:i', strtotime($payment_date)) : '';


        // Member name
        $member_fid  = $meta->fid('member_name');
        $first_name  = trim($entry["{$member_fid}.3"] ?? '');
        $last_name   = trim($entry["{$member_fid}.6"] ?? '');
        $member_name = trim("{$first_name} {$last_name}");

        // ---------- Per-student expansion ----------
        for ($i = 1; $i <= $num_people; $i++) {
            $lesson_group_sn = $session->get_indexed_short_name($i, 'lesson_group');
            $adult_sn        = $session->get_indexed_short_name($i, 'adult_group_lesson');
            $youth_sn        = $session->get_indexed_short_name($i, 'youth_group_lesson');
            $jet_sn          = $session->get_indexed_short_name($i, 'jetsters_group_lesson');
            $override_sn     = $session->get_indexed_short_name($i, 'group_lesson_admin_override');
            $student_sn      = $session->get_indexed_short_name($i, 'student_name');
            $ability_sn      = $session->get_indexed_short_name($i, 'ability_level');

            $lesson_group = $entry[$meta->fid($lesson_group_sn)] ?? '';
            $adult_lesson = $entry[$meta->fid($adult_sn)] ?? '';
            $youth_lesson = $entry[$meta->fid($youth_sn)] ?? '';
            $jet_lesson   = $entry[$meta->fid($jet_sn)] ?? '';
            $override     = trim($entry[$meta->fid($override_sn)] ?? '');

            // ---------- Capture ORIGINAL selection (before override) ----------
            $orig_lesson_group = $lesson_group;
            $orig_lesson_key   = '';

            if (stripos($orig_lesson_group, 'Adult') !== false) {
                $orig_lesson_key = $adult_lesson;
            } elseif (stripos($orig_lesson_group, 'Youth') !== false) {
                $orig_lesson_key = $youth_lesson;
            } elseif (stripos($orig_lesson_group, 'Jetster') !== false) {
                $orig_lesson_key = $jet_lesson;
            }

            // Extract original price (if any) but keep lesson_key clean for label lookup
            $orig_price = '';
            if ($orig_lesson_key && strpos($orig_lesson_key, '|') !== false) {
                [$orig_lesson_key, $orig_price] = array_map('trim', explode('|', $orig_lesson_key, 2));
            }

            // Resolve original label + timeslot
            $orig_lesson_label = $this->resolve_lesson_label($orig_lesson_group, $orig_lesson_key);
            $orig_time_slot    = $this->find_time_slot($orig_lesson_group, $orig_lesson_key);

            // ---------- Compute EFFECTIVE selection (after override) ----------
            $eff_lesson_group = $orig_lesson_group;
            $eff_lesson_key   = $orig_lesson_key;

            if (!empty($override)) {
                if (stripos($override, 'Adult - ') === 0) {
                    $eff_lesson_group = 'Adult Group';
                    $eff_lesson_key   = substr($override, 8);
                } elseif (stripos($override, 'Youth - ') === 0) {
                    $eff_lesson_group = 'Youth Group';
                    $eff_lesson_key   = substr($override, 8);
                } elseif (stripos($override, 'Jetsters - ') === 0) {
                    $eff_lesson_group = 'Jetsters Group';
                    $eff_lesson_key   = substr($override, 10);
                } else {
                    // e.g. LR_WITHDRAWAL or other special override values
                    $eff_lesson_key = $override;
                }
            }

            // Extract effective price (if any)
            $price = $orig_price; // default to original price unless override includes one
            if ($eff_lesson_key && strpos($eff_lesson_key, '|') !== false) {
                [$eff_lesson_key, $price] = array_map('trim', explode('|', $eff_lesson_key, 2));
            }

            // Resolve effective label, time slot, and sport
            $lesson_label = $this->resolve_lesson_label($eff_lesson_group, $eff_lesson_key);
            $time_slot    = $this->find_time_slot($eff_lesson_group, $eff_lesson_key);
            $sport_type   = $this->detect_sport($eff_lesson_key);

            $student_fid = $meta->fid($student_sn);
            $student_name = trim(
                ($entry["{$student_fid}.3"] ?? '') . ' ' .
                ($entry["{$student_fid}.6"] ?? '')
            );

            $ability = (int)($entry[$meta->fid($ability_sn)] ?? 0);

            // ---------- Additional student fields ----------
            $age_group_sn  = $session->get_indexed_short_name($i, 'age_group');
            $birth_sn      = $session->get_indexed_short_name($i, 'birth_date');
            $age_sn        = $session->get_indexed_short_name($i, 'student_age');
            $phone_sn      = $session->get_indexed_short_name($i, 'lesson_phone');
            $phone_type_sn = $session->get_indexed_short_name($i, 'lesson_phone_type');
            $comment_sn    = $session->get_indexed_short_name($i, 'comments');

            $age_group    = $this->get_entry_value($entry, $meta->fid($age_group_sn) ?: null);
            $birth_date   = $this->get_entry_value($entry, $meta->fid($birth_sn) ?: null);
            $student_age  = $this->get_entry_value($entry, $meta->fid($age_sn) ?: null);
            $lesson_phone = $this->get_entry_value($entry, $meta->fid($phone_sn) ?: null);
            $phone_type   = $this->get_entry_value($entry, $meta->fid($phone_type_sn) ?: null);
            $comments     = $this->get_entry_value($entry, $meta->fid($comment_sn) ?: null);

            // ---------- Assemble output row ----------
            $rows[] = (object)[
                // Base
                'Date Created'                => $date_created,
                'Entry ID'                    => $entry_id,
                'Membership Type'             => $membership_type,
                'Member Name'                 => $member_name,
                'Email'                       => $email,
                'Contact Phone'               => $contact_phone,
                'Registration Size'           => $num_people,

                // Student
                'Student Name'                => $student_name,
                'Age Group'                   => $age_group,
                'Birth Date'                  => $birth_date,
                'Student Age'                 => $student_age,
                'Lesson Phone'                => $lesson_phone,
                'Lesson Phone Type'           => $phone_type,
                'Ability Level'               => $ability,

                // Original selection (before override)
                'Original Lesson Group'       => $orig_lesson_group,
                'Original Lesson Name'        => $orig_lesson_label,
                'Original Time Slot'          => $orig_time_slot,

                // Override + Effective selection (after override)
                'Group Lesson Admin Override' => $override,
                'Lesson Group'                => $eff_lesson_group,
                'Lesson Name'                 => $lesson_label,
                'Time Slot'                   => $time_slot,

                'Sport Type'                  => $sport_type,
                'Price'                       => $price,
                'Comments'                    => $comments,

                // Summary
                'Referred By'                 => $referred_by,
                'Coupon'                      => $coupon,
                'Total'                       => $total_fmt,
                'Payment Status'              => $payment_status,
                'Payment Date'                => $payment_date_fmt,
            ];
        }

        return $rows;
    }

    /**
     * Called once after all entries are processed.
     * Here we sort by Date Created DESC to preserve old GFAPI sorting behavior.
     */
    protected function process_rows(array $rows): array
    {
        usort($rows, function ($a, $b) {
            $da = strtotime($a->{'Date Created'} ?? '') ?: 0;
            $db = strtotime($b->{'Date Created'} ?? '') ?: 0;
            return $db <=> $da; // DESC
        });

        return $rows;
    }
}
