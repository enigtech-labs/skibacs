<?php
// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\lodge\core\CardSettingAbstract;

/**
 * DoorcodeSetting
 * Handles saving door code and SMS template settings.
 */
class DoorcodeSetting extends CardSettingAbstract
{
    private const DOORCODE_OPTIONS_KEY = SLB_ABBR . '_doorcode_options';

    protected function save_doorcode(array $form_data): string
    {
        $opts = self::get_doorcode_options();

        $new_code = isset($form_data['new_door_code']) ? preg_replace('/\D/', '', $form_data['new_door_code']) : '';
        $eff_date = isset($form_data['new_door_code_effective']) ? $form_data['new_door_code_effective'] : '';
        $message_template = isset($form_data['message_template']) ? trim($form_data['message_template']) : '';

        if (empty($new_code)) {
            throw new \Exception('door code cannot be empty.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $eff_date)) {
            throw new \Exception('Effective date is invalid.');
        }
        if (strtotime($eff_date) < strtotime('today')) {
            throw new \Exception('Effective date must be today or later.');
        }
        if (empty($message_template)) {
            throw new \Exception('Message template is required.');
        }
        if (strpos($message_template, '{door_code}') === false) {
            throw new \Exception('Message template must include {door_code}.');
        }

        $opts['doorcode_enabled'] = isset($form_data['doorcode_enabled']) && $form_data['doorcode_enabled'] === '1';
        $opts['new_door_code'] = $new_code;
        $opts['new_door_code_effective'] = $eff_date;
        $opts['message_template'] = $message_template;
        self::set_doorcode_options($opts);

        // Log the change
        $lodge_id = $this->session->get_config()['winter_booking']['lodge_id'];
        $this->session->get_lodge_room_inventory_manager()->log_into_journal([
            'lodge_id' => $lodge_id,
            'action' => 'set_doorcode',
            'extra' => [
                'doorcode_enabled' => $opts['doorcode_enabled'],
                'current_door_code' => $opts['current_door_code'],
                'new_door_code' => $new_code,
                'new_door_code_effective' => $eff_date,
                'message_template' => $message_template
            ]
        ]);

        return "New door code set to: $new_code, effective from: $eff_date, message template updated.";
    }

    // --- Static helpers (also used by LodgeRoomAdmin for SMS scheduling) ---

    public static function get_doorcode_options()
    {
        $opts = get_option(self::DOORCODE_OPTIONS_KEY, []);
        if (empty($opts['current_door_code'])) {
            $opts['current_door_code'] = self::generate_door_code();
        }
        if (empty($opts['new_door_code'])) {
            $opts['new_door_code'] = '';
        }
        if (empty($opts['new_door_code_effective'])) {
            $opts['new_door_code_effective'] = '';
        }
        if (empty($opts['doorcode_enabled'])) {
            $opts['doorcode_enabled'] = false;
        }
        return $opts;
    }

    public static function set_doorcode_options($opts)
    {
        update_option(self::DOORCODE_OPTIONS_KEY, $opts);
    }

    public static function generate_door_code()
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public static function default_effective_date()
    {
        return date('Y-m-01', strtotime('first day of next month'));
    }
}
