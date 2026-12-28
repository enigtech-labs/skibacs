<?php
/*
Plugin Name: Gravity Forms - Lodge Booking
Description: Customizations for lodge booking, payment, and cancellation using Gravity Forms.
Version: 1.2.0
Author: Alvin Yang
License:     GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// Prevent direct access to the file
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use skibacs\lodge\core\SingletonTrait;
use skibacs\lodge\core\PluginLifecycleTrait;

// Define constants
define('SLB_ABBR', 'slb');
define('SLB_APP',  'skibacs_lodge_booking');
define('SLB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define('SLB_PLUGIN_URL', plugin_dir_url( __FILE__ )  );
define('SLB_DEFAULT_SMS_MESSAGE', 'Your door code is {door_code}.' );


// Include the Gravity Forms form display class if it is not already loaded
if (class_exists('GFFormsModel') === false) {
    require_once(GFCommon::get_base_path() . '/form_display.php');
}

// Include the class files — scoped shared classes first, then plugin-specific
require_once SLB_PLUGIN_DIR . 'build/scoped/cls-util.php';
require_once SLB_PLUGIN_DIR . 'build/scoped/cls-session.php';
require_once SLB_PLUGIN_DIR . 'build/scoped/admin-abstract.php';
require_once SLB_PLUGIN_DIR . 'build/scoped/admin-card-setting.php';
require_once SLB_PLUGIN_DIR . 'build/scoped/report-abstract.php';
require_once SLB_PLUGIN_DIR . 'build/scoped/gf-abstract.php';
require_once SLB_PLUGIN_DIR . 'include/cls-common.php';
require_once SLB_PLUGIN_DIR . 'include/cls-inventory.php';
require_once SLB_PLUGIN_DIR . 'include/admin-report.php';
require_once SLB_PLUGIN_DIR . 'include/admin-room.php';
require_once SLB_PLUGIN_DIR . 'include/admin-toplevel.php';
require_once SLB_PLUGIN_DIR . 'include/gf-booking.php';
require_once SLB_PLUGIN_DIR . 'include/gf-blocking.php';
require_once SLB_PLUGIN_DIR . 'include/gf-booking-winter.php';
require_once SLB_PLUGIN_DIR . 'include/gf-booking-summer.php';


class BookingLogger extends \skibacs\lodge\core\Logger {
    protected const ENABLED = true;
    protected const PREFIX = SLB_ABBR;
}

class BookingSession extends \skibacs\lodge\core\Session {

    use SingletonTrait;

    public const ABBR = SLB_ABBR;
    public const APP = SLB_APP;
    public const PLUGIN_DIR = SLB_PLUGIN_DIR;
    public const PLUGIN_URL = SLB_PLUGIN_URL;

    public function __construct() {
        parent::__construct();
    }

    public function get_lodge_room_inventory_manager(): LodgeRoomInventoryManagerShimLayer {
        return LodgeRoomInventoryManagerShimLayer::get_instance();
    }

    // Backward-compatible wrapper — new code should use $session->config directly
    public function get_config(): array {
        return $this->config;
    }

}


// Booking system class
class BookingSystem {

    use SingletonTrait;
    use PluginLifecycleTrait;

    private function __construct() {
        $this->register_lifecycle_hooks(__FILE__);
    }

    public function on_plugin_load(): void {
        // Get the BookingSession instance
        $session = BookingSession::get_instance();

        // Initialize the Gravity Booking system
        new GravityWinterBooking($session);
        new GravitySummerBooking($session);

        // Initialize the Gravity Blocking system
        new GravityBlocking($session);

        // Casecade the event
        $toplevel_admin = LodgeTopLevelAdmin::get_instance();
        $toplevel_admin->on_plugin_load();
    }

    public function on_plugin_activate(): void {
        BookingLogger::info('Booking System activated');

        $lodge_room_inventory_manager = LodgeRoomInventoryManagerShimLayer::get_instance();
        $lodge_room_inventory_manager->check_and_create_tables();

        // Casecade the event to the top-level admin
        $toplevel_admin = LodgeTopLevelAdmin::get_instance();
        $toplevel_admin->on_plugin_activate();
    }

    public function on_plugin_deactivate(): void {
        BookingLogger::info('Booking System deactivated');

        // Casecade the event to the top-level admin
        $toplevel_admin = LodgeTopLevelAdmin::get_instance();
        $toplevel_admin->on_plugin_deactivate();
    }
}

BookingSystem::get_instance();
