<?php

use function skibacs\lodge\core\to_float;
use function skibacs\lodge\core\format_currency;

class GravitySummerBooking extends GravityBooking
{

    private $error_message = null;

    public function __construct($session)
    {
        $lodge_id = 100; // 99-winter, 100-summer
        parent::__construct($session, 'summer_booking', $lodge_id);
    }

    public function enqueue_scripts(): void
    {
        BookingLogger::debug('enqueue_scripts for GravitySummerBooking');

        // Get the person field IDs using the lazy initialization method
        $person_field_ids = $this->getPersonFieldIdMap();

        // Get room specifications
        $room_specifications = $this->getRoomSpecifications();

        // Enqueue the script
        $script_path = SLB_PLUGIN_DIR . 'asset/js/gf-summer-booking.js';
        wp_enqueue_script('gf-summer-booking', SLB_PLUGIN_URL . 'asset/js/gf-summer-booking.js', array('jquery', 'gform_gravityforms'), filemtime($script_path), true);

        // Localize script with additional data
        wp_localize_script('gf-summer-booking', 'gform_custom_script_vars', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'lodge_id' => $this->get_lodge_id(),
            'form_id' => $this->form_id,
            'person_field_ids' => $person_field_ids,
            'room_specifications' => $room_specifications,
            'error_message' => $this->error_message,
        ));
    }


    protected function handle_form_pre_rendering_page3($form)
    {

        $field_ids = $this->getFieldIdMap();
        $field_map = $this->get_field_map($form);

        // Calculate the subtotal
        $subtotal = $this->calculateSubtotal()['total'];
        $field_id = $field_ids['subtotal'];
        $field_map[$field_id]->defaultValue = $subtotal;
        $_POST['input_' . $field_id] = $subtotal;

        // hide offline_payment field if not admin
        if (!current_user_can('administrator')) {
            $field_map[$field_ids['offline_payment']]->visibility = 'hidden';
        }

        return $form;
    }


    protected function calculate_server_subtotal(): ?float
    {
        return (float) $this->calculateSubtotal()['total'];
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

        // Get the number of persons
        $field_id = $field_ids['number_of_persons'];  // Using fieldid_map for Number of Persons field ID
        $number_of_persons = rgpost("input_" . $field_id);
        $number_of_persons = $number_of_persons ? intval($number_of_persons) : 0;

        // Check if the person fields are filled out
        $female_count = 0;
        $male_count = 0; {
            $person_field_ids = $this->getPersonFieldIdMap();
            $items = min($number_of_persons, count($person_field_ids)); // Ensure we don't exceed available fields

            for ($i = 0; $i < $items; $i++) {
                foreach ($person_field_ids[$i] as $field_id) {
                    if (empty(rgpost("input_$field_id"))) {
                        $field_map[$field_id]->failed_validation = true;
                        $field_map[$field_id]->validation_message = 'This field is required!';
                    }
                }

                $gender_field_id = $person_field_ids[$i][3];
                $gender = rgpost("input_$gender_field_id");
                if (stripos($gender, 'female') !== false)
                    $female_count += 1;
                if (stripos($gender, 'male') !== false)
                    $male_count += 1;
            }
        }

        // Check Number of Persons
        {
            $arrival_date = rgpost('input_' . $field_ids['arrival_date']);
            $departure_date = rgpost('input_' . $field_ids['departure_date']);
            $invitation_code = sanitize_text_field(rgpost("input_" . $field_ids['invitation_code']));
            $room_inventory = $this->get_room_inventory($arrival_date, $departure_date, $invitation_code);

            // sum the available rooms in $available_rooms
            $total_available = 0;
            $female_hostel_available = 0;
            $male_hostel_available = 0;

            foreach ($room_inventory as $room) {
                $available = (int) $room['available_rooms'];
                $type = $room['type'];

                $total_available += $available;
                if (stripos($type, 'female') !== false)
                    $female_hostel_available += $available;
                if (stripos($type, 'male') !== false)
                    $male_hostel_available += $available;
            }

            // Validate the number of persons field
            $field_id = $field_ids['number_of_persons'];
            if (empty($number_of_persons)) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'This field is required!';
            } elseif ($number_of_persons <= 0) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'Number of persons cannot be zero or negative!';
            } elseif ($number_of_persons > $total_available) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = "Number of persons ($number_of_persons) exceeds available rooms ($total_available)!";
            } elseif ($female_count > $female_hostel_available) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = "Number of female persons ($female_count) exceeds available female hostel beds ($female_hostel_available)!";
            } elseif ($male_count > $male_hostel_available) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = "Number of male persons ($male_count) exceeds available male hostel beds ($male_hostel_available)!";
            } else {
                $field_map[$field_id]->failed_validation = false;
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

        // Check cut-off date, which is 24 hours before the arrival date. Only administrators can book after the cut-off date
        if (!current_user_can('administrator')) {
            $cut_off_date = date('Y-m-d', strtotime($arrival_date . ' -1 day'));
            $today = self::getToday();
            // BookingLogger::debug("Cut-off Date: $cut_off_date, Today: $today, Check: " . ($today >= $cut_off_date));
            $field_id = $field_ids['arrival_date'];
            if ($today >= $cut_off_date) {
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = 'The cut-off date (one day before arrival) for reservations has passed!';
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

        // Check if the coupon code is valid
        // $validation_result = $this->validate_coupon($validation_result, $field_map);

        // list all the failed fields  (*)(*)
        $this->log_failed_fields($field_map);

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


    private function build_inventory_counts($room_inventory)
    {
        $counts = [];
        foreach ($room_inventory as $room) {
            $counts[strtolower($room['type'])] = (int) $room['available_rooms'];
        }
        return $counts;
    }

    private function build_reservation_requests()
    {
        $field_ids = $this->getFieldIdMap();
        $entry_id = $this->get_entry_id();
        $lodge_id = $this->get_lodge_id();

        $arrival_date = rgpost('input_' . $field_ids['arrival_date']);
        $departure_date = rgpost('input_' . $field_ids['departure_date']);
        $invitation_code = rgpost('input_' . $field_ids['invitation_code']);
        $note = $this->compose_note();

        $party_members = $this->get_party_members();
        $room_inventory = $this->get_room_inventory($arrival_date, $departure_date, $invitation_code);
        $inventory_counts = $this->build_inventory_counts($room_inventory);

        $requests = [];
        foreach ($party_members as $member) {
            $gender = strtolower(trim($member['gender'] ?? ''));
            $matched_room_type = null;

            foreach ($inventory_counts as $type => $available) {
                if ($available > 0 && stripos($type, $gender) !== false) {
                    $matched_room_type = $type;
                    break;
                }
            }

            // decode note and add member_name to note (json_encoded)  (*) workaround
            $note_data = json_decode($note, true);
            $note_data['member_name'] = $member['name'] ?? '';
            $note = json_encode($note_data);

            $requests[] = [
                'index' => $member['index'],
                'lodge_id' => $lodge_id,
                'room_type' => $matched_room_type,
                'arrival_date' => $arrival_date,
                'departure_date' => $departure_date,
                'quantity' => 1,
                'entry_id' => $entry_id,
                'invitation_code' => $invitation_code,
                'note' => $note,
                'member_name' => $member['name'] ?? ''
            ];

            if ($matched_room_type) {
                $inventory_counts[$matched_room_type]--;
            }
        }
        return $requests;
    }

    /**
     * Reserve the room based on the reservation requests built from the form data.
     * This function will update the $_POST data with the reservation status and journal IDs.
     */
    private function reserve_room(): void
    {
        // Reserve the room
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $reservation_requests = $this->build_reservation_requests();
        $requester_id = wp_get_current_user()->user_login;
        $result = $inventory_manager->batch_reserve($requester_id, $reservation_requests);

        // Log the reservation status
        if ($result->success) {
            $status = 'reserved';
            $journal_ids = $result->value;
            ;
            BookingLogger::info("Succeeded reserve rooms - Journal IDs: " . json_encode($journal_ids));
        } else {
            $status = 'failed';
            $journal_ids = [];
            $err_msg = $result->error . 'Extra Info: ' . json_encode($result->extra);
            BookingLogger::error($err_msg);
        }

        // Update the $_POST data with the status and journal IDs
        $field_ids = $this->getFieldIdMap();
        $_POST['input_' . $field_ids['status']] = $status;
        $_POST['input_' . $field_ids['journal_id']] = json_encode($journal_ids);
    }


    /**
     * Re-reserve the room after editing the entry.
     *
     * @param array $validation_result The validation result array.
     * @param array $field_map The field map array.
     * @return array The updated validation result.
     */
    protected function rereserve_room($validation_result, $field_map)
    {

        // generate unreserve_journal_ids
        $field_ids = $this->getFieldIdMap();
        $journal_ids_raw = (string) $this->get_stored_journal_id();
        $unreserve_journal_ids = json_decode($journal_ids_raw, true);
        if (!is_array($unreserve_journal_ids))
            $unreserve_journal_ids = [$unreserve_journal_ids];

        // reserve the room
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $reservation_requests = $this->build_reservation_requests();
        $requester_id = wp_get_current_user()->user_login;
        $result = $inventory_manager->batch_reserve($requester_id, $reservation_requests, $unreserve_journal_ids);

        // Log the reservation status
        if ($result->success) {
            $journal_ids = $result->value;
            $status = 'reserved';
            $_POST['input_' . $field_ids['status']] = $status;
            $_POST['input_' . $field_ids['journal_id']] = json_encode($journal_ids);
            BookingLogger::info("Succeeded reserve rooms - Journal IDs: " . json_encode($journal_ids));
        } else {
            BookingLogger::error("Failed to reserve rooms - member_names: " . json_encode(array_column($reservation_requests, 'member_name')) . " - Error: " . $result->error);
            $index = isset($result->extra['index']) ? $result->extra['index'] : null;
            $error = $result->error;

            $validation_result['is_valid'] = false;
            $personFieldIdMap = $this->getPersonFieldIdMap();
            if ($index !== null && isset($personFieldIdMap[$index][0], $field_map[$personFieldIdMap[$index][0]])) {
                $field_id = $personFieldIdMap[$index][0]; // Get the name field ID
                $field_map[$field_id]->failed_validation = true;
                $field_map[$field_id]->validation_message = $error;
            }
        }

        return $validation_result;
    }



    protected function compose_confirmation_message($entry, $template): string
    {
        $field_ids = $this->getFieldIdMap();

        // Resolve the entry author (works during webhook — no wp_get_current_user dependency)
        $user = $this->get_entry_user($entry);
        $lastname = strtolower($user->last_name ?? '');
        $entry_id = $entry['id'];
        $confirmation_number = "$entry_id-$lastname";
        $first_name = $user->first_name ?? '';

        // Get the entry details
        $created_at = $entry['date_created'];
        $created_at = date('Y-m-d H:i:s', strtotime($created_at));
        $arrival_date = rgar($entry, $field_ids['arrival_date']);
        $departure_date = rgar($entry, $field_ids['departure_date']);
        $subtotal = rgar($entry, $field_ids['subtotal']);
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

        // Read party members from the saved entry (not POST data)
        $partyMembers = $this->get_party_members($entry);
        $guests = [];
        foreach ($partyMembers as $member) {
            $guests[] = htmlspecialchars($member['name']);
        }
        $guests = '<br/><ul><li>' . implode('</li><li>', $guests) . '</li></ul>';

        // Calculate product breakdown from entry data
        $product = [];
        $quantity = [];
        $price = [];

        $breakdown = $this->calculateSubtotal($entry);
        $days = intval($breakdown['days']);
        foreach ($breakdown['items'] as $item) {
            $product[] = htmlspecialchars($item['product']);
            $quantity[] = intval($item['quantity']) * $days;
            $price[] = format_currency($item['unit_price']);
        }

        $product = implode('<br/>', $product);
        $quantity = implode('<br/>', $quantity);
        $price = implode('<br/>', $price);

        // Replace the placeholders in the confirmation message
        $replacements = [
            ['[[FirstName]]', htmlspecialchars((string) $first_name)],
            ['[[ConfirmationNumber]]', htmlspecialchars((string) $confirmation_number)],
            ['[[EntryID]]', $entry_id],
            ['[[CreatedAt]]', $created_at],
            ['[[ArrivalDate]]', htmlspecialchars((string) $arrival_date)],
            ['[[DepartureDate]]', htmlspecialchars((string) $departure_date)],
            ['[[Guests]]', $guests],
            ['[[Product]]', $product],
            ['[[Quantity]]', $quantity],
            ['[[Price]]', htmlspecialchars((string) $price)],
            ['[[SubTotal]]', htmlspecialchars((string) $subtotal)],
            ['[[Discount]]', $discount],
            ['[[Adjustment]]', $adjustment],
            ['[[Total]]', $total],
            ['[[CreditCardName]]', ''],
            ['[[Address]]', htmlspecialchars((string) $full_address)],
            ['[[Phone]]', htmlspecialchars((string) $phone)],
        ];

        foreach ($replacements as $replace) {
            $template = str_replace($replace[0], $replace[1], $template);
        }

        return $template;
    }






    public function handle_entry_deletion($entry_id)
    {
        BookingLogger::info("Reservation cancelled for entry ID: $entry_id");

        $field_ids = $this->getFieldIdMap();
        $requester_id = wp_get_current_user()->user_login;
        $entry = GFAPI::get_entry($entry_id);

        // journal_id is stored as JSON array; fallback to old single value if not
        $journal_ids_raw = rgar($entry, $field_ids['journal_id']);
        $journal_ids = json_decode($journal_ids_raw, true);

        if (!is_array($journal_ids)) {
            // Backward compatibility: treat as single ID if not an array
            $journal_ids = [$journal_ids_raw];
        }

        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $all_success = true;

        foreach ($journal_ids as $jid) {
            if (empty($jid))
                continue; // skip empty/falsy journal IDs
            $success = $inventory_manager->unreserve($requester_id, $jid);
            if (!$success) {
                $all_success = false;
                BookingLogger::error("Failed to cancel reservation for entry ID: $entry_id, Journal ID: $jid, Requester ID: $requester_id");
            }
        }

        if ($all_success) {
            $res = GFAPI::update_entry_field($entry_id, $field_ids['status'], 'cancelled');
            BookingLogger::info("Reservation(s) cancelled successfully for entry ID: $entry_id, Journal IDs: " . json_encode($journal_ids) . ", Requester ID: $requester_id, Result: $res");
        }

        return $all_success;
    }



    private function calculatePartialSubtotal($entry = null): array
    {
        $party_members = $this->get_party_members($entry);
        $pricing = $this->getPricing();

        $breakdown = [];
        $total = 0;

        foreach ($party_members as $member) {
            $personType = $member['child_or_adult'];
            $membershipType = strtolower($member['membership']) === 'member' ? 'member' : 'non_member';
            $unit_price = $pricing[$membershipType][$personType];

            $item = [
                'product' => ucfirst($personType) . " (" . ucfirst($membershipType) . ")",
                'membership' => $membershipType,
                'quantity' => 1,
                'unit_price' => $unit_price,
                'subtotal' => $unit_price,
                'name' => $member['name'],
                'child_or_adult' => $personType,
            ];

            $breakdown[] = $item;
            $total += $unit_price;
        }

        return [
            'items' => $breakdown,
            'total' => $total
        ];
    }


    private function calculateSubtotal($entry = null): array
    {
        $field_ids = $this->getFieldIdMap();

        $partial = $this->calculatePartialSubtotal($entry);
        $_POST['daily_charge'] = $partial['total'];

        // Get the number of days between arrival and departure dates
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
        $num_days = $diff->days;

        $total = $partial['total'] * $num_days;

        return [
            'days' => $num_days,
            'items' => $partial['items'],
            'daily_subtotal' => $partial['total'],
            'total' => $total
        ];
    }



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
                'number_of_persons' => 9,
                'season' => 21,
                'status' => 24,
                'journal_id' => 38,
                'email' => 76,
                'phone' => 77,
                'coupon_code' => 89,
                'discount' => 81,
                'subtotal' => 66,
                'total' => 64,
                'user_note' => 103,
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
                [10, 11, 12, 93],  // Person 1: [name, age, membership, gender]
                [13, 14, 15, 94],  // Person 2: [name, age, membership, gender]
                [27, 28, 29, 95],  // Person 3: [name, age, membership, gender]
                [30, 31, 32, 101], // Person 4: [name, age, membership, gender]
                [43, 44, 45, 100], // Person 5: [name, age, membership, gender]
                [49, 53, 58, 99],  // Person 6: [name, age, membership, gender]
                [46, 52, 57, 98],  // Person 7: [name, age, membership, gender]
                [48, 51, 56, 102], // Person 8: [name, age, membership, gender]
                [47, 50, 55, 96],  // Person 9: [name, age, membership, gender]
            ];
        }

        return $person_fieldid_map;
    }

}

?>