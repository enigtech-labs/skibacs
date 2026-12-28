<?php
/**
 * PHPUnit bootstrap for gravity-forms-booking unit tests.
 *
 * Goals:
 *  - Define the minimum WordPress constants required to satisfy ABSPATH guards
 *    in plugin files (every file exits early if ABSPATH is not defined).
 *  - Load the Composer autoloader so Brain\Monkey, Mockery, and the Tests\
 *    namespace are all available.
 *  - Require only the plugin PHP files that unit tests actually exercise.
 *    Do NOT load booking-system.php (it references GFCommon, plugin_dir_path,
 *    and other WordPress/GF symbols that are not available here).
 */

// ---------------------------------------------------------------------------
// 1. Minimum WordPress constants
// ---------------------------------------------------------------------------
// All plugin files guard themselves with: if (!defined('ABSPATH')) exit;
// A trailing slash is the WordPress convention.
define('ABSPATH', dirname(__DIR__) . '/');

// Logger::write() checks WP_DEBUG; setting it to false keeps logs silent.
define('WP_DEBUG', false);

// SLB_ABBR is set in booking-system.php. Define it here so any file that
// references the constant at class-definition time does not fatal.
define('SLB_ABBR', 'slb');

// ---------------------------------------------------------------------------
// 2. Composer autoloader (Brain\Monkey, Mockery, Tests\ namespace)
// ---------------------------------------------------------------------------
require_once dirname(__DIR__) . '/vendor/autoload.php';

// ---------------------------------------------------------------------------
// 3. Plugin files needed for currently active unit tests
//
// Add a line here every time a new test file introduces a dependency on a
// plugin class.  Keep this list short — only files the tests actually use.
// ---------------------------------------------------------------------------
require_once dirname(__DIR__) . '/build/scoped/cls-util.php';  // to_float(), format_currency(), Logger, SingletonTrait
require_once dirname(__DIR__) . '/include/cls-common.php';          // LBRetVal, LBTransactionManager, LBDummyTransactionManager

// BookingLogger is normally defined in booking-system.php, which cannot be
// loaded here because it pulls in GravityForms and WordPress symbols.
// We stub it with ENABLED=false so every log call in cls-inventory.php is a no-op.
if (!class_exists('BookingLogger')) {
    class BookingLogger extends skibacs\lodge\core\Logger {
        protected const ENABLED = false;
        protected const PREFIX  = 'test';
    }
}

require_once dirname(__DIR__) . '/include/cls-inventory.php';       // LodgeRoomInventoryManager and subclasses

// ---------------------------------------------------------------------------
// 4. GravityForms stubs
//
// gf-booking.php (GravityBooking) and gf-abstract.php (GravityAbstract)
// reference GFAPI, GFFormDisplay, and GFCommon at file level.
// Provide minimal stubs so the files can be loaded without GravityForms.
// ---------------------------------------------------------------------------
if (!class_exists('WP_Error')) {
    class WP_Error {
        public $errors = [];
        public function __construct($code = '', $message = '', $data = '') {
            if ($code) {
                $this->errors[$code] = [$message];
            }
        }
        public function get_error_message() { return reset($this->errors[array_key_first($this->errors)] ?? ['']); }
    }
}

if (!class_exists('GFAPI')) {
    class GFAPI {
        public static $next_entry = [];
        public static $next_feeds = [];
        public static $next_update_result = true;
        public static $next_form = [];
        public static function get_entry($id) { return static::$next_entry ?? []; }
        public static function get_feeds($a, $b, $c) { return static::$next_feeds; }
        public static function update_entry($entry) { return static::$next_update_result; }
        public static function get_form($id) { return static::$next_form; }
        public static function reset() {
            static::$next_entry = [];
            static::$next_feeds = [];
            static::$next_update_result = true;
            static::$next_form = [];
        }
    }
}
if (!class_exists('GFFormDisplay')) {
    class GFFormDisplay {
        public static $submission = [];
        public static function get_current_page($form_id) { return (int) (self::$submission[$form_id]['page_number'] ?? 1); }
        public static function get_target_page($form, $current_page, $field_values) {
            $page = $_POST['gform_target_page_number_' . $form['id']] ?? 1;
            return is_numeric($page) ? abs((int) $page) : 1;
        }
        public static function get_source_page($form_id) { return (int) ($_POST['gform_source_page_number_' . $form_id] ?? 1); }
    }
}
if (!class_exists('GFCommon')) {
    class GFCommon {
        public static function add_error_message($msg) {}
        public static function to_money($number) { return '$' . number_format((float) $number, 2); }
    }
}
if (!class_exists('GFFormsModel')) {
    class GFFormsModel {
        public static $flushed = 0;
        public static function flush_current_lead() { self::$flushed++; }
    }
}

require_once dirname(__DIR__) . '/build/scoped/gf-abstract.php';  // GravityAbstract
require_once dirname(__DIR__) . '/include/gf-booking.php';             // GravityBooking
require_once dirname(__DIR__) . '/include/gf-booking-winter.php';      // GravityWinterBooking
require_once dirname(__DIR__) . '/include/gf-booking-summer.php';      // GravitySummerBooking
require_once dirname(__DIR__) . '/include/gf-blocking.php';            // GravityBlocking

// ---------------------------------------------------------------------------
// 5. BookingSession stub
// ---------------------------------------------------------------------------
if (!class_exists('BookingSession')) {
    class BookingSession {
        public static $mock_instance = null;
        public static function get_instance() {
            return static::$mock_instance;
        }
    }
}

// ---------------------------------------------------------------------------
// 6. Card setting classes needed for DoorcodeSetting tests
// ---------------------------------------------------------------------------
require_once dirname(__DIR__) . '/build/scoped/admin-abstract.php';      // AdminAbstract
require_once dirname(__DIR__) . '/build/scoped/admin-card-setting.php';  // CardSettingAbstract, AdminCardAbstract
require_once dirname(__DIR__) . '/include/card-setting/setting-doorcode.php'; // DoorcodeSetting
