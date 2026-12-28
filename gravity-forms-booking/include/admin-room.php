<?php
// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\lodge\core\AdminCardAbstract;
use skibacs\lodge\core\PluginEventListener;

class LodgeRoomAdmin extends AdminCardAbstract implements PluginEventListener
{
    use PricingStructure;

    public const TITLE = 'Lodge Admin';
    private const DAILY_SMS_HOOK = 'doorcode_send_daily_sms';

    public function __construct($session, $parent_slug)
    {
        // First sub-menu use the same slug as the parent
        parent::__construct($session, $parent_slug, $parent_slug);

        $this->CARD_SETTINGS = SLB_PLUGIN_DIR . 'include/card-setting/manifast-lodge.php';
        $this->CARD_TEMPLATE_ROOT = SLB_PLUGIN_DIR . 'template/card/';
    }

    protected function enqueue_scripts_internal($hook)
    {
        wp_enqueue_style(
            'settings-card-style',
            SLB_PLUGIN_URL . 'asset/css/settings-card.css',
            [],
            '1.0.4'
        );
        wp_enqueue_script('jquery');
    }

    public static function is_sms_available(): bool {
        return function_exists('Joy_Of_Text_Plugin');
    }

    // =========================================================================
    //  Plugin lifecycle hooks (cascaded from LodgeTopLevelAdmin)
    // =========================================================================

    public function on_plugin_load(): void {
        if (self::is_sms_available()) {
            add_action(self::DAILY_SMS_HOOK, [self::class, 'send_daily_sms']);
        }
    }

    public function on_plugin_activate(): void {
        if (self::is_sms_available()) {
            self::schedule_daily_sms();
        }
    }

    public function on_plugin_deactivate(): void { self::unschedule_daily_sms(); }

    // =========================================================================
    //  SMS Scheduling
    // =========================================================================

    private static function schedule_daily_sms(): void
    {
        if (!wp_next_scheduled(self::DAILY_SMS_HOOK)) {
            $timezone = wp_timezone();
            $now = new DateTime('now', $timezone);
            $next_1pm = clone $now;
            $next_1pm->setTime(13, 0, 0);
            if ($now->getTimestamp() >= $next_1pm->getTimestamp()) {
                $next_1pm->modify('+1 day');
            }

            wp_schedule_event($next_1pm->getTimestamp(), 'daily', self::DAILY_SMS_HOOK);
            BookingLogger::info('Attempt to schedule a daily SMS sending at 1PM.' . ' Next run: ' . $next_1pm->format('Y-m-d H:i:s'));

            $timestamp = wp_next_scheduled(self::DAILY_SMS_HOOK);
            if ($timestamp) {
                BookingLogger::info('Event is scheduled. Next run: ' . date('Y-m-d H:i:s', $timestamp));
            } else {
                BookingLogger::error('Event is NOT scheduled!');
            }
        }
    }

    private static function unschedule_daily_sms(): void
    {
        $timestamp = wp_next_scheduled(self::DAILY_SMS_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::DAILY_SMS_HOOK);
            BookingLogger::info('Unscheduled daily SMS sending.');
        }
    }

    // =========================================================================
    //  Phone number collection for SMS
    // =========================================================================

    public static function get_phone_numbers($target_date): array
    {
        $session = BookingSession::get_instance();
        $inventory_manager = $session->get_lodge_room_inventory_manager();

        $target_date_str = $target_date->format('Y-m-d');
        $day_after_tomorrow_str = $target_date->modify('+1 day')->format('Y-m-d');

        $winter_lodge_id = $session->get_config()['winter_booking']['lodge_id'];
        $summer_lodge_id = $session->get_config()['summer_booking']['lodge_id'];
        if (empty($winter_lodge_id) || empty($summer_lodge_id)) {
            BookingLogger::error('Winter or Summer lodge ID is not set in the session config.');
            return [];
        }
        $lodge_id = "$winter_lodge_id,$summer_lodge_id";

        $reservation_journal = $inventory_manager->get_reservation_journal($lodge_id, $target_date_str, $day_after_tomorrow_str);

        if (empty($reservation_journal)) {
            return [];
        }

        $cancelled_target_ids = array_column(
            array_filter($reservation_journal, function($item) {
                return $item->action === 'cancel';
            }),
            'target_id'
        );

        $numbers = [];
        foreach ($reservation_journal as $item) {
            if (
                $item->action === 'reserve' &&
                !in_array($item->id, $cancelled_target_ids) &&
                !empty($item->arrival_date) &&
                (new DateTime($item->arrival_date))->format('Y-m-d') === $target_date_str
            ) {
                $extra = json_decode($item->note);
                if (!empty($extra->phone)) {
                    $numbers[] = $extra->phone;
                }
            }
        }

        $unique_numbers = array_unique(array_filter($numbers, function($n) {
            return preg_match('/^\+?\d{10,15}$/', $n);
        }));

        return array_values($unique_numbers);
    }

    // =========================================================================
    //  Daily SMS and door code transition
    // =========================================================================

    public static function send_daily_sms()
    {
        BookingLogger::info('Sending daily door code SMS...');

        if (!self::is_sms_available()) {
            BookingLogger::warning('Joy Of Text Pro plugin is not installed. SMS features disabled.');
            return;
        }

        $plugin = Joy_Of_Text_Plugin();

        if (
            !isset($plugin->currentsmsprovider)
            || !method_exists($plugin->currentsmsprovider, 'send_smsmessage')
        ) {
            BookingLogger::error('Joy Of Text Pro SMS provider is not available or send_smsmessage method is missing.');
            return;
        }

        require_once SLB_PLUGIN_DIR . 'include/card-setting/setting-doorcode.php';
        $opts = DoorcodeSetting::get_doorcode_options();
        $today = date('Y-m-d');

        // If new door code becomes effective, update current and clear new
        if (
            !empty($opts['new_door_code']) &&
            !empty($opts['new_door_code_effective']) &&
            $opts['new_door_code_effective'] <= $today
        ) {
            $opts['current_door_code'] = $opts['new_door_code'];
            $opts['new_door_code'] = '';
            $opts['new_door_code_effective'] = '';
            DoorcodeSetting::set_doorcode_options($opts);

            $session = BookingSession::get_instance();
            $lodge_id = $session->get_config()['winter_booking']['lodge_id'];
            $session->get_lodge_room_inventory_manager()->log_into_journal([
                'lodge_id' => $lodge_id,
                'action' => 'rorate_doorcode',
                'extra' => [
                    'new_door_code' => $opts['new_door_code'],
                    'new_door_code_effective' => $opts['new_door_code_effective']
                ]
            ]);
        }

        if ($opts['doorcode_enabled']) {
            $door_code = $opts['current_door_code'];

            $message_template = $opts['message_template'] ?? SLB_DEFAULT_SMS_MESSAGE;
            $message = str_replace('{door_code}', $door_code, $message_template);

            $target_date = new DateTime('tomorrow');
            $numbers = self::get_phone_numbers($target_date);

            foreach ($numbers as $number) {
                $result = $plugin->currentsmsprovider->send_smsmessage($number, $message);
                BookingLogger::info("Sent SMS to $number: " . var_export($result, true));
            }

            $session = BookingSession::get_instance();
            $lodge_id = $session->get_config()['winter_booking']['lodge_id'];
            $target_date_str = $target_date->format('Y-m-d');
            $session->get_lodge_room_inventory_manager()->log_into_journal([
                'lodge_id' => $lodge_id,
                'action' => 'sms_doorcode',
                'target' => $target_date_str,
                'extra' => [
                    'door_code' => $door_code,
                    'message' => $message,
                    'phone_numbers' => $numbers,
                    'sent_at' => date('Y-m-d H:i:s')
                ]
            ]);
        } else {
            BookingLogger::warning('Door code SMS sending is disabled.');
        }
    }
}
