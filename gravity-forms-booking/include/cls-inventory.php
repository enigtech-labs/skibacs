<?php
// Prevent direct access to the file
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use skibacs\lodge\core\SingletonTrait;



/**************************************************************************************************************
 * Class LodgeRoomInventoryManager
 *
 * This class manages the room inventory for lodges, including creating tables, loading room specifications,
 * populating room inventory, reserving and unreserving rooms, and recalculating available rooms.
 * It also provides methods to log actions into a general journal and retrieve available rooms.
 *
 **************************************************************************************************************/
class LodgeRoomInventoryManager {

    protected const JOURNAL_VERSION = 1;

    protected $wpdb;
    protected $room_inventory_table;
    protected $journal_table;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->room_inventory_table = $wpdb->prefix . 'lrim_room_inventory';
        $this->journal_table        = $wpdb->prefix . 'lrim_journal';
    }

    /**
     * Log a journal entry into the general journal.
     *
     * @param array $journal_data The data to log into the journal.
     * @return bool True on success, false on failure.
     */
    public function get_room_spec_table() {
        static $room_spec_table = null;
        if(!$room_spec_table) {
            $room_spec_table = $this->wpdb->prefix . 'lrim_room_specifications';
        }
        return $room_spec_table;
    }

    /**
     * Get the reservation journal table name.
     *
     * @return string The reservation journal table name.
     */
    public function get_reservation_journal_table() {
        static $reservation_journal_table = null;
        if(!$reservation_journal_table) {
            $reservation_journal_table = $this->wpdb->prefix . 'lrim_reservation_journal';
        }
        return $reservation_journal_table;
    }

    /**
     * Check and create necessary tables for room inventory management.
     */
    public function check_and_create_tables() {
        BookingLogger::debug('check_and_create_tables');

        $charset_collate = $this->wpdb->get_charset_collate();

        if ($this->wpdb->get_var("SHOW TABLES LIKE '{$this->get_room_spec_table()}'") != $this->get_room_spec_table()) {
            // SQL for room specifications table
            $sql_room_spec = "CREATE TABLE {$this->get_room_spec_table()} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lodge_id INT UNSIGNED NOT NULL,
                room_capacity INT NOT NULL,
                number_of_rooms INT NOT NULL,
                type VARCHAR(255) NOT NULL,
                note VARCHAR(1024),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_lodge_id (lodge_id)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql_room_spec);
        }

        if ($this->wpdb->get_var("SHOW TABLES LIKE '$this->room_inventory_table'") != $this->room_inventory_table) {
            // SQL for room inventory table
            $sql_room_inventory = "CREATE TABLE $this->room_inventory_table (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lodge_id INT UNSIGNED NOT NULL,
                type VARCHAR(255) NOT NULL,
                room_capacity INT NOT NULL,
                number_of_rooms INT NOT NULL,
                available_rooms INT NOT NULL,
                date DATE NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_lodge_date (lodge_id, date)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql_room_inventory);

            // Add indexes if the table already exists
            // $this->wpdb->query("CREATE INDEX lodge_id_idx ON $this->room_inventory_table (lodge_id)");
            // $this->wpdb->query("CREATE INDEX lodge_id_date_idx ON $this->room_inventory_table (lodge_id, date)");
        }

        if ($this->wpdb->get_var("SHOW TABLES LIKE '{$this->get_reservation_journal_table()}'") != $this->get_reservation_journal_table()) {
            // SQL for reservation journal table
            $sql_reservation_journal = "CREATE TABLE {$this->get_reservation_journal_table()} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lodge_id INT UNSIGNED NOT NULL,
                quantity INT NOT NULL,
                type VARCHAR(255) NOT NULL,
                action ENUM('reserve', 'cancel') NOT NULL,
                arrival_date DATE NOT NULL,
                departure_date DATE NOT NULL,
                requester_id VARCHAR(255) NOT NULL,
                entry_id INT UNSIGNED NOT NULL,
                source_id INT UNSIGNED,
                target_id INT UNSIGNED,
                note VARCHAR(4096),
                version INT UNSIGNED NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_created_at (created_at),
                INDEX idx_lodge_target (lodge_id, target_id)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql_reservation_journal);
        }

        // SQL for general journal table
        if ($this->wpdb->get_var("SHOW TABLES LIKE '{$this->journal_table}'") != $this->journal_table) {
            $sql_general_journal = "CREATE TABLE {$this->journal_table} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lodge_id INT UNSIGNED NOT NULL,
                action VARCHAR(64) NOT NULL,
                target_id VARCHAR(128),
                requester_id VARCHAR(128) NOT NULL,
                start_date DATE,
                end_date DATE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                extra TEXT NOT NULL,
                INDEX idx_created_at (created_at),
                INDEX idx_lodge_target (lodge_id, target_id),
                INDEX idx_lodge_action (lodge_id, action),
                INDEX idx_lodge_start (lodge_id, start_date)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql_general_journal);
        }

    }

    /**
     * Load room specifications from a CSV string into the database.
     *
     * @param int $target_lodge_id The ID of the lodge to load room specifications for.
     * @param string $data The CSV data as a string.
     * @return bool True on success, false on failure.
     */
    public function load_room_spec_from_csv($target_lodge_id, $data): bool {
        // Parse CSV data into an array with the first row as headers
        $csv = array_map('str_getcsv', explode("\n", $data));
        if (count($csv) < 2) {
            // Invalid CSV, return false
            BookingLogger::error('Invalid CSV data');
            return false;
        }

        // Use the first row as headers
        $headers = array_map('trim', $csv[0]);
        $csv_data = array_slice($csv, 1);

        // Map data rows to associative arrays using headers
        $data = array_filter(array_map(function ($row) use ($headers) {
            if (count($row) === count($headers)) {
                return array_combine($headers, $row);
            }
            return null;
        }, $csv_data), function ($row) use ($target_lodge_id) {
            // Filter rows where lodge_id does not match the target lodge ID
            return $row && $row['lodge_id'] == $target_lodge_id;
        });

        if (empty($data)) {
            // No valid rows for the target lodge ID
            BookingLogger::error('No valid rows for the target lodge ID');
            return false;
        }

        // Start transaction
        $this->wpdb->query('START TRANSACTION');

        // Retrieve existing room specifications for the given Lodge ID
        $existing_specs = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->get_room_spec_table()} WHERE lodge_id = %d",
            $target_lodge_id
        ));

        // Delete existing room specifications for the given Lodge ID
        $delete_result = $this->wpdb->delete($this->get_room_spec_table(), [
            'lodge_id' => $target_lodge_id
        ]);

        if ($delete_result === false) {  // Rollback transaction on failure
            BookingLogger::error('Failed to delete existing room specifications');
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $this->wpdb->query('ROLLBACK');
            return false;
        }

        // Insert new room specifications
        foreach ($data as $row) {
            $insert_result = $this->wpdb->insert($this->get_room_spec_table(), [
                'lodge_id' => $row['lodge_id'],
                'room_capacity' => $row['room_capacity'],
                'number_of_rooms' => $row['number_of_rooms'],
                'type' => $row['type'],
                'note' => $row['note'],
            ]);

            if ($insert_result === false) {
                // Rollback transaction on failure
                BookingLogger::error('Failed to insert new room specifications');
                BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
                $this->wpdb->query('ROLLBACK');
                // Log the failure into the general journal
                $this->log_into_journal([
                    'lodge_id' => $target_lodge_id,
                    'action' => 'load_room_spec.failed',
                    'extra' => ['error'=>$this->wpdb->last_error, 'row'=>$row]
                ]);
                return false;
            }
        }

        // Log into the general journal
        $this->log_into_journal([
            'lodge_id' => $target_lodge_id,
            'action' => 'load_room_spec',
            'extra' => $existing_specs
        ]);

        // Commit transaction
        $this->wpdb->query('COMMIT');
        return true;
    }

    /**
     * Populate room inventory for a given Lodge ID and date range.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param string $start_date The start date in 'Y-m-d' format.
     * @param string $end_date The end date in 'Y-m-d' format.
     * @return bool True on success, false on failure.
     */
    public function populate_room_inventory($lodge_id, $start_date, $end_date) {
        // Start transaction
        $this->wpdb->query('START TRANSACTION');

        // Format dates for MySQL
        $start_date = date('Y-m-d', strtotime($start_date));
        $end_date = date('Y-m-d', strtotime($end_date));

        // Delete existing room inventory for the given Lodge ID and date range
        $delete_result = $this->wpdb->query($this->wpdb->prepare(
            "DELETE FROM $this->room_inventory_table WHERE lodge_id = %d AND date BETWEEN %s AND %s",
            $lodge_id, $start_date, $end_date
        ));

        if ($delete_result === false) {
            BookingLogger::error('Failed to delete existing room inventory');
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $this->wpdb->query('ROLLBACK');
            return false;
        }

        // Get room specifications for the given Lodge ID
        $room_specs = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->get_room_spec_table()} WHERE lodge_id = %d",
            $lodge_id
        ));

        if (!$room_specs) {
            BookingLogger::error('No room specifications found for this Lodge ID');
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $this->wpdb->query('ROLLBACK');
            return false; // No room specifications found for this Lodge ID
        }

        $dates = $this->create_date_range($start_date, $end_date);

        foreach ($dates as $date) {
            foreach ($room_specs as $spec) {
                $insert_result = $this->wpdb->insert($this->room_inventory_table, [
                    'lodge_id' => $spec->lodge_id,
                    'room_capacity' => $spec->room_capacity,
                    'number_of_rooms' => $spec->number_of_rooms,
                    'type' => $spec->type,
                    'available_rooms' => $spec->number_of_rooms, // Initially all rooms are available
                    'date' => $date
                ]);

                if ($insert_result === false) {
                    BookingLogger::error('Failed to insert room inventory');
                    BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
                    $this->wpdb->query('ROLLBACK');
                    // Log the failure into the general journal
                    $this->log_into_journal([
                        'lodge_id' => $lodge_id,
                        'action' => 'populate_room_inventory.failed',
                        'extra' => ['error'=>$this->wpdb->last_error, 'spec'=>$spec, 'date'=>$date]
                    ]);
                    return false;
                }
            }
        }

        // Log into the general journal
        $journal_data = [
            'lodge_id' => $lodge_id,
            'action' => 'populate_room_inventory',
            'start_date' => $start_date,
            'end_date' => $end_date,
            'extra' => $room_specs
        ];
        $this->log_into_journal($journal_data);

        // Commit transaction
        $this->wpdb->query('COMMIT');
        BookingLogger::info('populate_room_inventory Succeeded! - LodgeID:' . $lodge_id . ' StartDatE:' . $start_date . ' EndDate:' . $end_date);
        return true;
    }

    /**
     * Create a date range array from start date to end date.
     *
     * @param string $start_date The start date in 'Y-m-d' format.
     * @param string $end_date The end date in 'Y-m-d' format.
     * @return array An array of dates in 'Y-m-d' format.
     */
    public function reserve($lodge_id, $room_type, $arrival_date, $departure_date, $quantity, $requester_id, $entry_id, $note, $trsanction=null): int {

        if ($trsanction == null) {
            $trsanction = new LBTransactionManager();
        }

        // Update number_of_available_rooms in room_inventory
        $dates = $this->create_date_range($arrival_date, date('Y-m-d', strtotime($departure_date . ' -1 day')));
        $success = true;
        $journal_id = null;

        // Format dates for MySQL
        $arrival_date = date('Y-m-d', strtotime($arrival_date));
        $departure_date = date('Y-m-d', strtotime($departure_date));

        // Start transaction
        $trsanction->beginTransaction();

        // Update the room inventory for each date
        foreach ($dates as $date) {
            $success = $this->wpdb->query($this->wpdb->prepare(
                "UPDATE $this->room_inventory_table
                 SET available_rooms = available_rooms - %d
                 WHERE lodge_id = %d AND type = %s AND date = %s AND available_rooms >= %d",
                $quantity, $lodge_id, $room_type, $date, $quantity
            ));

            if ($success === false || $this->wpdb->rows_affected == 0) {
                $success = false;
                break;
            }
        }

        // Create a record in reservation journal
        if ($success) {
            $success = $this->wpdb->insert($this->get_reservation_journal_table(), [
                'lodge_id' => $lodge_id,
                'quantity' => $quantity,
                'type' => $room_type,
                'action' => 'reserve',
                'arrival_date' => $arrival_date,
                'departure_date' => $departure_date,
                'requester_id' => $requester_id,
                'entry_id' => $entry_id,
                'note' => $note,
                'version' => self::JOURNAL_VERSION
            ]);

            if ($success !== false) {
                $journal_id = $this->wpdb->insert_id; // Return the journal_id
            }
        }

        // log into general journal
        if($success) {
            // compose extra data
            $extra_log = $this->compose_extra_log([
                    'room_type' => $room_type,
                    'quantity' => $quantity,
                    'entry_id' => $entry_id,
                    'journal_id' => $journal_id,
                ],
                $note
            );

            // compose journal data
            $journal_data = [
                'lodge_id' => $lodge_id,
                'action' => 'reserve',
                'target_id' => $journal_id,
                'requester_id' => $requester_id,
                'start_date' => $arrival_date,
                'end_date' => $departure_date,
                'extra' => $extra_log
            ];

            $this->log_into_journal($journal_data);
        }

        // Commit transaction
        if ($success) {
            $trsanction->commit();
            return $journal_id;
        }
        // Rollback transaction if any step fails
        else {
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $trsanction->rollback();

            $this->log_into_journal([
                'lodge_id' => $lodge_id,
                'action' => 'reserve.failed',
                'target_id' => $journal_id,
                'requester_id' => $requester_id,
                'start_date' => $arrival_date,
                'end_date' => $departure_date,
                'extra' => [
                    'room_type' => $room_type,
                    'quantity' => $quantity,
                    'entry_id' => $entry_id,
                    'journal_id' => $journal_id,
                ]
            ]);
            return false;
        }
    }

    protected function compose_extra_log($extra_log, $note) {
        // Attempt to decode $note as JSON once
        $decoded_note = is_string($note) ? json_decode($note, true) : null;

        // If $note is valid JSON, merge its contents; otherwise, add it directly
        if ($decoded_note !== null) {
            $extra_log = array_merge($extra_log, $decoded_note);
        } else {
            $extra_log['note'] = $note;
        }

        return $extra_log;
    }

    /**
     * Log a journal entry into the general journal.
     *
     * @param array $journal_data The data to log into the journal.
     * @return bool True on success, false on failure.
     */
    public function _fix_journal($journal_id, $entry_id): bool {
        // Update the journal record with the entry_id
        $result = $this->wpdb->update($this->get_reservation_journal_table(),
            ['entry_id' => $entry_id],
            ['id' => $journal_id]
        );

        // log into general journal
        if($result !== false && $this->wpdb->rows_affected > 0) {
            $journal = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->journal_table} WHERE target_id = %d and action = 'reserve'",
                $journal_id
            ));

            $extra = json_decode($journal->extra, true);
            $extra['entry_id'] = $entry_id;
            $journal_data = [
                'lodge_id' => $journal->lodge_id,
                'action' => 'fix_journal',
                'target_id' => $journal_id,
                'requester_id' => $journal->requester_id,
                'start_date' => $journal->start_date,
                'end_date' => $journal->end_date,
                'extra' => $extra
            ];
            $this->log_into_journal($journal_data);
        }
        else {
            BookingLogger::error('Failed to update reservation journal');
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            // Log the failure into the general journal
            $this->log_into_journal([
                'lodge_id' => 0, // No specific lodge ID for this operation
                'action' => 'fix_journal.failed',
                'target_id' => $journal_id,
                'extra' => ['error'=>$this->wpdb->last_error, 'entry_id'=>$entry_id]
            ]);
            return false;
        }

        return $result;
    }


    /**
     * Unreserve a room reservation.
     *
     * @param int $requester_id The ID of the requester.
     * @param int $journal_id The ID of the journal entry to unreserve.
     * @param string $note Optional note for the unreservation.
     * @param LBTransactionManager|null $trsanction Optional transaction manager instance.
     * @return bool True on success, false on failure.
     */
    public function unreserve($requester_id, $journal_id, $note="", $trsanction=null): bool {

        if ($trsanction == null) {
            $trsanction = new LBTransactionManager();
        }

        // Find the original reservation record
        $original = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->get_reservation_journal_table()} WHERE id = %d AND action = 'reserve'",
            $journal_id
        ));

        if (!$original) {
            return false;
        }

        $dates = $this->create_date_range($original->arrival_date, date('Y-m-d', strtotime($original->departure_date . ' -1 day')));
        $success = true;

        // Start transaction
        $trsanction->beginTransaction();

        // Check if the original reservation record is already cancelled
        $cancelled = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->get_reservation_journal_table()}
             WHERE target_id = %d AND action = 'cancel'",
            $journal_id
        ));

        if ($cancelled) {
            BookingLogger::warning("The original reservation record is already cancelled! JournalID: $journal_id");
            $success = false;
        }

        // Update the room inventory for each date
        if( $success ) {
            foreach ($dates as $date) {
                $updated = $this->wpdb->query($this->wpdb->prepare(
                    "UPDATE $this->room_inventory_table
                    SET available_rooms = available_rooms + %d
                    WHERE lodge_id = %d AND type = %s AND date = %s",
                    $original->quantity, $original->lodge_id, $original->type, $date
                ));

                if ($updated === false || $this->wpdb->rows_affected == 0) {
                    $success = false;
                    break;
                }
            }
        }

        if ($success) {
            // Create a new record in reservation journal for cancellation
            $success = $this->wpdb->insert($this->get_reservation_journal_table(), [
                'lodge_id' => $original->lodge_id,
                'quantity' => $original->quantity,
                'type' => $original->type,
                'action' => 'cancel',
                'arrival_date' => $original->arrival_date,
                'departure_date' => $original->departure_date,
                'requester_id' => $requester_id,
                'entry_id' => $original->entry_id,
                'target_id' => $journal_id,
                'note' => $note,
                'version' => self::JOURNAL_VERSION
            ]);
        }

        // log into general journal
        $extra_log = $this->compose_extra_log([], $note);

        if($success) {
            $journal_data = [
                'lodge_id' => $original->lodge_id,
                'action' => 'cancel',
                'target_id' => $journal_id,
                'requester_id' => $requester_id,
                'start_date' => $original->arrival_date,
                'end_date' => $original->departure_date,
                'extra' => [
                    'room_type' => $original->type,
                    'quantity' => $original->quantity,
                    'entry_id' => $original->entry_id,
                    'note' => $extra_log
                ]
            ];
            $this->log_into_journal($journal_data);

            // Commit transaction
            $trsanction->commit();
            return true;
        }

        // Rollback transaction if any step fails
        else {
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $trsanction->rollback();

            // Log the failure into the general journal @@
            $this->log_into_journal([
                'lodge_id' => $original->lodge_id,
                'action' => 'unreserve.failed',
                'target_id' => $journal_id,
                'requester_id' => $requester_id,
                'start_date' => $original->arrival_date,
                'end_date' => $original->departure_date,
                'extra' => [
                    'error' => $this->wpdb->last_error,
                    'room_type' => $original->type,
                    'quantity' => $original->quantity,
                    'entry_id' => $original->entry_id,
                    'note' => $extra_log
                ]
            ]);
            return false;
        }
    }

    /**
     * Recalculate available rooms for a given lodge ID and date range.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param string $start_date The start date in 'Y-m-d' format.
     * @param string $end_date The end date in 'Y-m-d' format.
     * @return bool True on success, false on failure.
     */
    public function recalculate_available_rooms($lodge_id, $start_date, $end_date) {

        // Format dates for MySQL
        $start_date = date('Y-m-d', strtotime($start_date));
        $end_date = date('Y-m-d', strtotime($end_date));

        // Get the room inventory for the given Lodge ID and date range
        $room_inventory = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT lodge_id, room_capacity, type, date, number_of_rooms FROM $this->room_inventory_table WHERE lodge_id = %d AND date BETWEEN %s AND %s",
            $lodge_id, $start_date, $end_date
        ));

        if (!$room_inventory) {
            return false; // No room inventory found for this Lodge ID and date range
        }

        // Initialize availability array from room inventory
        $availability = [];
        foreach ($room_inventory as $room) {
            $key = "{$room->lodge_id}_{$room->type}_{$room->date}";
            $availability[$key] = [
                'lodge_id' => $room->lodge_id,
                'room_capacity' => $room->room_capacity,
                'type' => $room->type,
                'date' => $room->date,
                'available_rooms' => $room->number_of_rooms
            ];
        }

        // Recalculate available rooms based on reservation journal
        $journal_entries = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->get_reservation_journal_table()}
             WHERE lodge_id = %d
               AND ((arrival_date BETWEEN %s AND %s)
                    OR (DATE_SUB(departure_date, INTERVAL 1 DAY) BETWEEN %s AND %s)
                    OR (arrival_date < %s AND DATE_SUB(departure_date, INTERVAL 1 DAY) > %s))
             ORDER BY id ASC",
             $lodge_id, $start_date, $end_date, $start_date, $end_date, $start_date, $end_date
        ));

        foreach ($journal_entries as $entry) {
            $journal_dates = $this->create_date_range($entry->arrival_date, date('Y-m-d', strtotime($entry->departure_date . ' -1 day')));
            foreach ($journal_dates as $journal_date) {
                $key = "{$entry->lodge_id}_{$entry->type}_{$journal_date}";
                if (isset($availability[$key])) {
                    if ($entry->action == 'reserve') {
                        $availability[$key]['available_rooms'] -= $entry->quantity;
                    } elseif ($entry->action == 'cancel') {
                        $availability[$key]['available_rooms'] += $entry->quantity;
                    }
                }
                else {
                    BookingLogger::warning( "Non-existing Room Type! JournalID: $entry->id, LodgeID: $lodge_id, Type: $entry->type, Date: $journal_date" );
                    $availability[$key] = [
                        'lodge_id' => $entry->lodge_id,
                        'room_capacity' => 0,
                        'type' => $entry->type,
                        'date' => $journal_date,
                        'available_rooms' => -$entry->quantity
                    ];
                }
            }
        }

        // Start transaction for updating the SQL DB
        $this->wpdb->query('START TRANSACTION');

        // Update the SQL DB with the calculated availability
        foreach ($availability as $key => $data) {
            // check if $data['data'] is between start_date and end_date
            if ($data['date'] < $start_date || $data['date'] > $end_date) {
                BookingLogger::warning( "Bug: Invalid Date! LodgeID: $lodge_id, Type: {$data['type']}, Date: {$data['date']}" );
                continue;
            }

            // update the room inventory
            $updated = $this->wpdb->update($this->room_inventory_table, [
                'available_rooms' => $data['available_rooms']
            ], [
                'lodge_id' => $data['lodge_id'],
                'type' => $data['type'],
                'date' => $data['date']
            ]);

            if ($updated === false) {
                $this->wpdb->query('ROLLBACK');
                BookingLogger::error('Failed to update room inventory');
                BookingLogger::error('Database Error: ' . $this->wpdb->last_error);

                // Log the failure into the general journal
                $this->log_into_journal([
                    'lodge_id' => $lodge_id,
                    'action' => 'recalculate_available_rooms.failed',
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'extra' => [
                        'error' => $this->wpdb->last_error,
                        $key => $data
                    ]
                ]);
                return false;
            }
        }

        // Log into the general journal
        $journal_data = [
            'lodge_id' => $lodge_id,
            'action' => 'recalculate_available_rooms',
            'start_date' => $start_date,
            'end_date' => $end_date,
            'extra' => json_encode($availability)
        ];
        $this->log_into_journal($journal_data);

        // Commit transaction
        $this->wpdb->query('COMMIT');
        BookingLogger::info('Recalculate_available_room Succeeded! - LodgeID:' . $lodge_id . ' StartDate:' . $start_date . ' EndDate:' . $end_date);
        return true;
    }


    /**
     * Get available rooms for a given lodge ID and date range.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param string $arrival_date The arrival date in 'Y-m-d' format.
     * @param string $departure_date The departure date in 'Y-m-d' format.
     * @param mixed $trsanction Optional transaction manager instance.
     * @return array An array of available rooms with their details.
     */
    public function get_available_rooms($lodge_id, $arrival_date, $departure_date, $trsanction = null) {

        // Capture args BEFORE any reassignment — func_get_args() reflects
        // modifications to parameter variables in PHP 8+, which would leak
        // the replacement LBDummyTransactionManager into child-class build_query().
        $args = func_get_args();

        // Initialize Transaction manager
        if ($trsanction === null) {
            $trsanction = new LBDummyTransactionManager();
        }

        // Format Dates
        $first_night = date('Y-m-d', strtotime($arrival_date));
        $last_night  = date('Y-m-d', strtotime($departure_date . ' -1 day'));
        $num_days = date_diff(date_create($arrival_date), date_create($departure_date))->days;

        // Handle additional parameters dynamically (e.g., invitation_code in child class)
        $extra_params = array_slice($args, 3); // Get additional arguments beyond the required ones

        // Call build_query() with dynamically passed parameters
        [$sql, $query_params] = $this->build_query($lodge_id, $first_night, $last_night, $num_days, ...$extra_params);

        // Execute the query
        $results = $this->wpdb->get_results($this->wpdb->prepare($sql, ...$query_params));

        // Parse the results
        return array_map(function($result) {
            $result->extra = json_decode($result->note, true) ?: [];
            return $result;
        }, $results);
    }

    protected function build_query($lodge_id, $first_night, $last_night, $num_days) {
        // Compose SQL
        $sql = "
            WITH available_inventory AS (
                SELECT
                    lodge_id,
                    type,
                    MIN(room_capacity) AS room_capacity,
                    MIN(available_rooms) AS available_rooms,
                    COUNT(date) AS date_count
                FROM {$this->room_inventory_table}
                WHERE lodge_id = %d
                AND date BETWEEN %s AND %s
                GROUP BY lodge_id, type
                HAVING available_rooms > 0 AND date_count = %d
            )
            SELECT
                ai.type,
                ai.room_capacity,
                ai.available_rooms,
                ai.date_count,
                COALESCE(rs.note, '') AS note
            FROM available_inventory AS ai
            LEFT JOIN {$this->get_room_spec_table()} AS rs
                ON ai.lodge_id = rs.lodge_id
                AND ai.type = rs.type;
        ";

        // Compose query parameters
        $query_params = [$lodge_id, $first_night, $last_night, $num_days];

        return [$sql, $query_params];
    }


    private function sanitize_digits_and_commas($input) {
        return preg_replace('/[^0-9,]/', '', $input);
    }

    /**
     * Create a date range array from start date to end date.
     *
     * @param string $start_date The start date in 'Y-m-d' format.
     * @param string $end_date The end date in 'Y-m-d' format.
     * @return array An array of dates in 'Y-m-d' format.
     */
    public function get_inventory($lodge_id, $start_date, $end_date) {
        # convert start_date and end_date to MySQL date format
        $start_date = date('Y-m-d', strtotime($start_date));
        $end_date = date('Y-m-d', strtotime($end_date));
        $lodge_id = $this->sanitize_digits_and_commas($lodge_id);

        # get inventory for the given date range
        $results = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM $this->room_inventory_table WHERE lodge_id in ($lodge_id) AND date BETWEEN %s AND %s",
            $start_date, $end_date
        ));

        return $results;
    }

    /**
     * Get reservation journal for a given lodge ID and date range.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param string $start_date The start date in 'Y-m-d' format.
     * @param string $end_date The end date in 'Y-m-d' format.
     * @return array An array of reservation journal entries for the specified lodge and date range.
     */
    public function get_reservation_journal($lodge_id, $start_date, $end_date) {
        # convert start_date and end_date to MySQL date format
        $start_date = date('Y-m-d', strtotime($start_date));
        $end_date = date('Y-m-d', strtotime($end_date));
        $lodge_id = $this->sanitize_digits_and_commas($lodge_id);

        # get reservation journal for the given date range and join with inventory table
        $results = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT J.*, I.room_capacity, I.number_of_rooms, I.available_rooms, I.date
             FROM {$this->get_reservation_journal_table()} J
             JOIN $this->room_inventory_table I ON J.lodge_id = I.lodge_id AND J.type = I.type
             WHERE I.date >= J.arrival_date AND I.date < J.departure_date AND J.lodge_id in ($lodge_id) AND I.date BETWEEN %s AND %s",
            $start_date, $end_date
        ));

        return $results;
    }

    /**
     * Get general journal for a given lodge ID and date range.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param string $start_date The start date in 'Y-m-d' format.
     * @param string $end_date The end date in 'Y-m-d' format.
     * @return array An array of journal entries for the specified lodge and date range.
     */
    public function get_general_journal($start_date, $end_date, $lodge_id=null) {
        # convert start_date and end_date to MySQL date format
        $start_date = date('Y-m-d', strtotime($start_date));
        $end_date = date('Y-m-d', strtotime($end_date));

        # get general journal for the given date range
        if(empty($lodge_id)) {
            $lodge_id = '0'; // Default to 0 if no lodge ID is provided
            $results = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM $this->journal_table WHERE created_at BETWEEN %s AND %s",
                $start_date, $end_date
            ));
        }
        else {
            $lodge_id = $this->sanitize_digits_and_commas($lodge_id);
            $results = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM $this->journal_table WHERE lodge_id in ($lodge_id) AND created_at BETWEEN %s AND %s",
                $start_date, $end_date
            ));
        }

        return $results;
    }

    /**
     * Get all room types for a given lodge ID.
     *
     * @param int $lodge_id The ID of the lodge.
     * @return array An array of room types with their capacities, number of rooms, and notes.
     */
    public function get_room_types($lodge_id) {
        $results = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT DISTINCT type, room_capacity, number_of_rooms, note FROM {$this->get_room_spec_table()} WHERE lodge_id = %d",
            $lodge_id
        ));

        return $results;
    }

    /**
     * Get all room specifications for a given lodge ID, including row IDs.
     *
     * @param int $lodge_id The ID of the lodge.
     * @return array An array of room specification objects.
     */
    public function get_room_specifications($lodge_id) {
        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, lodge_id, type, room_capacity, number_of_rooms, note FROM {$this->get_room_spec_table()} WHERE lodge_id = %d ORDER BY id ASC",
            $lodge_id
        ));
    }

    /**
     * Replace all room specifications for a given lodge ID.
     * Deletes existing specs and inserts the new ones in a transaction.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param array $specs Array of associative arrays with keys: type, room_capacity, number_of_rooms, note.
     * @return bool True on success, false on failure.
     */
    public function save_room_specifications($lodge_id, array $specs): bool {
        $this->wpdb->query('START TRANSACTION');

        $existing_specs = $this->get_room_specifications($lodge_id);

        $delete_result = $this->wpdb->delete($this->get_room_spec_table(), ['lodge_id' => $lodge_id]);
        if ($delete_result === false) {
            $this->wpdb->query('ROLLBACK');
            return false;
        }

        foreach ($specs as $row) {
            $insert_result = $this->wpdb->insert($this->get_room_spec_table(), [
                'lodge_id'        => $lodge_id,
                'type'            => $row['type'],
                'room_capacity'   => (int) $row['room_capacity'],
                'number_of_rooms' => (int) $row['number_of_rooms'],
                'note'            => $row['note'] ?? '',
            ]);
            if ($insert_result === false) {
                $this->wpdb->query('ROLLBACK');
                return false;
            }
        }

        $this->log_into_journal([
            'lodge_id' => $lodge_id,
            'action'   => 'save_room_spec',
            'extra'    => $existing_specs,
        ]);

        $this->wpdb->query('COMMIT');
        return true;
    }

    /**
     * Log confirmation of an email sent to a list of recipients.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param int $journal_id The ID of the journal entry.
     * @param string $email_list Comma-separated list of email addresses.
     * @param string $subject The subject of the email.
     * @param string $email_body The body of the email.
     * @return bool True on success, false on failure.
     */
    public function log_confirmation($lodge_id, $journal_id, $email_list, $subject, $email_body): bool {

        // target_id is the hash of the journal_id
        $target_id = hash('md5', $journal_id);

        // check if we have "log_confirmation" with the same target_id in the journal table
        $result = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM $this->journal_table WHERE lodge_id = %d AND action = 'log_confirmation' AND target_id = %s",
            $lodge_id, $target_id
        ));

        if ($result > 0) {
            return false;
        }

        // log into general journal
        $journal_data = [
            'lodge_id' => $lodge_id,
            'action' => 'log_confirmation',
            'target_id' => $target_id,
            'extra' => json_encode([
                'journal_id' => $journal_id,
                'email_list' => $email_list,
                'subject' => $subject,
                'email_body' => $email_body
            ])
        ];
        $this->log_into_journal($journal_data);

        return true;
    }

    public function log_into_journal($journal_data): LBRetVal {

        // set the default values for journal_data
        $journal_data['requester_id'] = wp_get_current_user()->user_login;

        // if extra is an array or an object, convert it to JSON
        if (isset($journal_data['extra']) &&
            (is_array($journal_data['extra']) || is_object($journal_data['extra']))) {
            $journal_data['extra'] = json_encode((array) $journal_data['extra']);
        }

        // insert into the journal table
        $insert_result = $this->wpdb->insert($this->journal_table, $journal_data);
        if ($insert_result === false) {
            $err_msg = 'Failed to insert into general journal: ' . $this->wpdb->last_error;
            BookingLogger::error($err_msg);
            return new LBRetVal(
                false,
                null,
                $err_msg,
                $journal_data
            );
        }
        return LBRetVal::true();
    }

    protected function create_date_range($start_date, $end_date) {
        $period = new DatePeriod(
            new DateTime($start_date),
            new DateInterval('P1D'),
            (new DateTime($end_date))->modify('+1 day')
        );

        $dates = [];
        foreach ($period as $date) {
            $dates[] = $date->format('Y-m-d');
        }
        return $dates;
    }
}



/** ************************************************************************************************
 * Class LodgeRoomInventoryManagerWithBlockingRoom
 *
 * This class extends the LodgeRoomInventoryManager to add functionality for blocking rooms.
 * It allows for blocking a certain number of rooms for a specific type, within a date range,
 * and associates it with an invitation code and event name.
 *
 ************************************************************************************************ **/
class LodgeRoomInventoryManagerWithBlockingRoom extends LodgeRoomInventoryManager {
    private $blocking_room_table;

    const ROOM_TYPE_SEPARATOR = ';';

    public function __construct() {
        parent::__construct();
        $this->blocking_room_table = $this->wpdb->prefix . 'lrim_blocking_room';
        // $this->check_and_create_blocking_room_table();
    }

    /**
     * Check and create the blocking room table if it doesn't exist.
     */
    public function check_and_create_tables() {
        // Call the parent method to create the room inventory table
        parent::check_and_create_tables();

        //  Create blocking room table
        $charset_collate = $this->wpdb->get_charset_collate();

        // Create blocking room table if it doesn't exist
        if ($this->wpdb->get_var("SHOW TABLES LIKE '$this->blocking_room_table'") != $this->blocking_room_table) {
            // SQL for blocking room table
            $sql_blocking_room = "CREATE TABLE $this->blocking_room_table (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lodge_id INT UNSIGNED NOT NULL,
                type VARCHAR(255) NOT NULL,
                blocking_rooms INT NOT NULL,
                blocking_start_date DATE NOT NULL,
                blocking_end_date DATE NOT NULL,
                event_name VARCHAR(255),
                invitation_code VARCHAR(255) NOT NULL,
                note VARCHAR(1024),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX lodge_id_idx (lodge_id)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql_blocking_room);
        }
    }

    /**
     * Block rooms based on the provided parameters.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param string $type The type of room to block.
     * @param int $blocking_rooms The number of rooms to block.
     * @param string $blocking_start_date The start date for blocking rooms.
     * @param string $blocking_end_date The end date for blocking rooms.
     * @param string $invitation_code The invitation code for the blocking room.
     * @param string $event_name The name of the event associated with the blocking.
     * @param string $note Additional notes for the blocking.
     * @return bool True on success, false on failure.
     */
    public function block_room($lodge_id, $type, $blocking_rooms, $blocking_start_date, $blocking_end_date, $invitation_code, $event_name, $note = '') {
        // Start transaction
        $this->wpdb->query('START TRANSACTION');


        // Insert blocking room information
        $insert_result = $this->wpdb->insert($this->blocking_room_table, [
            'lodge_id' => $lodge_id,
            'type' => $type,
            'blocking_rooms' => $blocking_rooms,
            'blocking_start_date' => $blocking_start_date,
            'blocking_end_date' => $blocking_end_date,
            'invitation_code' => $invitation_code,
            'event_name' => $event_name,
            'note' => $note
        ]);

        // Log into the general journal
        $extra_log = [
            'type' => $type,
            'blocking_rooms' => $blocking_rooms,
            'invitation_code' => $invitation_code,
            'event_name' => $event_name,
        ];
        $extra_log = $this->compose_extra_log($extra_log, $note);

        if($insert_result !== false) {
            $journal_data = [
                'lodge_id' => $lodge_id,
                'action' => 'block_room',
                'start_date' => $blocking_start_date,
                'end_date' => $blocking_end_date,
                'target_id' => $invitation_code,
                'extra' => $extra_log
            ];
            $this->log_into_journal($journal_data);

            // Commit transaction
            BookingLogger::info("Block_room Succeeded! - LodgeID:$lodge_id,  InvitationCode:$invitation_code, Type: $type" );
            $this->wpdb->query('COMMIT');
        }
        // Rollback transaction if any step fails
        else {
            BookingLogger::error('Failed to block_room');
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $this->wpdb->query('ROLLBACK');

            // Log the failure into the general journal
            $extra_log[ 'error' ] = $this->wpdb->last_error;
            $this->log_into_journal([
                'lodge_id' => $lodge_id,
                'action' => 'block_room.failed',
                'start_date' => $blocking_start_date,
                'end_date' => $blocking_end_date,
                'target_id' => $invitation_code,
                'extra' => $extra_log
            ]);
            return false;
        }

        return $insert_result !== false;
    }

    /**
     * Unblock rooms based on the invitation code.
     *
     * @param string $invitation_code The invitation code for the blocking room.
     * @return bool True on success, false on failure.
     */
    public function unblock_rooms($invitation_code) {

        // Get blocking room information
        $blocking_room = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM $this->blocking_room_table WHERE invitation_code = %s",
            $invitation_code
        ));

        if (!$blocking_room) {
            return false;
        }

        // Get lodge_id
        $lodge_id = $blocking_room->lodge_id;


        // Start transaction
        $this->wpdb->query('START TRANSACTION');

        // Delete blocking room
        $result = $this->wpdb->delete($this->blocking_room_table, [
            'invitation_code' => $invitation_code
        ]);

        // Log into the general journal
        if($result !== false) {
            $journal_data = [
                'lodge_id' => $lodge_id,
                'action' => 'unblock_rooms',
                'target_id' => $invitation_code
            ];
            $this->log_into_journal($journal_data);

            // Commit transaction
            BookingLogger::info('Unblock_rooms Succeeded! - LodgeID:' . $lodge_id . ' InvitationCode:' . $invitation_code);
            $this->wpdb->query('COMMIT');
        } else {
            BookingLogger::error('Failed to unblock_rooms');
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $this->wpdb->query('ROLLBACK');
            // Log the failure into the general journal
            $this->log_into_journal([
                'lodge_id' => $lodge_id,
                'action' => 'unblock_rooms.failed',
                'target_id' => $invitation_code,
                'extra' => ['error' => $this->wpdb->last_error]
            ]);
        }

        return $result !== false;
    }

    /**
     * Populate the room inventory with blocking room information.
     *
     * @param int $lodge_id The ID of the lodge.
     * @param string $start_date The start date for the inventory.
     * @param string $end_date The end date for the inventory.
     * @return bool True on success, false on failure.
     */
    public function populate_room_inventory($lodge_id, $start_date, $end_date) {

        BookingLogger::info('populate_room_inventory - Start! - LodgeID:' . $lodge_id . ' StartDate:' . $start_date . ' EndDate:' . $end_date);

        // Call the parent method to populate the room inventory
        $populate_result = parent::populate_room_inventory($lodge_id, $start_date, $end_date);
        if (!$populate_result) {
            return false;
        }

        // Get blocking room information between start_date and end_date
        $blocking_rooms = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT B.*, S.room_capacity
             FROM $this->blocking_room_table B
             JOIN {$this->get_room_spec_table()} S ON B.lodge_id = S.lodge_id AND B.type = S.type
             WHERE B.lodge_id = %d AND blocking_start_date < %s AND blocking_end_date > %s",
             $lodge_id, $end_date, $start_date
        ));

        // Start transaction
        $this->wpdb->query('START TRANSACTION');

        try {
            // Adjust the room_inventory_table based on blocking room information
            foreach ($blocking_rooms as $block) {
                // Create a new room type for the blocked room
                $blocked_room_type = $block->type . self::ROOM_TYPE_SEPARATOR . $block->invitation_code;

                // Format blocking start and end dates
                $blocking_start_date = max($start_date, date('Y-m-d', strtotime($block->blocking_start_date)));
                $blocking_end_date = min($end_date, date('Y-m-d', strtotime($block->blocking_end_date)));

                // Create date range for blocking
                $dates = $this->create_date_range($blocking_start_date, date('Y-m-d', strtotime("$blocking_end_date -1 day")));

                foreach ($dates as $date) {
                    // Decrease the number of rooms from the original room type
                    $update_result = $this->wpdb->query($this->wpdb->prepare(
                        "UPDATE $this->room_inventory_table
                         SET available_rooms = available_rooms - %d, number_of_rooms = number_of_rooms - %d
                         WHERE lodge_id = %d AND type = %s AND date = %s",
                        $block->blocking_rooms, $block->blocking_rooms, $block->lodge_id, $block->type, $date
                    ));

                    if ($update_result === false) {
                        throw new Exception("Failed to update room type: {$block->blocking_rooms} with number_of_room {$block->blocking_rooms} on date: $date ");
                    }

                    // Increase the number of rooms for the blocked room type
                    $existing_blocked = $this->wpdb->get_var($this->wpdb->prepare(
                        "SELECT COUNT(*) FROM $this->room_inventory_table
                         WHERE lodge_id = %d AND type = %s AND date = %s",
                        $block->lodge_id, $blocked_room_type, $date
                    ));

                    if ($existing_blocked) {
                        $update_result = $this->wpdb->query($this->wpdb->prepare(
                            "UPDATE $this->room_inventory_table
                             SET available_rooms = available_rooms + %d, number_of_rooms = number_of_rooms + %d
                             WHERE lodge_id = %d AND type = %s AND date = %s",
                            $block->blocking_rooms, $block->blocking_rooms, $block->lodge_id, $blocked_room_type, $date
                        ));
                    } else {
                        $update_result = $this->wpdb->insert($this->room_inventory_table, [
                            'lodge_id' => $block->lodge_id,
                            'type' => $blocked_room_type,
                            'room_capacity' => $block->room_capacity,
                            'number_of_rooms' => $block->blocking_rooms,
                            'available_rooms' => $block->blocking_rooms,
                            'date' => $date
                        ]);
                    }

                    if ($update_result === false) {
                        throw new Exception('Failed to update or insert blocked room type');
                    }
                }

                // Log into the general journal
                $extra_log = $this->compose_extra_log([
                        'type' => $block->type,
                        'blocking_rooms' => $block->blocking_rooms,
                        'invitation_code' => $block->invitation_code,
                        'event_name' => $block->event_name,
                    ],
                    $block->note
                );

                $journal_data = [
                    'lodge_id' => $block->lodge_id,
                    'action' => 'adjust_room_inventory_for_blocking_rooms',
                    'start_date' => $block->blocking_start_date,
                    'end_date' => $block->blocking_end_date,
                    'target_id' => $block->invitation_code,
                    'extra' => json_encode($extra_log)
                ];
                $this->log_into_journal($journal_data);
            }

            // Commit transaction
            $this->wpdb->query('COMMIT');
        } catch (Exception $e) {
            // Rollback transaction if any step fails
            BookingLogger::error('Database Error: ' . $this->wpdb->last_error);
            $this->wpdb->query('ROLLBACK');
            // Log the failure into the general journal
            $this->log_into_journal([
                'lodge_id' => $lodge_id,
                'action' => 'populate_room_inventory.failed',
                'start_date' => $start_date,
                'end_date' => $end_date,
                'extra' => ['error' => $e->getMessage()]
            ]);
            return false;
        }

        return true;
    }


    /**
     * Build the SQL query for getting available rooms, optionally with an invitation code.
     *
     * @param int $lodge_id Lodge ID.
     * @param string $first_night First night in 'Y-m-d' format.
     * @param string $last_night Last night in 'Y-m-d' format.
     * @param int $num_days Number of days in the date range.
     * @param string|null $invitation_code Optional invitation code to filter room types.
     * @return array SQL query and parameters for prepared statement.
     */
    protected function build_query($lodge_id, $first_night, $last_night, $num_days, $invitation_code = null) {
        $seperator = self::ROOM_TYPE_SEPARATOR;

        // Compose SQL
        $sql = "
            WITH available_inventory AS (
                SELECT
                    lodge_id,
                    type,
                    MIN(room_capacity) AS room_capacity,
                    MIN(available_rooms) AS available_rooms,
                    COUNT(date) AS date_count
                FROM {$this->room_inventory_table}
                WHERE lodge_id = %d
                AND date BETWEEN %s AND %s
                GROUP BY lodge_id, type
                HAVING available_rooms > 0 AND date_count = %d
            )
            SELECT
                TRIM(SUBSTRING_INDEX(ai.type, '$seperator', 1))  as type,
                ai.room_capacity,
                ai.available_rooms,
                ai.date_count,
                COALESCE(rs.note, '') AS note
            FROM available_inventory AS ai
            LEFT JOIN {$this->get_room_spec_table()} AS rs
                ON ai.lodge_id = rs.lodge_id
                AND TRIM(SUBSTRING_INDEX(ai.type, '$seperator', 1)) = rs.type
        ";

        if ($invitation_code) {
            $sql .= " WHERE SUBSTRING_INDEX(ai.type, '$seperator', -1) = '%s';";
        } else {
            $sql .= " WHERE ai.type NOT LIKE '%$seperator%';";
        }

        $query_params = [$lodge_id, $first_night, $last_night, $num_days];
        if ($invitation_code) {
            $query_params[] = $invitation_code;
        }

        return [$sql, $query_params];
    }


    /**
     * Get blockable rooms based on the invitation code.
     *
     * @param int $lodge_id Lodge ID.
     * @param string $arrival_date Arrival date in 'Y-m-d' format.
     * @param string $departure_date Departure date in 'Y-m-d' format.
     * @param string $invitation_code Invitation code to filter blockable rooms.
     * @return array List of blockable rooms with their types and available rooms.
     */
    public function get_blockable_rooms($lodge_id, $arrival_date, $departure_date, $invitation_code) {
        // First, get the available rooms using the existing method
        $available_rooms = parent::get_available_rooms($lodge_id, $arrival_date, $departure_date);

        // remove room with room_type ends with invitation_code
        $available_rooms = array_filter($available_rooms, function($room) use ($invitation_code) {
            return strpos($room->type, self::ROOM_TYPE_SEPARATOR . $invitation_code) === false;
        });

        // Prepare the SQL to get the minimum number of rooms for each type with the invitation code
        $seperator = self::ROOM_TYPE_SEPARATOR;
        $sql = "
            SELECT type, MIN(number_of_rooms) as blockable_rooms
            FROM $this->room_inventory_table
            WHERE lodge_id = %d
            AND date BETWEEN %s AND %s
            AND type LIKE %s
            GROUP BY type
        ";
        $invitation_code_like = "%{$seperator}{$invitation_code}";  // Adding the invitation code as a suffix to the room type
        $blockable_results = $this->wpdb->get_results($this->wpdb->prepare(
            $sql,
            $lodge_id, $arrival_date, date('Y-m-d', strtotime($departure_date . ' -1 day')), $invitation_code_like
        ));

        // Merge the results
        foreach ($blockable_results as $blockable) {
            // Strip the invitation code from the room type
            $room_type = explode(self::ROOM_TYPE_SEPARATOR, $blockable->type)[0];

            // Check if this room type is already in the available rooms array
            $found = false;
            foreach ($available_rooms as &$available) {
                if ($available->type === $room_type) {
                    $available->available_rooms += $blockable->blockable_rooms;
                    $found = true;
                    break;
                }
            }

            // If the room type was not found in the available rooms, add it
            if (!$found) {
                $available_rooms[] = (object)[
                    'type' => $room_type,
                    'available_rooms' => $blockable->blockable_rooms
                ];
            }
        }

        // Clean up the results with an arry with only type and available_rooms
        $available_rooms = array_map(function($room) {
            return (object)[
                'type' => $room->type,
                'available_rooms' => $room->available_rooms
            ];
        }, $available_rooms);

        // sort by type
        usort($available_rooms, function($a, $b) {
            return strcmp($a->type, $b->type);
        });

        return $available_rooms;
    }

    /**
     * Reserve a room with an optional invitation code.
     *
     * @param int $lodge_id Lodge ID.
     * @param string $room_type Room type, possibly with an invitation code.
     * @param string $arrival_date Arrival date in 'Y-m-d' format.
     * @param string $departure_date Departure date in 'Y-m-d' format.
     * @param int $quantity Number of rooms to reserve.
     * @param int $requester_id ID of the requester.
     * @param int $entry_id Entry ID for the reservation.
     * @param string $invitation_code Optional invitation code to modify the room type.
     * @param string $note Optional note for the reservation.
     * @param LBTransactionManager|null $trsanction Optional transaction manager for external/nested transactions.
     * @return int Journal ID of the reservation on success, or 0 on failure.
     */
    public function reserve($lodge_id, $room_type, $arrival_date, $departure_date, $quantity, $requester_id, $entry_id, $invitation_code, $note="", $trsanction=null): int {

        if ($trsanction == null) {
            $trsanction = new LBTransactionManager();
        }

        # if invitation code is provided, modify the room type
        if (!empty($invitation_code)) {
            $room_type = $room_type . self::ROOM_TYPE_SEPARATOR . $invitation_code;
        }

        return parent::reserve($lodge_id, $room_type, $arrival_date, $departure_date, $quantity, $requester_id, $entry_id, $note, $trsanction);
    }

    /**
     * Check if an invitation code has been used in the room inventory.
     *
     * @param int $lodge_id Lodge ID to check.
     * @param string $invitation_code Invitation code to search for.
     * @return bool True if the invitation code is used, false otherwise.
     */
    public function is_invitation_code_used($lodge_id, $invitation_code) {
        $like = '%' . self::ROOM_TYPE_SEPARATOR . $this->wpdb->esc_like($invitation_code);
        $results = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM $this->room_inventory_table
             WHERE lodge_id = %d AND type LIKE %s",
            $lodge_id, $like
        ));

        return $results > 0;
    }

    /**
     * Get inventory for a date range, separating invitation codes from room types.
     *
     * @param int $lodge_id Lodge ID.
     * @param string $start_date Start date in 'Y-m-d' format.
     * @param string $end_date End date in 'Y-m-d' format.
     * @return array Inventory entries with separated room types and invitation codes.
     */
    public function get_inventory($lodge_id, $start_date, $end_date) {
        $results = parent::get_inventory($lodge_id, $start_date, $end_date);

        // Seperate the invitation coe from the room types in the results, and then add the invitation code into the results
        foreach ($results as $result) {
            $parts = explode(self::ROOM_TYPE_SEPARATOR, $result->type);
            $result->type = $parts[0];
            $result->invitation_code = count($parts) > 1 ? $parts[1] : '';
        }

        return $results;
    }

    /**
     * Get reservation journal for a date range, separating invitation codes from room types.
     *
     * @param int $lodge_id Lodge ID.
     * @param string $start_date Start date in 'Y-m-d' format.
     * @param string $end_date End date in 'Y-m-d' format.
     * @return array Reservation journal entries with separated room types and invitation codes.
     */
    public function get_reservation_journal($lodge_id, $start_date, $end_date) {
        $results = parent::get_reservation_journal($lodge_id, $start_date, $end_date);

        // Seperate the invitation coe from the room types in the results, and then add the invitation code into the results
        foreach ($results as $result) {
            $parts = explode(self::ROOM_TYPE_SEPARATOR, $result->type);
            $result->type = $parts[0];
            $result->invitation_code = count($parts) > 1 ? $parts[1] : '';
        }

        return $results;
    }

    /**
     * Get event information by invitation code.
     *
     * @param string $invitation_code Invitation code to search for.
     * @return object|null Event information or null if not found.
     */
    public function get_event_info($invitation_code) {
        $results = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM $this->blocking_room_table WHERE invitation_code = %s",
            $invitation_code
        ));

        return $results;
    }
}


// =================================================================================================
//
//  Lodge Room Inventory Manager for Gravity Form Booking
//
// =================================================================================================
class LodgeRoomInventoryManagerShimLayer extends LodgeRoomInventoryManagerWithBlockingRoom {

    use SingletonTrait;

    private function __construct()
    {
        parent::__construct();
    }

    /**
     * Batch reserve or rereserve rooms, optionally unreserving previous reservations first.
     *
     * @param array $reserve_requests    Array of new reservation requests.
     * @param array $unreserve_journal_ids Optional array of previous journal IDs to unreserve (index-matched to $reserve_requests).
     * @param LBTransactionManager|null $trsation_manager Optional transaction manager for external/nested transactions.
     * @return array|false Array of new journal IDs on success, false on failure (rollback).
     */
    public function batch_reserve($requester_id, $reserve_requests, $unreserve_journal_ids = []): LBRetVal {
        $transaction_manager = new LBTransactionManager();
        $transaction_manager->beginTransaction();

        // 1. Unreserve previous journals if provided
        if (!empty($unreserve_journal_ids)) {
            foreach ($unreserve_journal_ids as $i => $prev_jid) {
                if ($prev_jid) {
                    $note = '';
                    $res = $this->unreserve($requester_id, $prev_jid, $note, $transaction_manager);
                    if ($res === false) {
                        $transaction_manager->rollback();

                        // Log the error into the general journal
                        $extra_log = [
                            'error'  => $this->wpdb->last_error,
                            'index'  => $i,
                            'journal_id' => $prev_jid
                        ];
                        $journal_data = [
                            'lodge_id' => 0,
                            'action' => 'batch_reserve.failed',
                            'target_id' => $prev_jid,
                            'extra' => $extra_log
                        ];
                        $this->log_into_journal($journal_data);

                        // Return failure with error message
                        return new LBRetVal(
                            false,
                            null,
                            "Failed to unreserve previous journal ID: $prev_jid",
                            $extra_log
                        );
                    }
                }
            }
        }

        // 2. Reserve new rooms
        $journal_ids = [];
        foreach ($reserve_requests as $i => $req) {
            if (empty($req['room_type'])) {
                $transaction_manager->rollback();
                return new LBRetVal(
                    false,
                    null,
                    'Room type is required for reservation request at index: ' . $i,
                    ['index'=>$i, 'request'=>$req]
                );
            }
            $jid = $this->reserve(
                $req['lodge_id'], $req['room_type'], $req['arrival_date'],
                $req['departure_date'], $req['quantity'], $requester_id,
                $req['entry_id'], $req['invitation_code'], $req['note'], $transaction_manager
            );
            // BookingLogger::debug("Batch reserve request: " . json_encode($req) . " - Journal ID: " . $jid);
            if (!$jid) {
                // Rollback transaction and log the error
                $transaction_manager->rollback();

                // Log the error into the general journal
                $extra_log = [
                    'error'   => $this->wpdb->last_error,
                    'index'   => $i,
                    'request' => $req
                ];
                $journal_data = [
                    'lodge_id' => $req['lodge_id'],
                    'action' => 'batch_reserve.failed',
                    'target_id' => 'reserve',
                    'extra' => $extra_log
                ];
                $this->log_into_journal($journal_data);

                // Return failure with error message
                return new LBRetVal(
                    false,
                    null,
                    'Failed to reserve room for request at index: ' . $i,
                    $extra_log
                );
            }
            $journal_ids[] = $jid;
        }

        $transaction_manager->commit();
        return new LBRetVal(
            true,
            $journal_ids,
        );
    }

    /**
     * Get available rooms for a specific room type.
     *
     * @param int $lodge_id Lodge ID.
     * @param string $arrival_date Arrival date in 'Y-m-d' format.
     * @param string $departure_date Departure date in 'Y-m-d' format.
     * @param string $room_type Room type to filter by.
     * @param string|null $invitation_code Optional invitation code to filter by.
     * @param LBTransactionManager|null $trsanction Optional transaction manager for external/nested transactions.
     * @return array Filtered available rooms matching the specified room type.
     */
    public function get_available_room($lodge_id, $arrival_date, $departure_date, $room_type, $invitation_code = null, $trsanction=null) {

        if ($trsanction == null) {
            $trsanction = new LBDummyTransactionManager();
        }

        // Get all available rooms using get_available_rooms
        $all_available_rooms = $this->get_available_rooms($lodge_id, $arrival_date, $departure_date, $invitation_code);

        // Filter results for the specific room type
        $filtered_results = array_filter($all_available_rooms, function ($room) use ($room_type) {
            return $room->type === $room_type;
        });

        // Reindex the filtered results to ensure compatibility
        $filtered_results = array_values($filtered_results);

        return $filtered_results;
    }

    /**
     * Get available rooms while temporarily unreserving a specific reservation.
     *
     * This method is used to check available rooms by temporarily unreserving a reservation.
     *
     * @param int $lodge_id Lodge ID.
     * @param string $arrival_date Arrival date in 'Y-m-d' format.
     * @param string $departure_date Departure date in 'Y-m-d' format.
     * @param int $journal_id Journal ID of the reservation to unreserve.
     * @param string|null $invitation_code Optional invitation code to filter by.
     * @return array Available rooms after unreserving the specified reservation.
     */
    public function get_available_rooms_with_cancellation($lodge_id, $arrival_date, $departure_date, $journal_id, $invitation_code = null) {
        $trsanction = new LBTransactionManager();

        try {
            // Start the transaction
            $trsanction->beginTransaction();

            // Unreserve the specified reservation
            $unreserve_result = $this->unreserve('system', $journal_id, "Temporary unreserve for availability check", $trsanction);

            if ($unreserve_result === false) {
                BookingLogger::error("get_available_rooms_with_cancellation - Failed to unreserve and include the reserved room into the available rooms");
            }

            // Get the available rooms after the unreserve
            $available_rooms = $this->get_available_rooms($lodge_id, $arrival_date, $departure_date, $invitation_code);

            // Rollback the transaction to undo the unreserve operation
            $trsanction->rollback();

            // Return the available rooms
            return $available_rooms;
        } catch (Exception $e) {
            // Rollback in case of any errors
            $trsanction->rollback();
            throw $e; // Rethrow the exception for further handling
        }
    }
}



# Check indexes
// show index from skibacs_lrim_blocking_room;
// show index from skibacs_lrim_room_inventory;
// show index from skibacs_lrim_room_specifications;
// show index from skibacs_lrim_reservation_journal;

# Modify journal table
// ALTER TABLE `skibacs_lrim_journal`
// MODIFY COLUMN `extra` LONGTEXT COLLATE utf8mb4_unicode_ci NOT NULL;