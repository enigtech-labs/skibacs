<?php

namespace skibacs\coaching;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

use skibacs\coaching\core\GravityAbstract;
use \GFAPI;

/**
 * GravityPrivateLessonRegistration
 *
 * Form-side hooks for the Private Lesson Registration Gravity Form.
 *
 * Schema differences from the legacy group-lesson plugin:
 *   - Lesson selection is HOUSEHOLD-level. Page 1 has Discipline (`discipline`)
 *     and four mutually-exclusive lesson selects: `priv_ski`, `priv_sb`,
 *     `multi_ski`, `multi_sb`. Conditional logic in the form already hides
 *     the wrong selects given Discipline + duration.
 *   - Pages 2-5 are per-student and are activated by Gravity Forms
 *     conditional logic on `num_students` (field 89). No PHP-side
 *     hygiene of unused pages is needed.
 *   - Pricing is administered in `LessonPricing` and applied to the form's
 *     product fields (`single_day_product`, `three_day_product`,
 *     `addl_student_product`) by `PricingFormAdapter` on every render,
 *     validation, and submission pass. The form definition on disk is not
 *     edited and its conditional logic is unchanged.
 */
class GravityPrivateLessonRegistration extends GravityAbstract
{
    /** Household-level lesson selects on page 1. */
    private const LESSON_SELECTS = ['priv_ski', 'priv_sb', 'multi_ski', 'multi_sb'];

    private const STUDENT_COUNT_FIELD_ID = 89;
    private const PRIVATE_MAX_STUDENTS = 3;
    private const HOUSEHOLD_MAX_STUDENTS = 5;

    /** Notification name (as configured in GF admin) that should fan out to guardians. */
    private const GUARDIAN_NOTIFICATION_NAME = 'Other Guardian Request for Signed Waiver';

    /** Per-student guardian-email short names, indexed by student # (1-5). */
    private const GUARDIAN_EMAIL_SHORT_NAMES = [
        1 => 'guardian_email',
        2 => 'guardian_email_2',
        3 => 'guardian_email_3',
        4 => 'guardian_email_4',
        5 => 'guardian_email_5',
    ];

    public function __construct($session)
    {
        parent::__construct($session, 'private-lesson-registration');

        // Registered for every request: a notification can be sent outside the
        // form page, for example in the background or when it is resent.
        if ($this->form_id) {
            add_filter('gform_merge_tag_filter', [$this, 'handle_merge_tag'], 10, 4);
            add_filter("gform_disable_notification_{$this->form_id}", [$this, 'handle_disable_notification'], 10, 4);
        }
    }

    protected function register_hooks(): void
    {
        parent::register_hooks();
    }

    protected function is_gravity_request()
    {
        if (is_admin()) {
            return true;
        }
        return parent::is_gravity_request();
    }

    public function enqueue_scripts(): void
    {
        // Reserved for future per-form JS assets.
    }

    public function handle_admin_pre_rendering($form)
    {
        return $this->populate_lesson_choices($form);
    }

    public function handle_pre_rendering($form)
    {
        $form = $this->populate_lesson_choices($form);
        $form = $this->apply_student_limit($form);
        return $this->apply_pricing($form);
    }

    public function handle_pre_validation($form)
    {
        // Validate against the catalog choices so stale
        // stored choice metadata, such as legacy GP Limit Choices limits,
        // cannot reject a lesson the catalog shows as available.
        $form = $this->populate_lesson_choices($form);
        $form = $this->apply_student_limit($form);
        return $this->apply_pricing($form);
    }

    public function handle_validation($validation_result)
    {
        return $this->validate_post_data($validation_result);
    }

    public function handle_pre_submission_filter($form)
    {
        $form = $this->populate_lesson_choices($form);
        $form = $this->apply_student_limit($form);
        return $this->apply_pricing($form);
    }

    public function handle_pre_submission($form)
    {
        $this->store_role_attribute($form);
    }

    public function handle_confirmation($confirmation, $form, $entry, $ajax)
    {
        return $this->replace_variables($confirmation, $form, $entry);
    }

    public function handle_notification($notification, $form, $entry)
    {
        $notification = $this->replace_variables($notification, $form, $entry);

        if ($this->is_guardian_notification($notification)) {
            $notification = $this->expand_guardian_recipients($notification, $entry);
        }

        return $notification;
    }

    /**
     * Suppress the guardian-waiver notification when no other guardian is
     * listed (all guardian fields are blank or equal to the contact email).
     *
     * Gravity Forms runs this filter before gform_notification, with the
     * notification as stored, so the entry must be checked here.
     */
    public function handle_disable_notification($is_disabled, $notification, $form, $entry)
    {
        if ($this->is_guardian_notification($notification) && !$this->get_other_guardians($entry)) {
            return true;
        }
        return $is_disabled;
    }

    private function is_guardian_notification($notification): bool
    {
        return is_array($notification)
            && ($notification['name'] ?? '') === self::GUARDIAN_NOTIFICATION_NAME;
    }

    /**
     * Replace the recipient configuration of the guardian-waiver
     * notification with the other guardians.
     *
     *  - to:  notification's configured From address (so guardians stay
     *         private from each other)
     *  - bcc: every unique, valid guardian email
     *
     * Without other guardians there is no recipient. This matters when staff
     * resend a notification, which skips handle_disable_notification().
     */
    private function expand_guardian_recipients(array $notification, $entry): array
    {
        $guardians = $this->get_other_guardians($entry);
        $from = trim((string) ($notification['from'] ?? ''));

        // Gravity Forms ignores "to" while toType is "field".
        $notification['toType']  = 'email';
        $notification['toField'] = '';
        $notification['to']      = $guardians ? ($from !== '' ? $from : $guardians[0]) : '';
        $notification['bcc']     = implode(',', $guardians);
        unset($notification['routing']);

        return $notification;
    }

    /**
     * Unique, valid guardian emails of an entry, without the registrant's
     * contact email.
     *
     * @return string[]
     */
    private function get_other_guardians($entry): array
    {
        $fc = $this->session->fields;

        $contact = '';
        if ($fc->has('email')) {
            $contact = strtolower(trim((string) ($entry[(string) $fc->fid('email')] ?? '')));
        }

        $num_students = 0;
        if ($fc->has('num_students')) {
            $num_students = (int) ($entry[(string) $fc->fid('num_students')] ?? 0);
        }

        $seen = [];
        foreach (self::GUARDIAN_EMAIL_SHORT_NAMES as $idx => $sn) {
            if ($idx > $num_students) {
                break;
            }
            if (!$fc->has($sn)) {
                continue;
            }
            $val = strtolower(trim((string) ($entry[(string) $fc->fid($sn)] ?? '')));
            if ($val === '' || $val === $contact) {
                continue;
            }
            if (function_exists('is_email') && !is_email($val)) {
                continue;
            }
            $seen[$val] = true;
        }

        return array_keys($seen);
    }

    // ============================================================================================
    //   PRE-SUBMISSION HYGIENE
    // ============================================================================================

    /**
     * Pre-fill the membership-type field from the logged-in user's role.
     */
    private function store_role_attribute($form): void
    {
        $fc = $this->session->fields;

        if ($fc->has('membership_type')) {
            $role_field_id = $fc->fid('membership_type');
            $_POST["input_{$role_field_id}"] = $this->get_membership_string();
        }
    }

    // ============================================================================================
    //   VALIDATION
    // ============================================================================================

    private function validate_post_data($validation_result)
    {
        $fc = $this->session->fields;
        $fc->bind($validation_result['form']);

        // Rule: caller must have a valid membership role.
        $member_field_id = $fc->has('member_name') ? $fc->fid('member_name') : 0;
        $validation_result = $this->validate_membership_authorization(
            $validation_result,
            $fc,
            $member_field_id
        );
        if ($validation_result['is_valid'] === false) {
            return $validation_result;
        }

        // Rule: exactly one household-level lesson must be selected.
        $validation_result = $this->validate_household_lesson_selected($validation_result, $fc);

        // Rule: num_students within allowed range, then per-student name + youth checks.
        $num_students = 0;
        if ($fc->has('num_students')) {
            $num_students_fid = $fc->fid('num_students');
            $num_students = max(0, intval(rgpost("input_{$num_students_fid}")));
            if ($this->is_field_page_reached($fc->by_field_id((int) $num_students_fid))) {
                $selected_lesson = $this->resolve_selected_lesson();
                $validation_result = $this->validate_num_students(
                    $validation_result,
                    $fc,
                    $num_students,
                    $num_students_fid,
                    $selected_lesson
                );
            }
        }

        for ($i = 1; $i <= $num_students; $i++) {
            if (!$this->is_student_page_reached($fc, $i)) {
                continue;
            }
            $validation_result = $this->validate_student($validation_result, $fc, $i);
        }

        // Rule: the registration limit for the selected lesson is not exceeded.
        $validation_result = $this->validate_lesson_capacity($validation_result, $fc);

        return $validation_result;
    }

    /**
     * Number of the form page currently being submitted, or 0 when the
     * submission does not carry page context.
     */
    private function submitted_page_number(): int
    {
        return max(0, intval(rgpost("gform_source_page_number_{$this->form_id}")));
    }

    /**
     * True when the submission is the final one rather than a page advance.
     * Gravity Forms sets the target page to 0 when the form is submitted.
     */
    private function is_final_submission(): bool
    {
        $target = rgpost("gform_target_page_number_{$this->form_id}");

        return $target === null || $target === '' || intval($target) === 0;
    }

    /**
     * Gravity Forms validates only the fields on the page being submitted, but
     * this filter runs on every page. A rule anchored on a page the visitor has
     * not reached yet must therefore be skipped: flagging an untouched field
     * marks its page as the first page with an error, which pushes the visitor
     * forward past the pages that were never presented.
     */
    private function is_field_page_reached($field): bool
    {
        if ($this->is_final_submission()) {
            return true;
        }

        $current_page = $this->submitted_page_number();
        if ($current_page < 1) {
            return true;
        }

        $field_page = ($field && isset($field->gravity_field) && isset($field->gravity_field->pageNumber))
            ? intval($field->gravity_field->pageNumber)
            : 0;

        if ($field_page < 1) {
            return true;
        }

        return $field_page <= $current_page;
    }

    /**
     * True when the page holding the given student's fields has been reached.
     */
    private function is_student_page_reached($fc, int $i): bool
    {
        $name_sn = $this->session->get_indexed_short_name($i, 'student_name');

        return $this->is_field_page_reached($fc->by_short_name($name_sn));
    }

    private function validate_membership_authorization($validation_result, $fc, $member_field_id)
    {
        if (is_user_logged_in()) {
            return $validation_result;
        }

        $validation_result['is_valid'] = false;

        $gf = $member_field_id ? $fc->by_field_id($member_field_id) : null;
        if ($gf && $gf->gravity_field) {
            $gf->gravity_field->failed_validation = true;
            $gf->gravity_field->validation_message =
                'Please log in with a valid SKIBACS account before submitting this form.';
        }
        error_log('[PL] Registration blocked: user is not logged in');

        return $validation_result;
    }

    private function validate_num_students(
        $validation_result,
        $fc,
        $num_students,
        $num_students_field_id,
        ?array $lesson_row = null
    )
    {
        $max_group_size = $this->student_limit_for_lesson($lesson_row);
        $membership = $this->get_membership_string();

        if ($max_group_size > 0 && ($num_students < 1 || $num_students > $max_group_size)) {
            $validation_result['is_valid'] = false;

            $gf = $fc->by_field_id($num_students_field_id);
            if ($gf && $gf->gravity_field) {
                $gf->gravity_field->failed_validation = true;
                $gf->gravity_field->validation_message =
                    "Number of students must be between 1 and {$max_group_size}.";
            }
            error_log("[PL] Validation failed: num_students={$num_students} exceeds max={$max_group_size} for {$membership}");
        }

        return $validation_result;
    }

    /**
     * Apply the selected lesson kind's party-size range to field 89.
     *
     * This is browser guidance only. validate_num_students() independently
     * derives the same maximum from the selected catalog row.
     */
    private function apply_student_limit(array $form, ?array $lesson_row = null): array
    {
        if (empty($form['fields']) || !is_array($form['fields'])) {
            return $form;
        }

        if ($lesson_row === null) {
            $lesson_row = $this->resolve_selected_lesson();
        }
        $max_students = $this->student_limit_for_lesson($lesson_row);

        foreach ($form['fields'] as $index => $field) {
            $field_id = is_object($field)
                ? (int) ($field->id ?? 0)
                : (is_array($field) ? (int) ($field['id'] ?? 0) : 0);
            if ($field_id !== self::STUDENT_COUNT_FIELD_ID) {
                continue;
            }

            if (is_object($field)) {
                $field = clone $field;
                $field->rangeMin = 1;
                $field->rangeMax = $max_students;
            } elseif (is_array($field)) {
                $field['rangeMin'] = 1;
                $field['rangeMax'] = $max_students;
            }
            $form['fields'][$index] = $field;
            break;
        }

        return $form;
    }

    private function student_limit_for_lesson(?array $lesson_row): int
    {
        if ($lesson_row !== null
            && LessonPricing::resolve_lesson_kind($lesson_row) === LessonPricing::PRIVATE_KIND) {
            return self::PRIVATE_MAX_STUDENTS;
        }

        if ($lesson_row !== null) {
            return self::HOUSEHOLD_MAX_STUDENTS;
        }

        return $this->get_max_group_size();
    }

    private function validate_household_lesson_selected($validation_result, $fc)
    {
        $selected_count = 0;
        foreach (self::LESSON_SELECTS as $sn) {
            if (!$fc->has($sn)) {
                continue;
            }
            $fid = $fc->fid($sn);
            $raw = trim((string) rgpost("input_{$fid}"));
            if ($raw === '') {
                continue;
            }
            $label = trim(explode('|', $raw, 2)[0]);
            if ($label !== '') {
                $selected_count++;
            }
        }

        if ($selected_count === 1) {
            return $validation_result;
        }

        $validation_result['is_valid'] = false;

        // Mark the discipline field if present so the user has a clear anchor.
        if ($fc->has('discipline')) {
            $field = $fc->by_short_name('discipline');
            if ($field && $field->gravity_field) {
                $field->gravity_field->failed_validation = true;
                $field->gravity_field->validation_message = $selected_count > 1
                    ? 'Please select exactly one lesson before submitting.'
                    : 'Please select a Discipline and the corresponding lesson before submitting.';
            }
        }

        return $validation_result;
    }

    private function validate_student($validation_result, $fc, $i)
    {
        $validation_result = $this->validate_student_name($validation_result, $fc, $i);
        $validation_result = $this->validate_youth_requirements($validation_result, $fc, $i);
        return $validation_result;
    }

    private function validate_student_name($validation_result, $fc, $i)
    {
        $name_sn = $this->session->get_indexed_short_name($i, 'student_name');
        $name_field = $fc->by_short_name($name_sn);
        if (!$name_field) {
            return $validation_result;
        }

        $fid = $name_field->field_id;
        $first = rgpost("input_{$fid}_3");
        $last = rgpost("input_{$fid}_6");

        if (empty($first) || empty($last)) {
            $validation_result['is_valid'] = false;
            if ($name_field->gravity_field) {
                $name_field->gravity_field->failed_validation = true;
                $name_field->gravity_field->validation_message = 'Please enter the full name of each student.';
            }
        }
        return $validation_result;
    }

    /**
     * For students whose age_range is "17 years or younger", require a
     * sensible birth_date (MM/YYYY) and student_age.
     */
    private function validate_youth_requirements($validation_result, $fc, $i)
    {
        $age_range_sn = $this->session->get_indexed_short_name($i, 'age_range');
        $age_sn = $this->session->get_indexed_short_name($i, 'student_age');
        $birth_date_sn = $this->session->get_indexed_short_name($i, 'birth_date');

        $age_range_field = $fc->by_short_name($age_range_sn);
        $age_field = $fc->by_short_name($age_sn);
        $birth_date_field = $fc->by_short_name($birth_date_sn);

        $age_range = $age_range_field ? rgpost("input_{$age_range_field->field_id}") : '';
        if ($age_range !== '17 years or younger') {
            return $validation_result;
        }

        $age = $age_field ? intval(rgpost("input_{$age_field->field_id}")) : 0;
        $birth_date = $birth_date_field ? rgpost("input_{$birth_date_field->field_id}") : '';

        if ($age <= 0 || empty($birth_date)) {
            $validation_result['is_valid'] = false;
            if ($age_field && $age_field->gravity_field) {
                $age_field->gravity_field->failed_validation = true;
                $age_field->gravity_field->validation_message =
                    'For students 17 years or younger, please enter a valid age.';
            }
            if ($birth_date_field && $birth_date_field->gravity_field) {
                $birth_date_field->gravity_field->failed_validation = true;
                $birth_date_field->gravity_field->validation_message =
                    'For students 17 years or younger, please enter birth date (MM/YYYY).';
            }
        } elseif (!preg_match('/^(0[1-9]|1[0-2])\/\d{4}$/', $birth_date)) {
            $validation_result['is_valid'] = false;
            if ($birth_date_field && $birth_date_field->gravity_field) {
                $birth_date_field->gravity_field->failed_validation = true;
                $birth_date_field->gravity_field->validation_message =
                    'Birth date must be in the format MM/YYYY for students 17 years or younger.';
            }
        }

        return $validation_result;
    }

    private function validate_lesson_capacity($validation_result, $fc)
    {
        if (!class_exists(LessonCatalog::class) || !class_exists(LessonInventoryCalculator::class)) {
            return $validation_result;
        }

        // Locate the selected lesson; the separate server validator rejects
        // zero or multiple populated selects before entry creation.
        $picked_select = null;
        $picked_label = '';
        $picked_field = null;
        foreach (self::LESSON_SELECTS as $sn) {
            if (!$fc->has($sn)) {
                continue;
            }
            $fid = $fc->fid($sn);
            $raw = trim((string) rgpost("input_{$fid}"));
            if ($raw === '') {
                continue;
            }
            $label = trim(explode('|', $raw, 2)[0]);
            if ($label !== '') {
                $picked_select = $sn;
                $picked_label = $label;
                $picked_field = $fc->by_short_name($sn);
                break;
            }
        }
        if ($picked_select === null) {
            return $validation_result; // already caught by validate_household_lesson_selected
        }

        $catalog = LessonCatalog::get_instance();
        $entry = $catalog->find_by_label($picked_select, $picked_label);
        if ($entry === null) {
            return $validation_result; // unknown label -> no enforced limit
        }

        $limit = (int) $entry['limit'];
        if ($limit <= 0) {
            return $validation_result; // 0 means "uncapped"
        }

        // Waitlist is exempt from limit enforcement.
        if (stripos($picked_label, 'waitlist') !== false) {
            return $validation_result;
        }

        $inventory = new LessonInventoryCalculator($this->session);
        $excl = isset($_POST['gform_save']) ? null : null; // GF doesn't expose entry id at validation time
        $used = $inventory->used_for_label($picked_select, $picked_label, $fc, $excl);

        if ($used + 1 > $limit) {
            $validation_result['is_valid'] = false;
            if ($picked_field && $picked_field->gravity_field) {
                $picked_field->gravity_field->failed_validation = true;
                $picked_field->gravity_field->validation_message = sprintf(
                    'Sorry, "%s" is full (registration limit %d; 0 registration slots remaining). Please choose another lesson or the Waitlist.',
                    esc_html($picked_label),
                    $limit
                );
            }
            error_log(sprintf(
                '[PL] Registration limit exceeded: select=%s label=%s used=%d requested_registrations=1 limit=%d',
                $picked_select, $picked_label, $used, $limit
            ));
        }

        return $validation_result;
    }

    // ============================================================================================
    //   DROPDOWN POPULATION
    // ============================================================================================

    /**
     * Replace the four lesson-select choices with what's in the catalog.
     * The form schema is preserved; only `choices` and `inputs` of each
     * `select` field are rewritten. Conditional logic (which select is
     * shown for which Discipline + duration combo) is unchanged.
     *
     * Choice text carries current registration availability. The
     * submitted `value` always stays the exact catalog label, and the text is
     * rebuilt from that label on every call, so repeated population never
     * accumulates a suffix.
     */
    private function populate_lesson_choices($form)
    {
        if (!is_array($form) || empty($form['fields']) || !class_exists(LessonCatalog::class)) {
            return $form;
        }

        $fc = $this->session->fields;
        $catalog = LessonCatalog::get_instance();
        // Exactly one inventory snapshot per invocation, reused for
        // every select and every choice.
        $used = $this->lesson_inventory_snapshot($fc);

        foreach (self::LESSON_SELECTS as $sn) {
            if (!$fc->has($sn)) {
                continue;
            }
            $fid = $fc->fid($sn);
            $choices = $catalog->choices_for_select($sn);
            if (empty($choices)) {
                continue;
            }
            if ($used !== null) {
                $choices = $this->decorate_lesson_choices($sn, $choices, $used, $catalog);
            }

            foreach ($form['fields'] as &$field) {
                $field_id = is_object($field) ? ($field->id ?? null) : ($field['id'] ?? null);
                if ((int) $field_id !== (int) $fid) {
                    continue;
                }
                if (is_object($field)) {
                    $field->choices = $choices;
                } else {
                    $field['choices'] = $choices;
                }
                break;
            }
            unset($field);
        }

        return $form;
    }

    /**
     * One registration-inventory snapshot for the current population pass.
     *
     * Returns null when inventory cannot be read. A null snapshot renders
     * undecorated catalog labels rather than defaulting to zero usage, which
     * would advertise full availability for a possibly sold-out lesson.
     */
    private function lesson_inventory_snapshot($fc)
    {
        if (!class_exists(LessonInventoryCalculator::class)) {
            return null;
        }

        try {
            $snapshot = $this->session->get_inventory_calculator()->calculate_lesson_inventory($fc);
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($snapshot) ? $snapshot : null;
    }

    /**
     * Leave the availability out of lesson names in notifications and
     * confirmations. It helps to choose a lesson in the form, but says nothing
     * about a registration that has been made.
     *
     * Gravity Forms calls this filter for the fields of every form.
     */
    public function handle_merge_tag($value, $merge_tag, $modifier, $field)
    {
        if (!is_string($value) || !is_object($field)
            || (int) ($field->formId ?? 0) !== (int) $this->form_id) {
            return $value;
        }

        $short_name = $this->session->fields->sname((int) ($field->id ?? 0));
        if (!in_array($short_name, self::LESSON_SELECTS, true)) {
            return $value;
        }

        // The suffix that decorate_lesson_choices() adds.
        return preg_replace('/ \((?:\d+ left|Sold Out)\)$/', '', $value) ?? $value;
    }

    /**
     * Append current availability to each choice's visible text.
     *
     * A lesson absent from the snapshot has no active registrations, so it
     * shows its full configured limit. Waitlist rows, uncapped rows (limit
     * `0`) and rows with no resolvable catalog limit stay unsuffixed.
     */
    private function decorate_lesson_choices($sn, array $choices, array $used, LessonCatalog $catalog)
    {
        foreach ($choices as &$choice) {
            $label = (string) $choice['value'];
            $suffix = '';
            $lesson = $catalog->find_by_label($sn, $label);

            if ($lesson !== null && stripos($label, 'waitlist') === false) {
                $limit = (int) $lesson['limit'];
                if ($limit > 0) {
                    $remaining = max(0, $limit - (int) ($used[$sn . '::' . $label] ?? 0));
                    $suffix = $remaining > 0 ? sprintf(' (%d left)', $remaining) : ' (Sold Out)';
                }
            }

            $choice['text'] = $label . $suffix;
        }
        unset($choice);

        return $choices;
    }
    // ============================================================================================

    // ============================================================================================
    //   PRICING
    // ============================================================================================

    /**
     * The one shared pricing application. Every hook that can present or
     * price this form routes through here, so render, validation, and
     * submission always see the same amounts.
     *
     * Request extraction and resolution live here: the selected row, its
     * lesson kind and its day type are each resolved exactly once per
     * request, and the adapter receives only the resulting amounts.
     *
     * A row that has not been selected yet is presented with the private
     * per-additional-person fee, because field 138 is shown only for a
     * private discipline: the household products carry no per-person fee.
     * Defaulting to the household fee instead rendered field 138 at the
     * household rate before any selection existed, and that pre-selection
     * value is what the visitor saw for the rest of the form. That is a
     * presentation default only; whether such a submission is accepted is
     * still decided by the existing validation.
     */
    private function apply_pricing($form)
    {
        if (!is_array($form) || empty($form['fields'])) {
            return $form;
        }
        if (!class_exists(LessonPricing::class) || !class_exists(PricingFormAdapter::class)) {
            return $form;
        }

        $lesson_row = $this->resolve_selected_lesson();
        $kind       = $lesson_row === null
            ? LessonPricing::PRIVATE_KIND
            : LessonPricing::resolve_lesson_kind($lesson_row);
        $day_type   = $lesson_row === null
            ? LessonPricing::WEEKEND
            : LessonPricing::resolve_day_type($lesson_row);

        $pricing = LessonPricing::get_instance();

        $form = PricingFormAdapter::apply(
            $form,
            $pricing->base_cents(LessonPricing::PRIVATE_KIND, $day_type),
            $pricing->base_cents(LessonPricing::HOUSEHOLD_KIND, $day_type),
            $pricing->additional_cents($kind, $day_type),
            $this->resolve_student_count()
        );

        return $this->sync_posted_prices($form);
    }

    /**
     * Make the administered price authoritative for the request.
     *
     * Gravity Forms renders each product field's price into a submitted input
     * and, on every following page, repopulates that field from the submitted
     * value instead of the current form definition. The price rendered before a
     * lesson was chosen would therefore be carried through the remaining pages
     * and stored with the entry, even after the selection resolved a different
     * rate. Overwriting the submitted price with the administered one keeps the
     * displayed price, the total and the stored entry on the configured rate.
     */
    private function sync_posted_prices($form)
    {
        if (empty($_POST) || rgpost('gform_submit') === '') {
            return $form;
        }

        $priced_field_ids = [
            PricingFormAdapter::FIELD_SINGLE_DAY,
            PricingFormAdapter::FIELD_MULTI_DAY,
            PricingFormAdapter::FIELD_ADDITIONAL,
        ];

        foreach ($form['fields'] as $field) {
            $field_id = is_object($field) ? (int) ($field->id ?? 0) : (int) ($field['id'] ?? 0);
            if (!in_array($field_id, $priced_field_ids, true)) {
                continue;
            }

            $base_price = is_object($field) ? ($field->basePrice ?? '') : ($field['basePrice'] ?? '');
            if ($base_price === '') {
                continue;
            }

            $key = "input_{$field_id}_2";
            if (isset($_POST[$key])) {
                $_POST[$key] = $base_price;
            }
        }

        return $form;
    }

    /**
     * Resolve the household's selected lesson from the four page-1 selects.
     *
     * Choice values may be "Label|price"; only the label identifies the row.
     * Returns null before a selection exists or when the label matches no
     * catalog row. No validation rule is added here: an unresolvable
     * submission is governed by the form's existing required-field
     * validation.
     */
    private function resolve_selected_lesson(): ?array
    {
        if (!class_exists(LessonCatalog::class)) {
            return null;
        }

        $fc = $this->session->fields ?? null;
        if (!$fc) {
            return null;
        }
        $catalog = LessonCatalog::get_instance();

        foreach (self::LESSON_SELECTS as $sn) {
            if (!$fc->has($sn)) {
                continue;
            }
            $fid = (int) $fc->fid($sn);
            if ($fid <= 0) {
                continue;
            }

            $raw = trim((string) rgpost('input_' . $fid));
            if ($raw === '') {
                continue;
            }

            $label = trim(explode('|', $raw, 2)[0]);
            if ($label === '') {
                continue;
            }

            $row = $catalog->find_by_label($sn, $label);
            if ($row !== null) {
                return $row;
            }
        }

        return null;
    }

    /** Party size from field 89; blank, non-numeric, or below one counts as one. */
    private function resolve_student_count(): int
    {
        $fc = $this->session->fields;
        if (!$fc->has('num_students')) {
            return 1;
        }

        $fid = (int) $fc->fid('num_students');
        if ($fid <= 0) {
            return 1;
        }

        $raw = trim((string) rgpost('input_' . $fid));
        if ($raw === '' || !is_numeric($raw)) {
            return 1;
        }

        return max(1, (int) $raw);
    }
    // ============================================================================================

    /**
     * Replace `{short-name}` tokens in confirmation/notification text with
     * values from the submitted entry. The pseudo-token
     * `{confirmation_number}` resolves to "<member-last-name>-<entry-id>".
     */
    private function replace_variables($message, $form, $entry)
    {
        $fc = $this->session->fields;

        if (!is_string($message)) {
            return $message;
        }

        preg_match_all('/\{([a-zA-Z0-9\-_]+)\}/', $message, $matches);
        $placeholders = $matches[1] ?? [];
        if (empty($placeholders)) {
            return $message;
        }

        $replacements = [];
        foreach ($placeholders as $short_name) {
            if ($short_name === 'confirmation_number') {
                $last_name = '';
                if ($fc->has('member_name')) {
                    $member_fid = $fc->fid('member_name');
                    $last_name = rgar($entry, "{$member_fid}.6");
                }
                $entry_id = rgar($entry, 'id');
                $replacements['{confirmation_number}'] = esc_html(trim((string) $last_name)) . '-' . $entry_id;
                continue;
            }

            if (!$fc->has($short_name)) {
                continue;
            }

            $field_id = $fc->fid($short_name);
            $value = rgar($entry, $field_id);
            if (is_array($value)) {
                $value = implode(' ', array_filter($value));
            }
            $replacements['{' . $short_name . '}'] = esc_html((string) $value);
        }

        return $replacements ? strtr($message, $replacements) : $message;
    }

    // ============================================================================================
    //   ENTRY LIFECYCLE -> JOURNAL
    // ============================================================================================

    public function handle_post_submission($entry, $form)
    {
        $db = $this->session->get_database_manager();
        if (!$db) {
            return;
        }

        $form_id = $this->form_id;
        $entry_id = rgar($entry, 'id');
        $member_name = $this->extract_member_name($entry);

        $db->log_into_journal(
            $form_id,
            'lesson_registration.submit',
            "entry:$entry_id",
            [
                'form_id'     => $form_id,
                'entry_id'    => $entry_id,
                'member_name' => $member_name,
            ]
        );
    }

    public function handle_post_update($form, $entry_id, $original_entry): void
    {
        $db = $this->session->get_database_manager();
        if (!$db) {
            return;
        }

        $form_id = (int) $this->form_id;
        $entry_id = (int) $entry_id;
        if ($entry_id <= 0 || !is_array($original_entry)) {
            return;
        }

        $entry = GFAPI::get_entry($entry_id);
        if (is_wp_error($entry) || !is_array($entry)) {
            return;
        }

        $member_name = $this->extract_member_name($entry);
        $changes = $this->diff_entries_full_labeled($original_entry, $entry);

        $db->log_into_journal(
            $form_id,
            'lesson_registration.update',
            "entry:$entry_id",
            [
                'form_id'     => $form_id,
                'entry_id'    => $entry_id,
                'member_name' => $member_name,
                'changes'     => $changes,
            ]
        );
    }

    public function handle_entry_deletion($entry_id)
    {
        $db = $this->session->get_database_manager();
        if (!$db) {
            return;
        }

        $form_id = $this->form_id;
        $entry = GFAPI::get_entry($entry_id);
        $member_name = is_wp_error($entry) ? '' : $this->extract_member_name($entry);

        $db->log_into_journal(
            $form_id,
            'lesson_registration.delete',
            "entry:$entry_id",
            [
                'form_id'     => $form_id,
                'entry_id'    => $entry_id,
                'member_name' => $member_name,
                'deleted'     => true,
            ]
        );
    }

    private function extract_member_name(array $entry): string
    {
        $fc = $this->session->fields;
        if (!$fc->has('member_name')) {
            return '';
        }
        $fid = $fc->fid('member_name');
        $first = trim((string) ($entry["{$fid}.3"] ?? ''));
        $last = trim((string) ($entry["{$fid}.6"] ?? ''));
        $combined = trim("$first $last");
        if ($combined === '' && isset($entry[$fid])) {
            $combined = trim((string) $entry[$fid]);
        }
        return $combined;
    }

    private function diff_entries_full_labeled(array $old, array $new): array
    {
        $label_map = [];
        $fc = $this->session->fields;
        foreach ($fc->all() as $m) {
            if ($m->field_id && $m->label !== '') {
                $label_map[(string) $m->field_id] = $m->label;
            }
        }

        $ignore_keys = [
            'id', 'date_created', 'date_updated', 'ip', 'source_url',
            'user_agent', 'payment_status', 'payment_date', 'payment_amount',
        ];

        $is_field_key = static function ($k): bool {
            return is_string($k) && preg_match('/^\d+(\.\d+)?$/', $k);
        };

        $all_keys = array_unique(array_merge(array_keys($old), array_keys($new)));
        $changes = [];

        foreach ($all_keys as $key) {
            if (in_array($key, $ignore_keys, true)) {
                continue;
            }
            $key = (string) $key;
            if (!$is_field_key($key)) {
                continue;
            }

            $old_value = $old[$key] ?? null;
            $new_value = $new[$key] ?? null;

            $old_norm = is_array($old_value)
                ? array_values(array_filter($old_value, static fn($v) => $v !== '' && $v !== null))
                : (string) $old_value;
            $new_norm = is_array($new_value)
                ? array_values(array_filter($new_value, static fn($v) => $v !== '' && $v !== null))
                : (string) $new_value;

            if ($old_norm === $new_norm) {
                continue;
            }

            $label = '';
            if (strpos($key, '.') !== false) {
                [$base, $input] = explode('.', $key, 2);
                $base_label = $label_map[$base] ?? "Field {$base}";
                $suffix = '';
                if ($input === '3') $suffix = 'First';
                elseif ($input === '6') $suffix = 'Last';
                $label = $suffix ? "{$base_label} ({$suffix})" : "{$base_label} ({$input})";
            } else {
                $label = $label_map[$key] ?? "Field {$key}";
            }

            $changes[] = [
                'key'   => $key,
                'label' => $label,
                'old'   => $old_value,
                'new'   => $new_value,
            ];
        }

        return $changes;
    }

    // ============================================================================================
    //   CONFIG / USER HELPERS
    // ============================================================================================

    private function get_max_group_size(): int
    {
        $config = $this->get_config();
        return max(0, (int) ($config['max_group_size'] ?? 0));
    }

    /**
     * Comma-joined list of the current user's WordPress roles, or an empty
     * string if the user is not logged in. Used purely for logging and to
     * pre-fill the form's `membership_type` field.
     */
    private function get_membership_string(): string
    {
        $user = wp_get_current_user();
        if (!$user || empty($user->roles)) {
            return '';
        }
        return implode(',', array_map('strtolower', (array) $user->roles));
    }
}
