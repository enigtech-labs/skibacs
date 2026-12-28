<?php

use function skibacs\lodge\core\to_float;
use function skibacs\lodge\core\format_currency;

class GravityWinterBooking extends GravityBooking
{

    private $error_message = null;

    public function __construct($session)
    {
        $lodge_id = 99; // 99-winter, 100-summer
        parent::__construct($session, 'winter_booking', $lodge_id);
    }


    public function enqueue_scripts(): void
    {
        BookingLogger::debug('enqueue_scripts for GravityWinterBooking');

        // Get the person field IDs using the lazy initialization method
        $person_field_ids = $this->getPersonFieldIdMap();

        // Get room specifications
        $room_specifications = $this->getRoomSpecifications();

        // Enqueue the script
        $script_path = SLB_PLUGIN_DIR . 'asset/js/gf-winter-booking.js';
        wp_enqueue_script('gf-winter-booking', SLB_PLUGIN_URL . 'asset/js/gf-winter-booking.js', array('jquery', 'gform_gravityforms'), filemtime($script_path), true);

        // Localize script with additional data
        wp_localize_script('gf-winter-booking', 'gform_custom_script_vars', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'lodge_id' => $this->get_lodge_id(),
            'form_id' => $this->form_id,
            'person_field_ids' => $person_field_ids,
            'room_specifications' => $room_specifications,
            'error_message' => $this->error_message,
        ));
    }

    /**
     * Register hooks for this booking form.
     *
     * Goal: when a booking entry is moved to Trash (soft delete), also release
     * the reserved inventory (unreserve) and mark the entry as cancelled.
     *
     * GravityAbstract already hooks `gform_delete_entry` (hard delete). Here we
     * additionally hook "trash" paths.
     */
    protected function register_hooks(): void
    {
        parent::register_hooks();

        // GravityView: when GV is configured to use Trash mode, it fires a dedicated hook.
        // Signature varies by version; first arg is always the entry ID.
        add_action('gravityview/delete-entry/trashed', [$this, 'handle_gravityview_entry_trashed'], 10, 99);
    }


    protected function handle_form_pre_rendering_page3($form)
    {

        $field_ids = $this->getFieldIdMap();
        $field_map = $this->get_field_map($form);

        // Calculate the subtotal
        $subtotal = $this->calculateSubtotal();
        $field_id = $field_ids['subtotal'];
        $field_map[$field_id]->defaultValue = $subtotal;
        $_POST['input_' . $field_id] = $subtotal;

        // Calculate the discount amount
        // $coupon_code = sanitize_text_field(rgpost('input_' . $field_ids['coupon_code']));
        // if ( !empty($coupon_code) ) {
        //     $coupon = new WC_Coupon( $coupon_code );
        //     $discount = 0;

        //     if ( $coupon->is_valid() ) {
        //         $discount = -abs($coupon->get_amount());
        //         $field_id = $field_ids['discount'];
        //         $field_map[$field_id]->defaultValue = $discount;
        //         $_POST['input_' . $field_id] = $discount;
        //     }
        // }

        // hide offline_payment field if not admin
        if (!current_user_can('administrator')) {
            $field_map[$field_ids['offline_payment']]->visibility = 'hidden';
        }

        return $form;
    }

    /** Populate dynamic choices for both room selection and final submission. */
    public function handle_pre_validation($form)
    {
        $current_page = \GFFormDisplay::get_source_page($form['id']);
        if ($current_page >= 2) {
            $form = $this->populate_room_type_dropdown($form);
        }
        return parent::handle_pre_validation($form);
    }

    /** Override: add room availability check after page 2 validation. */
    protected function post_validate_page2($validation_result, $field_map)
    {
        return $this->validate_room_availability($validation_result, $field_map);
    }

    protected function enforce_server_values(): void
    {
        // The minimum charge and the party size depend on the room.
        $field_ids = $this->getFieldIdMap();
        $room_type = rgpost('input_' . $field_ids['room_type']);
        $_POST['input_' . $field_ids['room_capacity']] = (string) (int) ($this->getRoomSpecifications()[$room_type] ?? 0);

        // Only the stated guests are priced, so no others may be stored.
        $is_hostel = stripos($room_type, 'hostel') !== false;
        $persons = (int) rgpost('input_' . $field_ids['number_of_persons']);
        foreach ($this->getPersonFieldIdMap() as $index => $person_fields) {
            $is_priced = $is_hostel ? $index === 0 : $index >= 1 && $index <= $persons;
            if (!$is_priced) {
                foreach ($person_fields as $field_id) {
                    unset($_POST["input_$field_id"]);
                }
            }
        }

        parent::enforce_server_values();
    }

    protected function calculate_server_subtotal(): ?float
    {
        return $this->calculateSubtotal();
    }

    protected function validate_page1($validation_result, $field_map)
    {

        // Check Event ID / invitation_code
        {
            $field_ids = $this->getFieldIdMap();
            $hasInvitationCode = rgpost('input_' . $field_ids['has_invitation_code']);
            if ($hasInvitationCode == "Yes") {
                $field_id = $field_ids['invitation_code'];
                $invitation_code = sanitize_text_field(rgpost("input_" . $field_id));

                if (empty($invitation_code)) {
                    $field_map[$field_id]->failed_validation = true;
                    $field_map[$field_id]->validation_message = 'This field is required!';
                } else {
                    $inventory_manager = $this->session->get_lodge_room_inventory_manager();
                    $event_info = $inventory_manager->get_event_info($invitation_code);
                    if (empty($event_info)) {
                        $field_map[$field_id]->failed_validation = true;
                        $field_map[$field_id]->validation_message = 'Invalid event ID!';
                    }
                }
            }
        }

        return $validation_result;
    }

    protected function validate_page2($validation_result, $field_map)
    {

        // Get Inventory Manager
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();

        // Get the field ID map
        $field_ids = $this->getFieldIdMap();

        // Room Type field validation
        {
            // get room capacity
            $room_capacity = rgpost('input_' . $field_ids['room_capacity']);

            // room type
            $field_id = $field_ids['room_type'];
            $room_type = rgpost('input_' . $field_ids['room_type']);
            $field_map[$field_id]->failed_validation = empty($room_type) || empty($room_capacity);
            if ($field_map[$field_id]->failed_validation) {
                $field_map[$field_id]->validation_message = 'Please select a room type!';
            }

            $room_capacity = $room_capacity ? intval($room_capacity) : 0;
            $is_hostel = stripos($room_type, 'hostel') !== false;

            if ($room_capacity <= 0) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'Room capacity cannot be 0 or negative!';
            }
        }


        // Check Number of Persons
        {
            $field_id = $field_ids['number_of_persons'];  // Using fieldid_map for Number of Persons field ID
            $number_of_persons = rgpost("input_" . $field_id);
            $number_of_persons = $number_of_persons ? intval($number_of_persons) : 0;

            // Set the number of persons to 1 if the room is a hostel
            if ($is_hostel) {
                $number_of_persons = 1;
            }

            // Validate the number of persons against the room capacity
            if ($number_of_persons > $room_capacity) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'Number of persons must be less than or equal to room capacity!';
            } elseif ($number_of_persons <= 0) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'Number of persons cannot be zero or negative!';
            } elseif ($number_of_persons * 2 < $room_capacity) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'Number of persons must be equal or greater than half the room capacity!';
            }
        }

        // Check if the person fields are filled out
        {
            $validate_person_field = function ($person_field_ids, $start, $end) use ($field_map) {
                for ($i = $start; $i < $end; $i++) {
                    foreach ($person_field_ids[$i] as $field_id) {
                        if (empty(rgpost("input_$field_id"))) {
                            $field_map[$field_id]->failed_validation = true;
                            $field_map[$field_id]->validation_message = 'This field is required!';
                        }
                    }
                }
            };

            $person_field_ids = $this->getPersonFieldIdMap();
            if ($is_hostel) {
                // Validate only the first person
                $validate_person_field($person_field_ids, 0, 1);
            } else {
                // Validate elements starting from the second up to the number of persons
                $items = min($number_of_persons, count($person_field_ids)); // Ensure we don't exceed available fields
                $validate_person_field($person_field_ids, 1, $items + 1);
            }
        }

        // Check the arrival and departure dates
        $arrival_date = rgpost('input_' . $field_ids['arrival_date']);
        $departure_date = rgpost('input_' . $field_ids['departure_date']);
        $arrival_date = date('Y-m-d', strtotime($arrival_date));
        $departure_date = date('Y-m-d', strtotime($departure_date));
        if ($arrival_date >= $departure_date) {
            $field_id = $field_ids['departure_date'];
            $field_map[$field_id]->failed_validation = true;
            $field_map[$field_id]->validation_message = 'Departure date must be after arrival date!';
        }

    // Cutoff: 12:00 PM (noon) the day before arrival.
    // Only administrators can book after the cutoff.
    if ( ! current_user_can('administrator') ) {

        // Use WP/site timezone
        $now_ts = current_time('timestamp'); // respects WP timezone

        // arrival_date is expected to be Y-m-d (e.g. 2026-01-15)
        $cutoff_ts = strtotime($arrival_date . ' -1 day 12:00'); // noon the day before

        $field_id = $field_ids['arrival_date'];

        BookingLogger::debug(sprintf(
            "Cutoff TS: %s (%s), Now TS: %s (%s), Check(now>=cutoff): %s",
            $cutoff_ts,
            date('Y-m-d H:i:s', $cutoff_ts),
            $now_ts,
            date('Y-m-d H:i:s', $now_ts),
            ($now_ts >= $cutoff_ts ? 'true' : 'false')
        ));

        if ( $now_ts >= $cutoff_ts ) {
            $field_map[$field_id]->failed_validation  = true;
            $field_map[$field_id]->validation_message = 'The cut-off time (12:00 PM the day before arrival) for reservations has passed!';
        } else {
            $field_map[$field_id]->failed_validation = false;
        }
    }


        // Check if the arrival and departure dates are within the event period
        $invitation_code = sanitize_text_field(rgpost("input_" . $field_ids['invitation_code']));
        $event_info = $inventory_manager->get_event_info($invitation_code);
        if (!empty($event_info)) {
            $event_start_date = $event_info->blocking_start_date;
            $event_end_date = $event_info->blocking_end_date;

            if ($arrival_date < $event_start_date) {
                $field_id = $field_ids['arrival_date'];
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = "Arrival date must be within the event period! ($event_start_date - $event_end_date)";
            }

            if ($departure_date > $event_end_date) {
                $field_id = $field_ids['departure_date'];
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = "Departure date must be within the event period! ($event_start_date - $event_end_date)";
            }
        }

        // find out duplicated names and mark them
        $partyMembers = $this->get_party_members();
        $name_map = [];
        foreach ($partyMembers as $index => $member) {
            $name = strtolower($member['name']);
            if (isset($name_map[$name])) {
                $field_id = $member['name_fid'];
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'Duplicated name!';
            } else {
                $name_map[$name] = true;
            }
        }

        // Sponsor field cannot be empty if all the party members are non-members
        // $partyMembers = $this->get_party_members();
        // $is_all_non_members = count(array_filter($partyMembers, function($member) {
        //     return strtolower($member['membership']) == 'non-member';
        // })) == count($partyMembers);
        // if ($is_all_non_members) {
        //     $field_id = $field_ids['sponsor'];
        //     $sponsor = sanitize_text_field(rgpost("input_" . $field_id));
        //     if (empty($sponsor)) {
        //         $field_map[$field_id]->failed_validation = true;
        //         $field_map[$field_id]->validation_message = 'A SKIBACS sponsor must be present if all party members are non-members!';
        //     }
        // }

        // Check if the coupon code is valid
        // $validation_result = $this->validate_coupon($validation_result, $field_map);

        // list all the failed fields  (*)(*)
        $this->log_failed_fields($field_map);

        return $validation_result;
    }


    private function validate_room_availability($validation_result, $field_map)
    {

        $field_ids = $this->getFieldIdMap();
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();

        // Get the field values
        $lodge_id = $this->get_lodge_id();
        $arrival_date = rgpost('input_' . $field_ids['arrival_date']);
        $departure_date = rgpost('input_' . $field_ids['departure_date']);
        $room_type = rgpost('input_' . $field_ids['room_type']);
        $invitation_code = rgpost('input_' . $field_ids['invitation_code']);

        // Check if the room is available
        $is_available = count($inventory_manager->get_available_room($lodge_id, $arrival_date, $departure_date, $room_type, $invitation_code)) > 0;
        if (!$is_available) {
            $field_id = $field_ids['room_type'];
            $field_map[$field_id]->failed_validation = true;
            $field_map[$field_id]->validation_message = 'The room is not available!';
        }

        return $validation_result;
    }

    protected function validate_page3($validation_result, $field_map)
    {

        BookingLogger::debug('handle_form_validation_page3');

        $field_ids = $this->getFieldIdMap();

        // workaround for discount field validation
        $field_id = $field_ids['discount'];
        $field_map[$field_id]->failed_validation = false;

        // workaround for adjustment field validation
        $field_id = $field_ids['adjustment'];
        $field_map[$field_id]->failed_validation = false;

        return $validation_result;
    }

    public function handle_pre_submission($form)
    {
        // Reserve the room
        $this->reserve_room();
    }


    private function reserve_room()
    {
        // Get the field ID map (assuming you have a method or variable for this)
        $field_ids = $this->getFieldIdMap();

        $entry_id = 0;

        // Get the current user
        $user = wp_get_current_user()->data;
        $requester_id = "{$user->display_name} ({$user->user_login})";

        // Get the submitted values using the field ID map
        $invitation_code = rgpost("input_" . $field_ids['invitation_code']);
        $arrival_date = rgpost("input_" . $field_ids['arrival_date']);
        $departure_date = rgpost("input_" . $field_ids['departure_date']);
        $room_type = rgpost('input_' . $field_ids['room_type']); // Using fieldid_map for Room Type
        $lodge_id = $this->get_lodge_id();

        // Compose the note
        $note = $this->compose_note();

        // Reserve the room
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $journal_id = $inventory_manager->reserve($lodge_id, $room_type, $arrival_date, $departure_date, 1, $requester_id, $entry_id, $invitation_code, $note);

        // Store the journal_id into the form submission (if needed, save in a hidden field)
        $_POST['input_' . $field_ids['journal_id']] = $journal_id;
        BookingLogger::info("Reserving a room - Arrival Date: $arrival_date, Departure Date: $departure_date, Room Type: $room_type, Invitation Code: $invitation_code, Journal ID: $journal_id");

        // Update entry status before submission
        if ($journal_id !== false) {
            $_POST['input_' . $field_ids['status']] = 'reserved';
        } else {
            $_POST['input_' . $field_ids['status']] = 'failed';
        }
    }

    public function handle_post_submission($entry, $form): void
    {
        BookingLogger::debug('handle_post_submission');

        // Add entry_id into journal
        $field_ids = $this->getFieldIdMap();
        $entry_id = $entry['id'];
        $journal_id = rgar($entry, $field_ids['journal_id']);
        $transaction_id = rgar($entry, 'transaction_id');
        $this->session->get_lodge_room_inventory_manager()->_fix_journal($journal_id, $entry_id);

        // update payment status
        if (!empty($transaction_id)) {
            $entry[$field_ids['status']] = 'paid';
        }
        $result = GFAPI::update_entry($entry);

        if (is_wp_error($result)) {
            BookingLogger::error('Error updating entry: ' . $result->get_error_message());
        }
    }


    protected function compose_confirmation_message($entry, $template): string
    {
        $field_ids = $this->getFieldIdMap();

        // Resolve the entry author (works during webhook; no wp_get_current_user dependency)
        $user = $this->get_entry_user($entry);
        $lastname = strtolower($user->last_name ?? '');
        $entry_id = $entry['id'];
        $confirmation_number = "$entry_id-$lastname";
        $first_name = $user->first_name ?? '';

        // Get the entry details
        $created_at = $entry['date_created'];
        $created_at = date('Y-m-d H:i:s', strtotime($created_at));
        $room_type = rgar($entry, $field_ids['room_type']);
        $arrival_date = rgar($entry, $field_ids['arrival_date']);
        $departure_date = rgar($entry, $field_ids['departure_date']);
        $season = rgar($entry, $field_ids['season']);
        $subtotal = rgar($entry, $field_ids['subtotal']);
        $price = $subtotal;
        $adjustment = rgar($entry, $field_ids['adjustment']);
        $adjustment = format_currency($adjustment);
        $total = rgar($entry, $field_ids['total']);
        $total = format_currency($total);
        $discount = format_currency($this->_calculate_disacount_value($total, $subtotal, $adjustment));
        $phone = rgar($entry, $field_ids['phone']);

        // Address
        $address_field_id = $field_ids['address'];
        $street_address = rgar($entry, $address_field_id . '.1'); // Street Address
        $street_address2 = rgar($entry, $address_field_id . '.2'); // Street Address Line 2
        $city = rgar($entry, $address_field_id . '.3'); // City
        $state = rgar($entry, $address_field_id . '.4'); // State
        $zip = rgar($entry, $address_field_id . '.5'); // ZIP Code
        $country = rgar($entry, $address_field_id . '.6'); // Country
        $full_address = $street_address . ' ' . $street_address2 . ', ' . $city . ', ' . $state . ' ' . $zip . ', ' . $country;

        // Read party members from the saved entry
        $partyMembers = $this->get_party_members($entry);
        $guests = '<br /><ul>';
        foreach ($partyMembers as $member) {
            $guests .= '<li>' . htmlspecialchars($member['name']) . '</li>';
        }
        $guests .= '</ul>';

        // Minimum Charge Verbage — uses calculateSubtotal which now reads from entry
        $this->calculateSubtotal($entry);
        $minimum_charge = $_POST['minimum_daily_charge'];
        $room_charge = $_POST['daily_charge'];
        if ($minimum_charge >= $room_charge) {
            $price = $price . '*';
            $minimum_charge_msg = '<br/><br/>* The total price reflects the minimum room fee policy, which ensures that the cost covers the equivalent of half the room’s capacity at the adult rate.';
        } else {
            $minimum_charge_msg = '';
        }


        // Replace the placeholders in the confirmation message
        $replacements = [
            ['[[FirstName]]', htmlspecialchars((string) $first_name)],
            ['[[ConfirmationNumber]]', htmlspecialchars((string) $confirmation_number)],
            ['[[EntryID]]', $entry_id],
            ['[[CreatedAt]]', $created_at],
            ['[[RoomType]]', htmlspecialchars((string) $room_type)],
            ['[[Season]]', htmlspecialchars((string) $season)],
            ['[[ArrivalDate]]', htmlspecialchars((string) $arrival_date)],
            ['[[DepartureDate]]', htmlspecialchars((string) $departure_date)],
            ['[[Guests]]', $guests],
            ['[[Price]]', htmlspecialchars((string) $price)],
            ['[[SubTotal]]', htmlspecialchars((string) $subtotal)],
            ['[[Discount]]', $discount],
            ['[[Adjustment]]', $adjustment],
            ['[[Total]]', $total],
            ['[[CreditCardName]]', ''],
            ['[[Address]]', htmlspecialchars((string) $full_address)],
            ['[[Phone]]', htmlspecialchars((string) $phone)],
            ['[[MinimumChargePolicy]]', $minimum_charge_msg],
        ];

        // Replace placeholders in the template
        $message = $template;
        foreach ($replacements as $replacement) {
            $message = str_replace($replacement[0], $replacement[1], $message);
        }
        return $message;
    }




    protected function rereserve_room($validation_result, $field_map)
    {
        $entry_id = $this->get_entry_id();
        $lodge_id = $this->get_lodge_id();
        $field_ids = $this->getFieldIdMap();
        $journal_id = $this->get_stored_journal_id();
        $requester_id = wp_get_current_user()->user_login;

        $arrival_date = rgpost('input_' . $field_ids['arrival_date']);
        $departure_date = rgpost('input_' . $field_ids['departure_date']);
        $room_type = rgpost('input_' . $field_ids['room_type']);
        $invitation_code = rgpost('input_' . $field_ids['invitation_code']);
        $note = $this->compose_note();

        // Build a single reservation request array
        $reservation_requests = [
            [
                'lodge_id' => $lodge_id,
                'room_type' => $room_type,
                'arrival_date' => $arrival_date,
                'departure_date' => $departure_date,
                'quantity' => 1,
                'entry_id' => $entry_id,
                'invitation_code' => $invitation_code,
                'note' => $note,
            ]
        ];

        // Prepare unreserve_journal_ids
        $unreserve_journal_ids = [];
        if (!empty($journal_id)) {
            $unreserve_journal_ids[] = $journal_id;
        }

        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        error_clear_last();

        /** @var LBRetVal $result */
        $result = $inventory_manager->batch_reserve($requester_id, $reservation_requests, $unreserve_journal_ids);

        if ($result->success) {
            $journal_ids = $result->value;
            $new_journal_id = !empty($journal_ids) ? $journal_ids[0] : null;
            BookingLogger::info("Reservation updated successfully for entry ID: $entry_id, Journal ID: $new_journal_id, Requester ID: $requester_id");
            $this->new_journal_id = $new_journal_id;
        } else {
            $error_message = $result->error;
            BookingLogger::error("Reservation update failed for entry ID: $entry_id, Journal ID: $journal_id, Requester ID: $requester_id - Error: $error_message");
            $validation_result['is_valid'] = false;

            // Mark all the main fields as failed validation
            foreach (['departure_date', 'arrival_date', 'room_type'] as $field) {
                $field_id = $field_ids[$field];
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = $error_message;
            }
            GFCommon::add_error_message($error_message);
        }

        return $validation_result;
    }



    /**
     * GravityView: entry trashed from frontend (when GV is in trash mode).
     * Hook signature differs across versions, so we accept variadic args.
     */
    public function handle_gravityview_entry_trashed(...$args): void
    {
        $entry_id = isset($args[0]) ? (int) $args[0] : 0;
        if ($entry_id > 0) {
            $this->maybe_cancel_reservation_on_trash($entry_id, 'gravityview/delete-entry/trashed');
        }
    }

    public function handle_entry_deletion($entry_id)
    {

        BookingLogger::info("Reservation cancelled for entry ID: $entry_id");

        // Retrieve the field ID map
        $field_ids = $this->getFieldIdMap();

        // Retrieve the entry details
        $requester_id = wp_get_current_user()->user_login;
        $entry = GFAPI::get_entry($entry_id);
        $journal_id = rgar($entry, $field_ids['journal_id']);
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();

        // Cancel the reservation
        $success = $inventory_manager->unreserve($requester_id, $journal_id);

        if ($success) {
            $res = GFAPI::update_entry_field($entry_id, $field_ids['status'], 'cancelled');  // Status field id from fieldid_map
            BookingLogger::info("Reservation cancelled successfully for entry ID: $entry_id, Journal ID: $journal_id, Requester ID: $requester_id, Result: $res");
        }

        return $success;
    }

    protected function alter_dropdown_label($form)
    {
        return $this->populate_room_type_dropdown($form);
    }

    private function populate_room_type_dropdown($form)
    {

        // Get the field ID map
        $entry_id = $this->get_entry_id();
        $field_ids = $this->getFieldIdMap();
        $field_map = $this->get_field_map($form);

        // Get dates and invitation code
        if (!empty($entry_id)) {
            // Get the values from the entry
            $entry = GFAPI::get_entry($entry_id);
            $arrival_date = rgar($entry, $field_ids['arrival_date']);
            $departure_date = rgar($entry, $field_ids['departure_date']);
            $invitation_code = rgar($entry, $field_ids['invitation_code']);
            $journal_id = rgar($entry, $field_ids['journal_id']);
            $selected_room = rgar($entry, $field_ids['room_type']);
        } else {
            // Get the values from the form submission
            $arrival_date = rgpost('input_' . $field_ids['arrival_date']);
            $departure_date = rgpost('input_' . $field_ids['departure_date']);
            $invitation_code = rgpost('input_' . $field_ids['invitation_code']);
            $journal_id = rgpost('input_' . $field_ids['journal_id']);
            $selected_room = rgpost('input_' . $field_ids['room_type']);
        }

        // Get the available rooms for the specified lodge and dates
        $choices = $this->get_available_rooms($arrival_date, $departure_date, $invitation_code, $journal_id);
        foreach ($choices as &$choice) {
            $choice['isSelected'] = $selected_room !== '' && $choice['value'] === $selected_room;
        }
        unset($choice);
        $field_map[$field_ids['room_type']]->choices = $choices;

        return $form;
    }

    private function calculatePartialSubtotal($start, $end, $entry = null)
    {
        $person_field_ids = $this->getPersonFieldIdMap();
        $pricing = $this->getPricing();
        $end = min($end, count($person_field_ids)); // Ensure we don't exceed available fields

        $total = 0;

        for ($i = $start; $i < $end; $i++) {
            $personFields = $person_field_ids[$i];
            if ($entry !== null) {
                $name = rgar($entry, $personFields[0]);
                $childOrAdult = rgar($entry, $personFields[1]);
                $membership = rgar($entry, $personFields[2]);
            } else {
                $name = rgpost("input_" . $personFields[0]);
                $childOrAdult = rgpost("input_" . $personFields[1]);
                $membership = rgpost("input_" . $personFields[2]);
            }

            if (!empty($name) && !empty($childOrAdult) && !empty($membership)) {
                $personType = strtolower($childOrAdult) === 'adult' ? 'adult' : 'child';
                $membershipType = strtolower($membership) === 'member' ? 'member' : 'non_member';
                $price = $pricing[$membershipType][$personType];
                $total += $price;
            }
        }

        return $total;
    }


    private function calculateSubtotal($entry = null): float
    {
        // Get the field ID map
        $field_ids = $this->getFieldIdMap();

        if ($entry !== null) {
            $room_type = rgar($entry, $field_ids['room_type']);
        } else {
            $room_type = rgpost('input_' . $field_ids['room_type']);
        }
        $is_hostel = stripos($room_type, 'hostel') !== false;

        // day rate
        if ($is_hostel) {
            // Calculate for only the first person if it's a hostel
            $subtotal = $this->calculatePartialSubtotal(0, 1, $entry);
        } else {
            // Extract the number of persons using the mapped field ID
            if ($entry !== null) {
                $number_of_persons = rgar($entry, $field_ids['number_of_persons']);
            } else {
                $number_of_persons = rgpost('input_' . $field_ids['number_of_persons']);
            }
            $number_of_persons = $number_of_persons ? intval($number_of_persons) : 0;
            $subtotal = $this->calculatePartialSubtotal(1, $number_of_persons + 1, $entry);
        }
        $_POST['daily_charge'] = $subtotal;

        // Daily minimum room charge
        if ($entry !== null) {
            $capacity = rgar($entry, $field_ids['room_capacity']);
        } else {
            $capacity = rgpost('input_' . $field_ids['room_capacity']);
        }
        $pricing = $this->getPricing();
        $minimum_charge = $capacity * $pricing['member']['adult'] / 2;
        $_POST['minimum_daily_charge'] = $minimum_charge;

        if (!$is_hostel && $subtotal < $minimum_charge) {
            BookingLogger::debug("calculateSubtotal - Subtotal: $subtotal, Minimum Charge: $minimum_charge");
            $subtotal = $minimum_charge;
        }

        // Calculate the total amount with the number of days
        if ($entry !== null) {
            $arrival_str = rgar($entry, $field_ids['arrival_date']);
            $departure_str = rgar($entry, $field_ids['departure_date']);
        } else {
            $arrival_str = rgpost('input_' . $field_ids['arrival_date']);
            $departure_str = rgpost('input_' . $field_ids['departure_date']);
        }
        $arrival_date = new DateTime($arrival_str ?: 'now');
        $departure_date = new DateTime($departure_str ?: 'now');
        $diff = date_diff($arrival_date, $departure_date);
        $total = $subtotal * $diff->days;
        BookingLogger::debug("calculateSubtotal - Subtotal: $subtotal, Total: $total, number_of_days: {$diff->days}");
        return $total;
    }

    # get a list of party members, membership status, and child/adult status
    // protected function get_party_members(): array {
    //     $person_field_ids = $this->getPersonFieldIdMap();
    //     $end = count($person_field_ids); // Ensure we don't exceed available fields

    //     $partyMembers = [];

    //     for ($i = 0; $i < $end; $i++) {
    //         $personFields = $person_field_ids[$i];
    //         $name = rgpost("input_" . $personFields[0]); // Get value for "Name"
    //         $childOrAdult = rgpost("input_" . $personFields[1]); // Get value for "Child or Adult"
    //         $membership = rgpost("input_" . $personFields[2]); // Get value for "Membership"

    //         if (!empty($name) && !empty($childOrAdult) && !empty($membership)) {
    //             $partyMembers[] = [
    //                 'name' => $name,
    //                 'name_fid' => $personFields[0],
    //                 'child_or_adult' => $childOrAdult,
    //                 'membership' => $membership
    //             ];
    //         }
    //     }

    //     return $partyMembers;
    // }




    protected function getFieldIdMap(): array
    {
        static $fieldid_map = null;
        if ($fieldid_map === null) {
            $fieldid_map = [
                'has_invitation_code' => 73,
                'invitation_code' => 1,
                'event_name' => 33,
                'arrival_date' => 4,
                'departure_date' => 5,
                'room_type' => 6,
                'room_capacity' => 71,
                'number_of_persons' => 9,
                'person_name' => 17,
                'season' => 21,
                'status' => 24,
                'journal_id' => 38,
                'email' => 76,
                'phone' => 77,
                'coupon_code' => 89,
                'discount' => 81,
                'subtotal' => 66,
                'total' => 64,
                'note' => 39,
                'address' => 67,
                'adjustment' => 86,
                'person_1_name' => 10,
                'offline_payment' => 83,
                'confirmation' => 88,
                'progress_bar' => 72,
                'license_plate' => 90,
                'sponsor' => 91,
            ];
        }
        return $fieldid_map;
    }

    protected function getPersonFieldIdMap(): array
    {
        static $person_fieldid_map = null;
        if ($person_fieldid_map === null) {
            $person_fieldid_map = [
                [17, 19, 20], // Hostel Person : [name, child_or_adult, membership]
                [10, 11, 12], // Person 1: [name, child_or_adult, membership]
                [13, 14, 15], // Person 2: [name, child_or_adult, membership]
                [27, 28, 29], // Person 3: [name, child_or_adult, membership]
                [30, 31, 32], // Person 4: [name, child_or_adult, membership]
                [43, 44, 45], // Person 5: [name, child_or_adult, membership]
                [49, 53, 58], // Person 6: [name, child_or_adult, membership]
                [46, 52, 57], // Person 7: [name, child_or_adult, membership]
                [48, 51, 56], // Person 8: [name, child_or_adult, membership]
                [47, 50, 55], // Person 9: [name, child_or_adult, membership]
            ];
        }

        return $person_fieldid_map;
    }


}

?>