<?php

use skibacs\lodge\core\GravityAbstract;
use function skibacs\lodge\core\to_float;

abstract class GravityBooking extends GravityAbstract
{
    use PricingStructure;
    use FormNotice;

    protected $lodge_id;
    private $pricing;

    /** Reservation made while an entry is edited; never taken from the request. */
    protected $new_journal_id = null;

    public function __construct($session, $config_section, $lodge_id) {

        $this->pricing = self::get_pricing()[$config_section];
        $this->lodge_id = $lodge_id;

        // parent handles config loading and hook registration
        parent::__construct($session, $config_section);

        // The form can be placed on any page, so this must not depend on the address.
        if ($this->form_id) {
            add_filter("gform_get_form_filter_{$this->form_id}", [$this, 'handle_form_html']);
        }
    }

    /** Only logged-in users can book. */
    public function handle_form_html($html)
    {
        return is_user_logged_in() ? $html : $this->form_notice('Please log in to book the lodge.');
    }

    public function handle_notification($notification, $form, $entry)
    {
        BookingLogger::debug('handle_notification (' . static::class . ')');

        $field_ids = $this->getFieldIdMap();
        $total = rgar($entry, $field_ids['total']);
        $payment_status = rgar($entry, 'payment_status');

        // Disable notification if payment is required but not yet completed
        // Note: setting 'to' to empty string prevents GF from sending; isActive has no effect
        // in the gform_notification filter (GF checks isActive before the filter, not after).
        $stripe_feeds = GFAPI::get_feeds(null, $this->form_id, 'stripe');
        if (!is_wp_error($stripe_feeds) && $total > 0 && $payment_status !== 'Paid') {
            $notification['to'] = '';
            $notification['isActive'] = false;
            return $notification;
        }

        // Dedup: include notification ID in the key so each notification type deduplicates independently
        $journal_id = rgar($entry, $field_ids['journal_id']);
        $notification_id = $notification['id'] ?? '';
        $dedup_key = $journal_id . ':' . $notification_id;
        $lodge_id = $this->get_lodge_id();
        $email = rgar($entry, $field_ids['email']);
        $email_list = [$email];
        $cc_list = $this->session->get_config()['cc'] ?? [];
        if (!empty($cc_list)) {
            $email_list = array_merge($email_list, $cc_list);
        }
        $not_yet_sent = $this->session->get_lodge_room_inventory_manager()->log_confirmation(
            $lodge_id, $dedup_key, $email_list, $notification['subject'] ?? '', $notification['message'] ?? ''
        );
        if (!$not_yet_sent) {
            $notification['to'] = '';
            $notification['isActive'] = false;
            return $notification;
        }

        // Replace [[Placeholder]] tags in the notification message
        $notification['message'] = $this->compose_confirmation_message($entry, $notification['message']);

        // Append CC recipients from config
        if (!empty($cc_list)) {
            $existing_cc = !empty($notification['cc']) ? $notification['cc'] . ',' : '';
            $notification['cc'] = $existing_cc . implode(',', $cc_list);
        }

        return $notification;
    }



    // ---- Booking Request Detection --------------------------------------------------------------------------------------------------------------------------
    protected function is_gravity_request()
    {
        if (parent::is_gravity_request()) {
            return true;
        }

        // GF AJAX submissions use admin-ajax.php instead of the booking page URL.
        if (isset($_POST['action'], $_POST['form_id'])
            && $_POST['action'] === 'gform_submit_form'
            && is_scalar($_POST['form_id'])
            && $this->form_id > 0
            && (string) $_POST['form_id'] === (string) $this->form_id
            && wp_doing_ajax()) {
            return true;
        }

        $config = $this->get_config();
        $gv_id    = $config['gv_id']    ?? null;
        $page_ids = $config['page_ids'] ?? [];

        // GravityView post_type request with matching gvid or p
        if (isset($_GET['post_type']) && $_GET['post_type'] == 'gravityview') {
            if ($gv_id && isset($_GET['gvid']) && $_GET['gvid'] == $gv_id) {
                return true;
            }
            if ($gv_id && isset($_GET['p']) && $_GET['p'] == $gv_id) {
                return true;
            }
        }

        // Direct gvid parameter
        if ($gv_id && isset($_GET['gvid']) && $_GET['gvid'] == $gv_id) {
            return true;
        }

        // Page ID in allowed list
        if (isset($_GET['page_id']) && in_array($_GET['page_id'], $page_ids)) {
            return true;
        }

        return false;
    }

    // ---- SHARED HOOKS ----------------------------------------------------------------------------------------------------------------------------------------
    protected function register_hooks(): void
    {
        parent::register_hooks();

        if (defined('DOING_AJAX') && DOING_AJAX) {
            add_action('wp_ajax_get_available_rooms_for_dropdown', array($this, 'get_available_rooms_for_ajax'));
            add_action('wp_ajax_nopriv_get_available_rooms_for_dropdown', array($this, 'get_available_rooms_for_ajax'));
        }

        // Entry trash/delete handlers
        add_action('gform_delete_entries', [$this, 'handle_entries_deleted_or_trashed'], 10, 2);
        add_action('gform_post_update_entry_property', [$this, 'handle_entry_property_updated'], 10, 3);
    }

    public function handle_pre_submission_filter($form)
    {
        BookingLogger::debug('handle_pre_submission_filter');

        $form = $this->alter_dropdown_label($form);
        return $form;
    }

    protected function alter_dropdown_label($form)
    {
        return $form;
    }

    public function handle_confirmation($confirmation, $form, $entry, $ajax)
    {
        BookingLogger::debug('handle_confirmation');

        if (is_string($confirmation)) {
            $confirmation = $this->compose_confirmation_message($entry, $confirmation);
        }

        return $confirmation;
    }



    // ---- SHARED BUSINESS LOGIC ------------------------------------------------------------------------------------------------------------------------------

    /** Compose booking note (using summer logic by default) */
    protected function compose_note()
    {
        $field_ids = $this->getFieldIdMap();
        $phone = sanitize_text_field(rgpost("input_" . $field_ids['phone']));
        $email = sanitize_text_field(rgpost("input_" . $field_ids['email']));
        $license_plate = strtoupper(sanitize_text_field(rgpost("input_" . $field_ids['license_plate'] ?? '')));
        $sponsor = sanitize_text_field(rgpost("input_" . $field_ids['sponsor'] ?? ''));
        $coupon_code = rgpost("input_" . ($field_ids['coupon_code'] ?? ''));
        $raw_note = rgpost("input_" . ($field_ids['user_note'] ?? $field_ids['note'] ?? ''));
        $offline_payment = rgpost("input_" . $field_ids['offline_payment']);
        $offline_payment = (is_array($offline_payment) && in_array('offline payment', $offline_payment, true))
            || rgpost("input_" . $field_ids['offline_payment'] . '_1') === 'offline payment';

        $partyMembers = $this->get_party_members();
        $party = implode(', ', array_map(function($member) {
            return "{$member['name']} ({$member['child_or_adult']} {$member['membership']})";
        }, $partyMembers));

        $extra = [
            'user_note' => $raw_note,
            'phone' => $phone,
            'email' => $email,
            'license_plate' => $license_plate,
            'sponsor' => $sponsor,
            'coupon_code' => $coupon_code,
            'party' => $party,
            'partyMembers' => $partyMembers,
            'offline_payment' => $offline_payment
        ];
        return json_encode($extra);
    }

    // ---- Utility --------------------------------------------------------------------------------------------------------------------------------------------

    protected function get_lodge_id(): int
    {
        return $this->lodge_id;
    }

    protected static function getToday(): string
    {
        return (new DateTime('now', new DateTimeZone('America/Los_Angeles')))->format('Y-m-d');
    }

    protected static function getPersonType($childOrAdult): string {
        $childOrAdult = strtolower(($childOrAdult));
        return ($childOrAdult==='18+' or $childOrAdult==='adult') ?
            'adult' :
            'child';
    }


    protected function getPricing(): array {
        return $this->pricing;
    }

    /** Utility: Get available rooms (as options) */
    protected function get_available_rooms($arrival_date, $departure_date, $invitation_code, $journal_id = null): array
    {
        $rooms = [];
        if (!empty($arrival_date) && !empty($departure_date)) {
            $inventory_manager = $this->session->get_lodge_room_inventory_manager();
            $lodge_id = $this->get_lodge_id();
            $rooms = empty($journal_id)
                ? $inventory_manager->get_available_rooms($lodge_id, $arrival_date, $departure_date, $invitation_code)
                : $inventory_manager->get_available_rooms_with_cancellation($lodge_id, $arrival_date, $departure_date, $journal_id, $invitation_code);
        }

        $options = array_map(function($room) {
            $extra = is_array($room) ? ($room['extra'] ?? []) : $room->extra;
            $type = is_array($room) ? $room['type'] : $room->type;
            $available = is_array($room) ? $room['available_rooms'] : $room->available_rooms;
            return [
                'value' => $type,
                'text'  => ($extra['alias'] ?? $type) . " ({$available} left)",
                'rank'  => isset($extra['rank']) ? (int)$extra['rank'] : 100,
            ];
        }, $rooms);

        usort($options, function($a, $b) {
            return $a['rank'] <=> $b['rank'] ?: strcmp($a['text'], $b['text']);
        });

        if (empty($options)) {
            $options = [[ 'value' => '', 'text' => 'No rooms available' ]];
        }
        return $options;
    }

    /** Get room inventory in simplified format */
    protected function get_room_inventory($arrival_date, $departure_date, $invitation_code, $journal_id = null): array
    {
        if (empty($arrival_date) || empty($departure_date)) {
            return [];
        }

        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $lodge_id = $this->get_lodge_id();

        $rooms = empty($journal_id)
            ? $inventory_manager->get_available_rooms($lodge_id, $arrival_date, $departure_date, $invitation_code)
            : $inventory_manager->get_available_rooms_with_cancellation($lodge_id, $arrival_date, $departure_date, $journal_id, $invitation_code);

        $summary = [];
        foreach ($rooms as $room) {
            $type = is_array($room) ? $room['type'] : $room->type;
            $available = is_array($room) ? $room['available_rooms'] : $room->available_rooms;
            $summary[$type] = ($summary[$type] ?? 0) + (int)$available;
        }
        return array_map(fn($type) => [
            'type' => $type,
            'available_rooms' => $summary[$type]
        ], array_keys($summary));
    }

    /** For AJAX: get available rooms as JSON */
    public function get_available_rooms_for_ajax(): void
    {
        if (isset($_POST['arrival_date']) && isset($_POST['departure_date'])) {
            $arrival_date = sanitize_text_field($_POST['arrival_date']);
            $departure_date = sanitize_text_field($_POST['departure_date']);
            $invitation_code = sanitize_text_field($_POST['invitation_code'] ?? '');

            $available_rooms = $this->get_available_rooms($arrival_date, $departure_date, $invitation_code);
            wp_send_json_success($available_rooms);
        } else {
            wp_send_json_error('Invalid request');
        }
    }

   # get a list of party members, membership status, and child/adult status
    # When $entry is null, reads from $_POST (form submission context).
    # When $entry is provided, reads from the saved entry (e.g. Stripe webhook).
    private $partyMembers = null;
    protected function get_party_members($entry = null): array {
        // Cache only for POST-based reads (same request, same data)
        if ($entry === null && $this->partyMembers !== null) {
            return $this->partyMembers;
        }

        $person_field_ids = $this->getPersonFieldIdMap();
        $members = [];

        foreach ($person_field_ids as $index => $personFields) {
            if ($entry !== null) {
                $name = rgar($entry, $personFields[0]);
                $childOrAdult = rgar($entry, $personFields[1]);
                $membership = rgar($entry, $personFields[2]);
                $gender = isset($personFields[3]) ? rgar($entry, $personFields[3]) : null;
            } else {
                $name = rgpost("input_" . $personFields[0]);
                $childOrAdult = rgpost("input_" . $personFields[1]);
                $membership = rgpost("input_" . $personFields[2]);
                $gender = isset($personFields[3]) ? rgpost("input_" . $personFields[3]) : null;
            }

            if (!empty($name) && !empty($childOrAdult) && !empty($membership)) {
                $members[] = [
                    'index' => $index,
                    'name' => $name,
                    'name_fid' => $personFields[0],
                    'child_or_adult' => self::getPersonType($childOrAdult),
                    'membership' => $membership,
                    'gender' => $gender,
                ];
            }
        }

        if ($entry === null) {
            $this->partyMembers = $members;
        }

        return $members;
    }

    /**
     * Resolve the entry author's WP_User.
     * Falls back to current user when 'created_by' is empty (e.g. guest checkout).
     */
    protected function get_entry_user(array $entry) {
        $user_id = $entry['created_by'] ?? 0;
        if ($user_id) {
            $user = get_userdata($user_id);
            if ($user) {
                return $user;
            }
        }
        return wp_get_current_user();
    }

    /** Utility: Get current date in lodge timezone */

    // ---- RENDERING HOOKS ------------------------------------------------------------------------------------------------------------------------------------

    public function handle_pre_rendering($form)
    {
        $form_id = $form['id'];

        $form = $this->alter_dropdown_label($form);

        // Get the current rendering page
        if (isset($_POST["is_submit_$form_id"]) && rgpost('gform_is_valid')) {
            $current_page = -1;
        } elseif (isset(GFFormDisplay::$submission[$form_id]) && isset(GFFormDisplay::$submission[$form_id]['page_number'])) {
            $current_page = GFFormDisplay::get_current_page($form_id);
        } else {
            $current_page = 1;
        }
        BookingLogger::debug("handle_form_pre_rendering - Current Page: $current_page");

        if ($current_page == $this->get_payment_page($form)) {
            $form = $this->handle_form_pre_rendering_page3($form);
        } elseif ($current_page == 1 || $current_page == 2) {
            $form = $this->handle_form_pre_rendering_page12($form);
        }
        return $form;
    }

    protected function get_payment_page($form): int
    {
        $field_ids = $this->getFieldIdMap();
        $field_map = $this->get_field_map($form);
        return (int) ($field_map[$field_ids['adjustment']]->pageNumber ?? 3);
    }

    protected function handle_form_pre_rendering_page12($form)
    {
        $field_map = $this->get_field_map($form);
        $field_ids = $this->getFieldIdMap();

        if (isset($field_map[$field_ids['email']])) {
            $user = wp_get_current_user();
            $field_map[$field_ids['email']]->defaultValue = $user->user_email;
            $field_map[$field_ids['person_1_name']]->defaultValue = $user->display_name;

            if (isset($field_ids['person_name'], $field_map[$field_ids['person_name']])) {
                $field_map[$field_ids['person_name']]->defaultValue = $user->display_name;
            }
        }

        return $form;
    }

    public function handle_admin_pre_rendering($form)
    {
        BookingLogger::debug('handle_form_admin_pre_rendering');
        $form = $this->alter_dropdown_label($form);
        return $form;
    }

    // ---- VALIDATION HOOKS -----------------------------------------------------------------------------------------------------------------------------------

    public function handle_pre_validation($form)
    {
        $current_page = GFFormDisplay::get_source_page($form['id']);
        BookingLogger::debug("handle_form_pre_validation - Current Page: $current_page");

        switch ($current_page) {
            case 1:
                $form = $this->handle_form_pre_validation_page1($form);
                break;
            case 2:
                break;
            case 3:
                break;
        }

        if ($this->is_final_submission($form)) {
            $this->enforce_server_values();
        }
        return $form;
    }

    /** True when an existing entry is edited, not when a new one is submitted. */
    protected function is_edit_request(): bool
    {
        return !$this->is_submission
            && function_exists('gravityview')
            && (bool) gravityview()->request->is_edit_entry();
    }

    /**
     * True when this request submits a new booking, whatever page or address it
     * claims to come from.
     */
    protected function is_final_submission($form): bool
    {
        if (!$this->is_submission) {
            return false;
        }
        $source_page = GFFormDisplay::get_source_page($form['id']);
        return (int) GFFormDisplay::get_target_page($form, $source_page, rgpost('gform_field_values')) === 0;
    }

    /**
     * Replace values that decide the price with the ones calculated here.
     *
     * Gravity Forms accepts any amount for a price input. The browser only
     * displays these values; it must not decide them.
     */
    protected function enforce_server_values(): void
    {
        $field_ids = $this->getFieldIdMap();

        try {
            $subtotal = $this->calculate_server_subtotal();
        } catch (\Exception $e) {
            // Unreadable dates; validation rejects them.
            BookingLogger::warning('Subtotal not calculated: ' . $e->getMessage());
            $subtotal = null;
        }
        if ($subtotal !== null) {
            $_POST['input_' . $field_ids['subtotal']] = $this->format_price($subtotal);
        }

        if (!current_user_can('administrator')) {
            foreach (['discount', 'adjustment'] as $name) {
                $key = 'input_' . $field_ids[$name];
                if (!empty($_POST[$key])) {
                    $_POST[$key] = $this->format_price(0);
                }
            }
            unset(
                $_POST['input_' . $field_ids['offline_payment']],
                $_POST['input_' . $field_ids['offline_payment'] . '_1']
            );
        }

        // Gravity Forms may already have read the submitted values.
        GFFormsModel::flush_current_lead();
    }

    /** Format an amount as the browser submits it, for example $90.00. */
    private function format_price(float $amount): string
    {
        return (string) GFCommon::to_money($amount);
    }

    /** Subtotal of the submitted booking, or null if the form has none. */
    protected function calculate_server_subtotal(): ?float
    {
        return null;
    }

    /** Reservation stored with the entry that is being edited. */
    protected function get_stored_journal_id()
    {
        $entry_id = $this->get_entry_id();
        $entry = $entry_id ? GFAPI::get_entry($entry_id) : null;
        if (!is_array($entry) || (int) rgar($entry, 'form_id') !== (int) $this->form_id) {
            return null;
        }
        return rgar($entry, $this->getFieldIdMap()['journal_id']);
    }

    protected function handle_form_pre_validation_page1($form)
    {
        $field_ids = $this->getFieldIdMap();
        $field_map = $this->get_field_map($form);

        if (isset($field_map[$field_ids['has_invitation_code']])) {

            $hasInvitationCode = rgpost('input_' . $field_ids['has_invitation_code']);

            if ($hasInvitationCode == 'Yes') {
                $inventory_manager = $this->session->get_lodge_room_inventory_manager();
                $invitation_code = sanitize_text_field(rgpost('input_' . $field_ids['invitation_code']));
                if (!empty($invitation_code)) {
                    $event_info = $inventory_manager->get_event_info($invitation_code);
                    if (!empty($event_info)) {
                        $_POST['input_' . $field_ids['event_name']] = $event_info->event_name;

                        $field_map[$field_ids['arrival_date']]->defaultValue = $event_info->blocking_start_date;
                        $field_map[$field_ids['departure_date']]->defaultValue = $event_info->blocking_end_date;
                        $_POST['input_' . $field_ids['arrival_date']] = $event_info->blocking_start_date;
                        $_POST['input_' . $field_ids['departure_date']] = $event_info->blocking_end_date;
                    }
                }
            }

            else {
                $field_map[$field_ids['invitation_code']]->defaultValue = '';
                $field_map[$field_ids['event_name']]->defaultValue = '';
            }
        }

        return $form;
    }

    public function handle_validation($validation_result)
    {
        $form = $validation_result['form'];
        $current_page = GFFormDisplay::get_source_page($form['id']);
        BookingLogger::debug("handle_form_validation - Current Page: $current_page");

        // A request can be sent without the form page.
        if (!is_user_logged_in()) {
            BookingLogger::warning('Booking refused: not logged in');
            $validation_result['is_valid'] = false;
            return $validation_result;
        }

        $field_map = $this->get_field_map($form);

        // Edit Entry
        if ($this->is_edit_request()) {
            $validation_result = $this->validate_editd_page($validation_result, $field_map);
        }
        // Final submission: the values of every page arrive again, so all pages
        // are checked again.
        elseif ($this->is_final_submission($form)) {
            $validation_result = $this->validate_page1($validation_result, $field_map);
            $validation_result = $this->validate_page2($validation_result, $field_map);
            $validation_result = $this->post_validate_page2($validation_result, $field_map);
            $validation_result = $this->validate_page3($validation_result, $field_map);
            $validation_result = $this->show_first_failed_page($validation_result);
        }
        // New Submission
        else {
            switch ($current_page) {
                case 1:
                    $validation_result = $this->validate_page1($validation_result, $field_map);
                    break;
                case 2:
                    $validation_result = $this->validate_page2($validation_result, $field_map);
                    $validation_result = $this->post_validate_page2($validation_result, $field_map);
                    break;
                default:
                    if ($current_page == $this->get_payment_page($form)) {
                        $validation_result = $this->validate_page3($validation_result, $field_map);
                    }
                    break;
            }
        }

        $validation_result = $this->update_is_valid($validation_result);

        return $validation_result;
    }

    /** Return the visitor to the first page that has an error. */
    private function show_first_failed_page($validation_result)
    {
        $pages = [];
        foreach ($validation_result['form']['fields'] as $field) {
            if ($field->failed_validation && !empty($field->pageNumber)) {
                $pages[] = (int) $field->pageNumber;
            }
        }
        if ($pages) {
            $validation_result['failed_validation_page'] = min($pages);
        }
        return $validation_result;
    }

    /** Hook for children to add post-page-2 validation (e.g. room availability check). */
    protected function post_validate_page2($validation_result, $field_map)
    {
        return $validation_result;
    }

    protected function validate_editd_page($validation_result, $field_map)
    {
        $validation_result = $this->validate_page1($validation_result, $field_map);
        $validation_result = $this->validate_page2($validation_result, $field_map);

        $validation_result = $this->update_is_valid($validation_result);
        if ($validation_result['is_valid']) {
            $validation_result = $this->rereserve_room($validation_result, $field_map);
        }

        return $validation_result;
    }

    // ---- ENTRY MANAGEMENT -----------------------------------------------------------------------------------------------------------------------------------

    public function handle_pre_update($entry, $original_entry)
    {
        $form_id = rgar($entry, 'form_id');
        $form_id = empty($form_id) ? rgar($original_entry, 'form_id') : $form_id;

        if ($form_id != $this->form_id) {
            return $entry;
        }

        $entry_id = $entry['id'];
        $field_ids = $this->getFieldIdMap();

        BookingLogger::info("handle_entry_updated - Entry ID: $entry_id");

        if (!empty($this->new_journal_id)) {
            $entry[$field_ids['journal_id']] = $this->new_journal_id;
        }

        return $entry;
    }

    public function handle_entries_deleted_or_trashed($entry_ids, $status): void
    {
        if ($status !== 'trash' || empty($entry_ids) || !is_array($entry_ids)) {
            return;
        }

        foreach ($entry_ids as $entry_id) {
            $this->maybe_cancel_reservation_on_trash((int) $entry_id, 'gform_delete_entries');
        }
    }

    public function handle_entry_property_updated($entry_id, $property_name, $value): void
    {
        if ($property_name === 'status' && $value === 'trash') {
            $this->maybe_cancel_reservation_on_trash((int) $entry_id, 'gform_post_update_entry_property');
        }
    }

    protected function maybe_cancel_reservation_on_trash(int $entry_id, string $source): void
    {
        BookingLogger::info("[$source] Processing cancel-on-trash for entry ID: $entry_id");

        if ($entry_id <= 0) {
            return;
        }

        $entry = GFAPI::get_entry($entry_id);
        if (is_wp_error($entry) || empty($entry)) {
            return;
        }

        if ((int) rgar($entry, 'form_id') !== (int) $this->form_id) {
            return;
        }

        $field_ids = $this->getFieldIdMap();
        $journal_id = rgar($entry, $field_ids['journal_id']);

        if (empty($journal_id)) {
            BookingLogger::warning("[$source] Skip cancel: entry $entry_id has no journal_id");
            return;
        }

        $current_status = rgar($entry, $field_ids['status']);
        if (!empty($current_status) && strtolower((string) $current_status) === 'cancelled') {
            BookingLogger::warning("[$source] Skip cancel: entry $entry_id already cancelled");
            return;
        }

        $ok = $this->handle_entry_deletion($entry_id);
        BookingLogger::info("[$source] Cancel-on-trash for entry $entry_id => " . ($ok ? 'OK' : 'FAILED'));
    }

    // ---- SHARED UTILITY (additional) ------------------------------------------------------------------------------------------------------------------------

    protected function getRoomSpecifications(): array
    {
        $lodge_id = $this->get_lodge_id();
        $rooms = $this->session->get_lodge_room_inventory_manager()->get_room_types($lodge_id);
        $spec = array_column($rooms, 'room_capacity', 'type');
        return $spec;
    }

    protected function _calculate_disacount_value($total, $subtotal, $adjustment)
    {
        $numeric_total = to_float($total);
        $numeric_subtotal = to_float($subtotal);
        $numeric_adjustment = to_float($adjustment);
        $result = $numeric_total - $numeric_subtotal + $numeric_adjustment;
        return $result;
    }

    // ----------- CHILD CLASSES MUST DEFINE/OVERRIDE BELOW ----------------------------------------------------------------------------
    abstract protected function getFieldIdMap(): array;
    abstract protected function getPersonFieldIdMap(): array;
    abstract protected function handle_form_pre_rendering_page3($form);
    abstract protected function compose_confirmation_message($entry, $template): string;
    abstract protected function validate_page1($validation_result, $field_map);
    abstract protected function validate_page2($validation_result, $field_map);
    abstract protected function validate_page3($validation_result, $field_map);
    abstract protected function rereserve_room($validation_result, $field_map);
}
