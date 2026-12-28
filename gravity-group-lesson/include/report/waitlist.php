<?php
namespace skibacs\lesson;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

require_once LR_PLUGIN_DIR . 'include/report/lesson-base-report.php';

use skibacs\core\FieldMetaCollection;

/**
 * WaitListReport
 * Lists all students on a waitlist, per registration.
 */
class WaitListReport extends LessonReportBase
{
    protected const NAME = 'WaitList Report';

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
        $session = $this->session;

        // Use the group-lesson-registration form, not the default $session->form_id
        $config  = $session->config['group-lesson-registration'] ?? [];
        if (!empty($config['form_id'])) {
            $this->meta['form_id'] = $config['form_id'];
        }

        $this->field_meta = $session->fields;
    }

    /**
     * Called for each GF entry.
     * Returns an array of per-student waitlist row objects for this entry.
     */
    protected function extract_row_data(array $entry): array
    {
        $session = $this->session;
        $meta    = $this->field_meta;

        $rows = [];

        // --------------------------------------------------------
        // Registration-level fields
        // --------------------------------------------------------
        $member_fid   = $meta->fid('member_name');
        $member_first = trim($entry["{$member_fid}.3"] ?? '');
        $member_last  = trim($entry["{$member_fid}.6"] ?? '');
        $member_name  = trim("{$member_first} {$member_last}");

        $email         = $entry[$meta->fid('email')] ?? '';
        $contact_phone = $entry[$meta->fid('contact_phone')] ?? '';
        $date_created  = $entry['date_created'] ?? '';
        $comment       = $entry[$meta->fid('comments')] ?? '';

        $num_people = intval($entry[$meta->fid('num_people')] ?? 0);

        // --------------------------------------------------------
        // Iterate through each student dynamically
        // --------------------------------------------------------
        for ($i = 1; $i <= $num_people; $i++) {

            $student_sn   = $session->get_indexed_short_name($i, 'student_name');
            $birth_sn     = $session->get_indexed_short_name($i, 'birth_date');
            $ability_sn   = $session->get_indexed_short_name($i, 'ability_level');
            $lesson_group_sn = $session->get_indexed_short_name($i, 'lesson_group');
            $group_lesson_admin_override_sn = $session->get_indexed_short_name($i, 'group_lesson_admin_override');
            $adult_group_lesson_sn    = $session->get_indexed_short_name($i, 'adult_group_lesson');
            $youth_group_lesson_sn    = $session->get_indexed_short_name($i, 'youth_group_lesson');
            $jetsters_group_lesson_sn = $session->get_indexed_short_name($i, 'jetsters_group_lesson');

            // Student name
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

            // Lesson fields
            $lesson_group  = $entry[$meta->fid($lesson_group_sn)] ?? '';
            $adult_lesson  = $entry[$meta->fid($adult_group_lesson_sn)] ?? '';
            $youth_lesson  = $entry[$meta->fid($youth_group_lesson_sn)] ?? '';
            $jet_lesson    = $entry[$meta->fid($jetsters_group_lesson_sn)] ?? '';
            $override      = trim($entry[$meta->fid($group_lesson_admin_override_sn)] ?? '');
            $ability       = (int)($entry[$meta->fid($ability_sn)] ?? 0);
            $birth_date    = $entry[$meta->fid($birth_sn)] ?? '';

            // --------------------------------------------------------
            // Skip overrides that exist and are NOT waitlist
            // --------------------------------------------------------
            if (!empty($override) && stripos($override, 'waitlist') === false) {
                continue;
            }

            // --------------------------------------------------------
            // Include if either any lesson or override contains 'waitlist'
            // --------------------------------------------------------
            $is_waitlist = false;
            $fields_to_check = [$adult_lesson, $youth_lesson, $jet_lesson, $override];
            foreach ($fields_to_check as $value) {
                if (stripos($value, 'waitlist') !== false) {
                    $is_waitlist = true;
                    break;
                }
            }

            if (!$is_waitlist) {
                continue;
            }

            // --------------------------------------------------------
            // Derive student age (approx)
            // --------------------------------------------------------
            $student_age = '';
            if (!empty($birth_date)) {
                try {
                    $dob = new \DateTime($birth_date);
                    $now = new \DateTime();
                    $student_age = $dob->diff($now)->y;
                } catch (\Exception $e) {
                    $student_age = '';
                }
            }

            // --------------------------------------------------------
            // Append Waitlist record
            // --------------------------------------------------------
            $rows[] = (object)[
                'lesson_group'                => $lesson_group,
                'date'                        => $date_created,
                'comments'                    => $comment,
                'student_name'                => $student_name,
                'age_group'                   => $lesson_group, // kept as in original
                'birth_date'                  => $birth_date,
                'student_age'                 => $student_age,
                'ability_level'               => $ability,
                'member_name'                 => $member_name,
                'email'                       => $email,
                'contact_phone'               => $contact_phone,
                'group_lesson_admin_override' => $override,
            ];
        }

        return $rows;
    }

    /**
     * Called once after all entries are processed.
     * Sort results: by lesson_group, then date.
     */
    protected function process_rows(array $rows): array
    {
        usort($rows, function ($a, $b) {
            $group_cmp = strcasecmp($a->lesson_group, $b->lesson_group);
            if ($group_cmp !== 0) {
                return $group_cmp;
            }

            return strtotime($a->date) <=> strtotime($b->date);
        });

        return $rows;
    }
}
