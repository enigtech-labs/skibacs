<?php
namespace core;

use \Exception;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}


// =================================================================================================
//
//  Database Manager
//
// =================================================================================================
class DatabaseManagerAbstract
{
    protected $wpdb;

    protected $journal_table_name;
    protected $transaction_table_name;

    protected function __construct()
    {
        global $wpdb;
        $this->wpdb = $wpdb;

        $this->journal_table_name = $wpdb->prefix . static::ABBR . '_journal';
    }

    /**
     * Check if the journal table exists, and create it if not.
     * This method should be called during plugin activation or initialization.
     */
    public function check_and_create_tables(): Result
    {
        $charset_collate = $this->wpdb->get_charset_collate();
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        try {
            // === Journal Table ===
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic table name is intentionally constructed from trusted plugin configuration.
            if ($this->wpdb->get_var("SHOW TABLES LIKE '$this->journal_table_name'") != $this->journal_table_name) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic DDL for custom table management.
                $sql = "CREATE TABLE {$this->journal_table_name} (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    scope VARCHAR(64),
                    action VARCHAR(64) NOT NULL,
                    target_id VARCHAR(128),
                    requester_id VARCHAR(128) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    extra TEXT NOT NULL,
                    INDEX idx_created_at (created_at),
                    INDEX idx_action (action)
                ) $charset_collate;";
                dbDelta($sql);
            }

            return Result::success("Tables checked/created successfully");

        } catch (\Exception $e) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
            error_log("DB Table Creation Error: " . $e->getMessage());
            return Result::failure("Failed creating tables", null, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Log an entry into the general journal.
     *
     * @param array $journal_data An associative array containing journal data.
     * @return Result A Result object indicating success or failure.
     */
    public function log_into_journal($scope, $action, $target_id, $extra = null): Result
    {

        // if extra is an array or an object, convert it to JSON
        if (!empty($extra) && (is_array($extra) || is_object($extra))) {
            $extra = json_encode((array) $extra);
        }

        // set the default values for journal_data
        $journal_data = [
            'scope' => $scope,
            'action' => $action,
            'target_id' => $target_id,
            'requester_id' => wp_get_current_user()->user_login,
            'extra' => $extra,
        ];

        // insert into the journal table
        $journal_table_name = $this->journal_table_name;
        $insert_result = $this->wpdb->insert($journal_table_name, $journal_data);
        if ($insert_result === false) {
            $err_msg = 'Failed to insert into general journal: ' . $this->wpdb->last_error;
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
            error_log($err_msg);
            return new Result(
                false,
                null,
                $err_msg,
                $journal_data
            );
        }
        return Result::true();
    }

    /**
     * Get general journal for a given date range.
     *
     * @param string $start_date The start date in 'Y-m-d' format.
     * @param string $end_date The end date in 'Y-m-d' format.
     * @return array An array of journal entries for the specified date range.
     */
    public function get_general_journal($start_date, $end_date)
    {
        # convert start_date and end_date to MySQL date format
        $start_date = gmdate('Y-m-d', strtotime($start_date));
        $end_date = gmdate('Y-m-d', strtotime($end_date));

        # get general journal for the given date range
        $journal_table_name = $this->journal_table_name;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Dynamic table name is intentionally constructed from trusted plugin configuration.
        $results = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM $journal_table_name WHERE created_at BETWEEN %s AND %s",
            $start_date,
            $end_date
        ));

        return $results;
    }


}


