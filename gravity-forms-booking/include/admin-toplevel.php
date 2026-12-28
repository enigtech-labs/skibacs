<?php
// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\lodge\core\SingletonTrait;
use skibacs\lodge\core\PluginEventListener;
use skibacs\lodge\core\TopLevelAdminAbstract;

class LodgeTopLevelAdmin extends TopLevelAdminAbstract implements PluginEventListener {

    use SingletonTrait;

    protected const PAGE_TITLE = 'Lodge Management';
    protected const MENU_TITLE = 'Lodge Management';
    public const SLUG = SLB_ABBR . '-lodge-admin';
    protected const ICON = 'dashicons-admin-tools';

    public function __construct() {
        $session = BookingSession::get_instance();

        parent::__construct();

        $this->add_page('room_admin',   new LodgeRoomAdmin($session, self::SLUG), true);
        $this->add_page('report_admin', new LodgeReportAdmin($session, self::SLUG));
    }

    public static function get_slug(): string {
        return self::SLUG;
    }

    public function on_plugin_load(): void {
        $this->room_admin->on_plugin_load();
    }

    public function on_plugin_activate(): void {
        $this->room_admin->on_plugin_activate();
    }

    public function on_plugin_deactivate(): void {
        $this->room_admin->on_plugin_deactivate();
    }
}
