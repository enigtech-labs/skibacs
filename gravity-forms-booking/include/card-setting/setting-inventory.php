<?php
// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\lodge\core\CardSettingAbstract;

/**
 * InventorySetting
 * Handles populating room inventory and uploading room spec CSV.
 */
class InventorySetting extends CardSettingAbstract
{
    protected function populate_inventory(array $form_data): string
    {
        list($lodge_id, $start_date, $end_date) = $this->get_post_data($form_data);
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $populate_result = $inventory_manager->populate_room_inventory($lodge_id, $start_date, $end_date);
        if (!$populate_result) {
            throw new \Exception("No room specifications found for Lodge ID $lodge_id. Please upload room specifications first.");
        }
        $inventory_manager->recalculate_available_rooms($lodge_id, $start_date, $end_date);
        return "Room inventory has been populated for Lodge ID $lodge_id from $start_date to $end_date.";
    }

    protected function upload_csv(array $form_data): string
    {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
            $csv_file = $_FILES['csv_file']['tmp_name'];
            $data = array_map('str_getcsv', file($csv_file));
            $inventory_manager = $this->session->get_lodge_room_inventory_manager();
            $inventory_manager->load_room_spec_from_csv($data);
            return 'Room specification CSV has been uploaded successfully.';
        } else {
            throw new \Exception('Failed to upload CSV file.');
        }
    }

    private function get_post_data(array $form_data)
    {
        $lodge_id = sanitize_text_field($form_data['lodge_id'] ?? '');
        $start_date = sanitize_text_field($form_data['start_date'] ?? '');
        $end_date = sanitize_text_field($form_data['end_date'] ?? '');
        if (empty($lodge_id) || empty($start_date) || empty($end_date)) {
            throw new \Exception('Please provide all required information.');
        }
        if (strtotime($start_date) >= strtotime($end_date)) {
            throw new \Exception('Start date must be before end date.');
        }
        return array($lodge_id, $start_date, $end_date);
    }
}
