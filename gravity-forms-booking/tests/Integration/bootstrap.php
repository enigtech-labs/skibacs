<?php
/**
 * Bootstrap for Layer 3 (WordPress integration) tests.
 *
 * Requires the shared WP test environment. Set it up once with:
 *   bash script/setup-wp-tests.sh
 *
 * Optional env vars:
 *   WP_TESTS_DIR   path to the WP test library   (default: /tmp/wordpress-tests-lib)
 *   WP_CORE_DIR    path to the WP core install   (default: /tmp/wordpress)
 */

$_plugin_dir  = dirname(__DIR__, 2);
$_wp_tests_dir = getenv('WP_TESTS_DIR') ?: '/tmp/wordpress-tests-lib';

if (!is_dir($_wp_tests_dir)) {
    fwrite(STDERR,
        "WordPress test library not found at '{$_wp_tests_dir}'.\n" .
        "Run: bash script/setup-wp-tests.sh\n"
    );
    exit(1);
}

// Composer autoloader: makes the Tests\Integration namespace resolvable.
require_once $_plugin_dir . '/vendor/autoload.php';

// WP test framework helper functions (defines tests_add_filter, etc.).
require_once $_wp_tests_dir . '/includes/functions.php';

// Bootstrap WordPress — fires hooks, initialises $wpdb with the test DB.
require_once $_wp_tests_dir . '/includes/bootstrap.php';

// ── Plugin files ──────────────────────────────────────────────────────────────
// ABSPATH and $wpdb are now available. Load our plugin files in dependency order.

if (!defined('SLB_ABBR')) {
    define('SLB_ABBR', 'slb');
}

require_once $_plugin_dir . '/build/scoped/cls-util.php';   // Logger, SingletonTrait
require_once $_plugin_dir . '/include/cls-common.php';       // LBRetVal, LBTransactionManager, LBDummyTransactionManager

if (!class_exists('BookingLogger')) {
    class BookingLogger extends skibacs\lodge\core\Logger
    {
        protected const ENABLED = false;
        protected const PREFIX  = 'test';
    }
}

require_once $_plugin_dir . '/include/cls-inventory.php';    // LodgeRoomInventoryManager and subclasses

// ── GF stubs (Gravity Forms is not installed in the test environment) ─────────
if (!function_exists('rgar')) {
    function rgar($array, $name, $default = '')
    {
        return isset($array[$name]) ? $array[$name] : $default;
    }
}
if (!function_exists('rgpost')) {
    function rgpost($name, $default = '')
    {
        return isset($_POST[$name]) ? $_POST[$name] : $default;
    }
}

if (!class_exists('GFAPI')) {
    class GFAPI {
        public static $next_entries = [];
        public static $next_entry = null;
        public static function get_entry($id) {
            return static::$next_entry !== null ? static::$next_entry : [];
        }
        public static function get_entries($form_id, $criteria = [], $sorting = [], &$paging = []) {
            return static::$next_entries;
        }
        public static function update_entry($entry) { return true; }
        public static function update_entry_field($entry_id, $field_id, $value) { return true; }
        public static function get_form($id) { return []; }
        public static function get_feeds($feed_id, $form_id, $addon_slug) { return []; }
        public static function reset() {
            static::$next_entries = [];
            static::$next_entry = null;
        }
    }
}
if (!class_exists('GFFormDisplay')) {
    class GFFormDisplay {
        public static $submission = [];
        public static function get_current_page($form_id) { return 1; }
        public static function get_source_page($form_id) { return 1; }
    }
}
if (!class_exists('GFCommon')) {
    class GFCommon {
        public static function add_error_message($msg) {}
        public static function get_product_fields($form, $post) { return ['products' => []]; }
    }
}

// ── GF abstract class ────────────────────────────────────────────────────────
require_once $_plugin_dir . '/build/scoped/cls-util.php';       // to_float()
require_once $_plugin_dir . '/build/scoped/gf-abstract.php';    // GravityAbstract
require_once $_plugin_dir . '/include/gf-booking.php';          // GravityBooking (abstract)
