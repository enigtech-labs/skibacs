<?php

use skibacs\lodge\core\GravityAbstract;

class GravityBlocking extends GravityAbstract {
    use FormNotice;

    private $invitation_code;
    private $lodge_id = 99;   // Default value, can be overridden

    public function __construct($session) {
        parent::__construct($session, 'blocking');

        // The form can be placed on any page, so this must not depend on the address.
        if ($this->form_id) {
            add_filter("gform_get_form_filter_{$this->form_id}", [$this, 'handle_form_html']);
        }
    }

    /** Only administrators block rooms. */
    private function can_block_rooms(): bool {
        return current_user_can('administrator');
    }

    /** Show a message instead of the form to everyone else. */
    public function handle_form_html($html) {
        if ($this->can_block_rooms()) {
            return $html;
        }

        return $this->form_notice('Only administrators can block rooms.');
    }

    protected function is_gravity_request()
    {
        if (parent::is_gravity_request()) {
            return true;
        }

        $config = $this->get_config();
        $gv_id    = $config['gv_id']    ?? null;
        $page_ids = $config['page_ids'] ?? [];

        if (isset($_GET['post_type']) && $_GET['post_type'] == 'gravityview') {
            if ($gv_id && isset($_GET['gvid']) && $_GET['gvid'] == $gv_id) {
                return true;
            }
            if ($gv_id && isset($_GET['p']) && $_GET['p'] == $gv_id) {
                return true;
            }
        }

        if ($gv_id && isset($_GET['gvid']) && $_GET['gvid'] == $gv_id) {
            return true;
        }

        if (isset($_GET['page_id']) && in_array($_GET['page_id'], $page_ids)) {
            return true;
        }

        return false;
    }

    protected function register_hooks() {
        parent::register_hooks();

        // Add custom hooks
        $form_id = $this->form_id;
        $invitation_code_id = $this->getFieldIdMap()['invitation_code'];
        add_filter("gform_field_content_{$form_id}_{$invitation_code_id}", [$this, 'make_gravity_form_field_readonly'], 10, 5);

        $lodge_id_id = $this->getFieldIdMap()['lodge_id'];
        add_filter("gform_field_content_{$form_id}_{$lodge_id_id}", [$this, 'make_gravity_form_field_readonly'], 10, 5);
    }

    public function make_gravity_form_field_readonly($field_content, $field, $value, $lead_id, $form_id) {
        if ( function_exists('gravityview') && gravityview()->request->is_edit_entry() ) {
            BookingLogger::debug("make_gravity_form_field_readonly: form_id=$form_id, field_id=$field->id");
            $field_content = str_replace('<input', '<input readonly="readonly"', $field_content);
        }
        return $field_content;
    }

    public function enqueue_scripts() {
        BookingLogger::debug('enqueue_scripts');
        wp_enqueue_script('gf-blocking', SLB_PLUGIN_URL . 'asset/js/gf-blocking.js', array('jquery'), null, true);
        wp_localize_script('gf-blocking', 'lodgeRoomAvailability', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'form_id' => $this->form_id,
        ));
    }

    public function handle_pre_rendering($form) {

        $form = $this->alter_dropdown_label($form);

        if( function_exists('gravityview') && gravityview()->request->is_edit_entry() ) {
            $form = $this->pre_render_editing($form);
        }

        else {
            $form = $this->pre_render_new($form);
        }

        return $form;
    }

    private function pre_render_new($form)  {
            // rendering new entries
            BookingLogger::debug('pre_render_new');
            $fields = $this->get_field_map($form);
            $field_ids = $this->getFieldIdMap();

            // Lodge ID
            $fields[$field_ids['lodge_id']]->defaultValue = $this->get_lodge_id();

            // Invitation Code
            $this->invitation_code = random_int(100000, 999999);  // Generate a 6-digit random invitation code
            $fields[$field_ids['invitation_code']]->defaultValue = $this->invitation_code;

            // Event Name
            $fields[$field_ids['event_name']]->defaultValue = 'Event - ' . $this->invitation_code;

            return $form;
    }

    private function pre_render_editing($form)  {
        // rendering editing entries
        BookingLogger::debug('pre_render_editing');

        $form = $this->populate_room_type_dropdown($form);

        return $form;
}

    public function handle_admin_pre_rendering($form) {
        BookingLogger::debug('handle_form_admin_pre_rendering');
        $form = $this->alter_dropdown_label($form);
        return $form;
    }

    public function handle_pre_validation($form) {
        BookingLogger::debug('handle_form_pre_validation');

        // Populate the room type dropdown
        $form = $this->populate_room_type_dropdown($form);

        // Ensure the start_date format
        $field_id = $this->getFieldIdMap()['start_date'];
        $start_date = rgpost("input_" . $field_id);
        if ($start_date) {
            $start_date = date('Y-m-d', strtotime($start_date));
            $_POST["input_$field_id"] = $start_date;
        }

        // Ensure the end_date format
        $field_id = $this->getFieldIdMap()['end_date'];
        $end_date = rgpost("input_" . $field_id);
        if ($end_date) {
            $end_date = date('Y-m-d', strtotime($end_date));
            $_POST["input_$field_id"] = $end_date;
        }

        return $form;
    }

    public function handle_validation($validation_result) {

        BookingLogger::debug('validate_before_submission: ');

        // A request can be sent without the form page.
        if (!$this->can_block_rooms()) {
            BookingLogger::warning('Blocking refused: not an administrator');
            $validation_result['is_valid'] = false;
            return $validation_result;
        }

        $form = $validation_result['form'];
        $fields = $this->get_field_map($form);
        $field_ids = $this->getFieldIdMap();

        // Check lodge_id
        $field_id = $field_ids['lodge_id'];
        $lodge_id = rgpost("input_" . $field_id);
        if (empty($lodge_id)) {
            $validation_result['is_valid'] = false;
            $fields[$field_id]->failed_validation = true;
            $fields[$field_id]->validation_message = 'Please select a lodge.';
        }

        // Check start_date
        $field_id = $field_ids['start_date'];
        $start_date = rgpost("input_" . $field_id);
        if (empty($start_date)) {
            $validation_result['is_valid'] = false;
            $fields[$field_id]->failed_validation = true;
            $fields[$field_id]->validation_message = 'Please select a valid start date.';
        }

        // Check end_date
        $field_id = $field_ids['end_date'];
        $end_date = rgpost("input_" . $field_id);
        if (empty($end_date)) {
            $validation_result['is_valid'] = false;
            $fields[$field_id]->failed_validation = true;
            $fields[$field_id]->validation_message = 'Please select a valid end date.';
        }

        // Check invitation_code
        $field_id = $field_ids['invitation_code'];
        $invitation_code = rgpost("input_" . $field_id);
        if (empty($invitation_code)) {
            $validation_result['is_valid'] = false;
            $fields[$field_id]->failed_validation = true;
            $fields[$field_id]->validation_message = 'Please provide an invitation code.';
        }

        // Validate if start_date is before end_date
        if ($start_date && $end_date) {
            if (strtotime($start_date) >= strtotime($end_date)) {
                $validation_result['is_valid'] = false;
                $fields[$field_ids['start_date']]->failed_validation = true;
                $fields[$field_ids['start_date']]->validation_message = 'Start date must be before end date.';
                $fields[$field_ids['end_date']]->failed_validation = true;
                $fields[$field_ids['end_date']]->validation_message = 'End date must be after start date.';
            }
        }

        // Validate the room type and quantity fields
        if ($lodge_id && $start_date && $end_date && $invitation_code) {
            // Get the available rooms for the specified lodge and dates
            $blockable_rooms = $this->session->get_lodge_room_inventory_manager()->get_blockable_rooms($lodge_id, $start_date, $end_date, $invitation_code);

            // Extract the array of tuples with Room Type and Quantity fields
            $room_and_quantity_field_ids = $this->getRoomTypeQuantityFieldIdMap();

            // Validate each pair
            foreach ($room_and_quantity_field_ids as $identifier => $pair) {

                list($room_type_field, $quantity_field) = $pair;

                // Get the submitted values for room type and quantity
                $quantity = rgpost("input_" . $quantity_field->id);
                $room_type = rgpost("input_" . $room_type_field->id);

                // Check if quantity or room type is empty
                if (empty($quantity) || empty($room_type)) {
                    continue;
                }

                // workaround
                $room_type_field->failed_validation = false;

                // Convert quantity to integer
                $quantity = intval($quantity);

                // Find the available quantity for the selected room type
                $available_quantity = 0;
                foreach ($blockable_rooms as $key => $value) {
                    if ($value->type == $room_type) {
                        $available_quantity = $value->available_rooms;
                        break;
                    }
                }

                BookingLogger::debug("Identifier: $identifier, room_type: $room_type, quantity: $quantity, available_quantity: $available_quantity");

                // Validate the quantity against the available quantity
                if ($quantity > $available_quantity) {
                    $validation_result['is_valid'] = false;
                    $quantity_field->failed_validation = true;
                    $quantity_field->validation_message = "The quantity for $room_type exceeds the available quantity ($available_quantity).";
                }
                elseif ($quantity < 0) {
                    $validation_result['is_valid'] = false;
                    $quantity_field->failed_validation = true;
                    $quantity_field->validation_message = "The quantity for $room_type cannot be negative value.";
                }
            }
        }

        $validation_result['form'] = $form;
        return $validation_result;
    }

    public function handle_post_submission($entry, $form) {
        BookingLogger::info("handle_entry_submission for entry ID: " . $entry['id']);

        // Extract the entry details
        $entry_id = $entry['id'];
        $lodge_id = rgar($entry, '1'); // LodgeID is field ID 1
        $invitation_code = rgar($entry, '3'); // Invitation Code is field ID 3
        $start_date = rgar($entry, '4'); // Start Date is field ID 4
        $end_date = rgar($entry, '8'); // End Date is field ID 8
        $event_name = rgar($entry, '27'); // Event Name is field ID 27
        $note = rgar($entry, '9'); // Event Name is field ID 27
        $room_and_quantity_list = $this->get_roomtype_quantity_list();  // Get the room type and quantity

        // Block the rooms
        $this->block_rooms($entry_id, $lodge_id, $start_date, $end_date, $invitation_code, $event_name, $room_and_quantity_list, $note);

    }

    public function handle_post_update($form, $entry_id, $original_entry) {
        BookingLogger::info("handle_entry_updated for entry ID: $entry_id");

        // The entry editor of Gravity Forms does not run the validation above.
        if (!$this->can_block_rooms()) {
            BookingLogger::warning("Blocked rooms not changed for entry ID $entry_id: not an administrator");
            return;
        }

        // Extract the entry details
        $entry = GFAPI::get_entry($entry_id);
        $lodge_id = rgar($entry, '1'); // LodgeID is field ID 1
        $invitation_code = rgar($entry, '3'); // Invitation Code is field ID 3
        $start_date = rgar($entry, '4'); // Start Date is field ID 4
        $end_date = rgar($entry, '8'); // End Date is field ID 8
        $event_name = rgar($entry, '27'); // Event Name is field ID 27
        $note = rgar($entry, '9'); // Event Name is field ID 27
        $room_and_quantity_list = $this->get_roomtype_quantity_list();  // Get the room type and quantity

        // rebook the rooms
        $this->block_rooms($entry_id, $lodge_id, $start_date, $end_date, $invitation_code, $event_name, $room_and_quantity_list, $note, true);
    }

    public function handle_entry_deletion($entry_id) {

        // Retrieve the entry details
        $entry = GFAPI::get_entry($entry_id);

        // Extract necessary details from the entry
        $field_ids = $this->getFieldIdMap();
        $lodge_id = rgar($entry, $field_ids['lodge_id']); // Assuming field ID 1 is lodge_id
        $invitation_code = rgar($entry, $field_ids['invitation_code']); // Assuming field ID 3 is invitation_code
        $start_date = rgar($entry, $field_ids['start_date']); // Assuming field ID 4 is start_date
        $end_date = rgar($entry, $field_ids['end_date']); // Assuming field ID 8 is end_date
        BookingLogger::info("handle_entry_deletion - Lodge ID: $lodge_id, Start Date: $start_date, End Date: $end_date, Invitation Code: $invitation_code");

        // Unblock the rooms
        $this->unblock_rooms($invitation_code, $lodge_id, $start_date, $end_date);
    }


    public function handle_pre_submission_filter($form)
    {
        BookingLogger::debug('handle_pre_submission_filter');

        $form = $this->alter_dropdown_label($form);
        return $form;
    }

    private function alter_dropdown_label($form)
    {
        return $this->populate_room_type_dropdown($form);
    }

    public function populate_room_type_dropdown($form) {

        static $no_room_available = [ [ 'value' => '', 'text' => 'No room available' ] ];
        static $empty_options = [ ['value' => '', 'text' => ''] ];

        $entry_id = $this->get_entry_id();
        $field_ids = $this->getFieldIdMap();

        if(!$entry_id) {
            // new submission
            $lodge_id = rgpost('input_' . $field_ids['lodge_id']);
            $lodge_id = $lodge_id ? $lodge_id : 0; // default to 0 if not set
            $start_date = rgpost('input_' . $field_ids['start_date']);
            $end_date = rgpost('input_' . $field_ids['end_date']);
            $invitation_code = rgpost('input_' . $field_ids['invitation_code']);
        }
        else {
            // edit submission
            $entry = GFAPI::get_entry($entry_id);
            if (!is_wp_error($entry) && (int) rgar($entry, 'form_id') === (int) $this->form_id) {
                $lodge_id = rgar($entry, $field_ids['lodge_id']);
                $lodge_id = $lodge_id ? $lodge_id : 0; // default to 0 if not set
                $start_date = rgar($entry, $field_ids['start_date']);
                $end_date = rgar($entry, $field_ids['end_date']);
                $invitation_code = rgar($entry, $field_ids['invitation_code']);
            } else {
                return $form;
            }
        }

        BookingLogger::debug("populate_room_type_dropdown - lodge_id: $lodge_id, start_date: $start_date, end_date: $end_date, invitation_code: $invitation_code");

        if ($lodge_id && $start_date && $end_date && $invitation_code) {
            // Get the available rooms for the specified lodge and dates
            $blockable_rooms = $this->session->get_lodge_room_inventory_manager()->get_blockable_rooms($lodge_id, $start_date, $end_date, $invitation_code);
            $blockable_rooms = empty($blockable_rooms) ?
                // empty options
                $no_room_available :
                // compose options
                array_merge(
                    $empty_options ,
                    array_map(function($room) {
                            return ['value' => $room->type, 'text' => "$room->type | Available:$room->available_rooms"];
                        }, $blockable_rooms)
                );
        }

        # If the values are still not available, get the room types from the room specs
        else {
            // Get the room types for the specified lodge
            $blockable_rooms = $this->session->get_lodge_room_inventory_manager()->get_room_types($lodge_id);

            // Compose the choices array for the room type dropdown
            $blockable_rooms = empty($blockable_rooms) ?
                // empty options
                $no_room_available :
                // compose options
                array_merge(
                    $empty_options ,
                    array_map(function($room) {
                            return ['value' => $room->type, 'text' => "$room->type"];
                        }, $blockable_rooms)
                );
        }

        foreach ($form['fields'] as &$field) {
            if ( $field->type == 'select') {
                $field->choices = $blockable_rooms;
            }
        }

        return $form;
    }

    protected function get_lodge_id() {
        return $this->lodge_id;
    }

    private function get_roomtype_quantity_list() {
        $room_and_quantity_field_ids = $this->getRoomTypeQuantityFieldIdMap();
        $room_and_quantity_list = array_reduce($room_and_quantity_field_ids, function($carry, $pair) {
            list($room_type_field, $quantity_field) = $pair;
            $quantity = rgpost("input_" . $quantity_field->id);
            $room_type = rgpost("input_" . $room_type_field->id);
            if (!empty($quantity) && !empty($room_type)) {
                $quantity = intval($quantity);
                $carry[] = [$room_type, $quantity];
            }
            return $carry;
        }, []);

        return $room_and_quantity_list;
    }

        // Method to unblock rooms
    private function unblock_rooms($invitation_code, $lodge_id, $start_date, $end_date) {
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $inventory_manager->unblock_rooms($invitation_code);
        $inventory_manager->populate_room_inventory($lodge_id, $start_date, $end_date);
        $inventory_manager->recalculate_available_rooms($lodge_id, $start_date, $end_date);
    }


    private function block_rooms($entry_id, $lodge_id, $start_date, $end_date, $invitation_code, $event_name, $room_and_quantity_list, $note, $is_rebook = false) {

        BookingLogger::info("block_rooms - Entry ID: $entry_id, Lodge ID: $lodge_id, Start Date: $start_date, End Date: $end_date, Invitation Code: $invitation_code, Event Name: $event_name, Note: $note, Rebook: $is_rebook");

        // Extra
        $extra = (object) [
            'entry_id' => $entry_id,
            'note' => $note,
        ];

        // Get the inventory manager
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();

        // Unblock rooms if required
        if ($is_rebook) {
            $inventory_manager->unblock_rooms($invitation_code);
        }

        // Block rooms
        foreach ($room_and_quantity_list as $room_and_quantity) {
            // Extract the room type and quantity
            [$room_type, $quantity] = $room_and_quantity;
            $extra_json = json_encode($extra);

            // Block the room
            $inventory_manager->block_room(
                $lodge_id,
                $room_type,
                $quantity,
                $start_date,
                $end_date,
                $invitation_code,
                $event_name,
                $extra_json
            );
        }

        // Recalculate available rooms
        $inventory_manager->populate_room_inventory($lodge_id, $start_date, $end_date);
        $inventory_manager->recalculate_available_rooms($lodge_id, $start_date, $end_date);
    }

    private $cached_RoomTypeQuantityFieldIdMap = null;
    private function getRoomTypeQuantityFieldIdMap() {

        if($this->cached_RoomTypeQuantityFieldIdMap !== null) {
            return $this->cached_RoomTypeQuantityFieldIdMap;
        }

        // remove_all_filters('gravityview/template/field_label');
        $form = GFAPI::get_form($this->form_id);

        $fields = $form['fields'];
        $result = [];

        // Define a map for field types to their respective positions in the result array
        $position_map = [
            'select' => 0,  // Room Type fields go in the first position
            'number' => 1   // Quantity fields go in the second position
        ];

        foreach ($fields as $field) {
            // Check if the field type is either 'select' or 'number'
            if (isset($position_map[$field->type])) {
                // Determine if the label matches either "Room Type (xxx)" or "Quantity (xxx)"
                if (preg_match('/^(Room Type|Quantity) \((.*?)\)$/', $field->label, $matches)) {
                    // BookingLogger::debug("RoomType & Quantity - Field ID: $field->id, Field Label: $field->label, Field Type: $field->type");
                    $identifier = $matches[2]; // Extracted part inside the parentheses
                    $position = $position_map[$field->type]; // Determine the position based on the field type

                    if (!isset($result[$identifier])) {
                        $result[$identifier] = [null, null]; // Initialize the array if not set
                    }
                    $result[$identifier][$position] = $field; // Assign the field to the correct position
                }
            }
        }

        // Filter out any entries that don't have both Room Type and Quantity fields
        return array_filter($result, function($pair) {
            return $pair[0] !== null && $pair[1] !== null;
        });
    }


    private function getFieldIdMap(): array {
        static $fieldid_map = null;
        if($fieldid_map === null) {
            $fieldid_map = [
                'lodge_id' => 1,
                'start_date' => 4,
                'end_date' => 8,
                'invitation_code' => 3,
                'event_name' => 27,
                'note' => 9,
            ];
        }
        return $fieldid_map;
    }
}

?>
