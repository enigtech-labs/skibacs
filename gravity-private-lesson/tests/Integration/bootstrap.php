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

if (!defined('PL_ABBR')) {
    define('PL_ABBR', 'pl');
}
if (!defined('PL_APP')) {
    define('PL_APP', 'skibacs_private_lesson_registration');
}
if (!defined('PL_PLUGIN_DIR')) {
    define('PL_PLUGIN_DIR', $_plugin_dir . '/');
}
if (!defined('PL_PLUGIN_URL')) {
    define('PL_PLUGIN_URL', 'http://localhost/wp-content/plugins/gravity-private-lesson/');
}
if (!defined('PL_WITHDRAWAL')) {
    define('PL_WITHDRAWAL', 'Withdrawal');
}

require_once $_plugin_dir . '/build/scoped/cls-util.php';
require_once $_plugin_dir . '/build/scoped/cls-field-meta-collection.php';
require_once $_plugin_dir . '/build/scoped/cls-session.php';
require_once $_plugin_dir . '/build/scoped/cls-database.php';
require_once $_plugin_dir . '/include/cls-common.php';
require_once $_plugin_dir . '/include/cls-lesson-catalog.php';
require_once $_plugin_dir . '/include/cls-lesson-pricing.php';
require_once $_plugin_dir . '/include/cls-pricing-adapter.php';
require_once $_plugin_dir . '/build/scoped/admin-abstract.php';
require_once $_plugin_dir . '/build/scoped/admin-card-setting.php';
require_once $_plugin_dir . '/include/admin-lesson.php';
require_once $_plugin_dir . '/include/cls-my-database.php';
require_once $_plugin_dir . '/include/cls-my-session.php';

if (!class_exists('LessonLogger')) {
    class LessonLogger extends skibacs\coaching\core\Logger
    {
        protected const ENABLED = false;
        protected const PREFIX  = 'test';
    }
}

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
        public static $forms_by_id = [];
        public static $get_form_calls = [];
        public static $get_form_callback = null;
        public static $update_form_result = true;
        public static $update_form_callback = null;
        public static $update_form_observer = null;
        public static $partial_update_form = null;
        public static $write_calls = [];
        public static function get_entry($id) {
            return static::$next_entry !== null ? static::$next_entry : [];
        }
        public static function get_entries($form_id, $criteria = [], $sorting = [], &$paging = []) {
            return static::$next_entries;
        }
        public static function update_entry($entry) {
            static::$write_calls[] = ['method' => __FUNCTION__];
            return true;
        }
        public static function add_entry($entry) {
            static::$write_calls[] = ['method' => __FUNCTION__];
            return 1;
        }
        public static function delete_entry($entry_id) {
            static::$write_calls[] = ['method' => __FUNCTION__];
            return true;
        }
        public static function update_entry_field($entry_id, $input_id, $value) {
            static::$write_calls[] = ['method' => __FUNCTION__];
            return true;
        }
        public static function get_form($id) {
            static::$get_form_calls[] = $id;
            if (is_callable(static::$get_form_callback)) {
                return call_user_func(static::$get_form_callback, $id);
            }
            if (!array_key_exists($id, static::$forms_by_id)) {
                return false;
            }
            return unserialize(serialize(static::$forms_by_id[$id]));
        }
        public static function update_form($form, $form_id) {
            static::$write_calls[] = [
                'method' => 'update_form',
                'args' => func_get_args(),
            ];
            if (is_callable(static::$update_form_observer)) {
                call_user_func(
                    static::$update_form_observer,
                    $form,
                    $form_id
                );
            }
            if (is_callable(static::$update_form_callback)) {
                return call_user_func(
                    static::$update_form_callback,
                    $form,
                    $form_id
                );
            }
            if (is_array(static::$partial_update_form)) {
                static::$forms_by_id[$form_id] = static::$partial_update_form;
            }
            if (static::$update_form_result === true) {
                $stored = unserialize(serialize($form));
                $stored['id'] = $form_id;
                static::$forms_by_id[$form_id] = $stored;
            }
            return static::$update_form_result;
        }
        public static function reset() {
            static::$next_entries = [];
            static::$next_entry = null;
            static::$forms_by_id = [];
            static::$get_form_calls = [];
            static::$get_form_callback = null;
            static::$update_form_result = true;
            static::$update_form_callback = null;
            static::$update_form_observer = null;
            static::$partial_update_form = null;
            static::$write_calls = [];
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

// ── GF-dependent plugin classes ──────────────────────────────────────────────
require_once $_plugin_dir . '/build/scoped/gf-abstract.php';
require_once $_plugin_dir . '/include/gf-private-lesson.php';

// Create plugin tables directly — dbDelta chokes on unnamed INDEX() columns.
global $wpdb;
$charset_collate = $wpdb->get_charset_collate();
$table = $wpdb->prefix . PL_ABBR . '_journal';
$wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(64),
    action VARCHAR(64) NOT NULL,
    target_id VARCHAR(128),
    requester_id VARCHAR(128) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    extra TEXT NOT NULL,
    INDEX idx_created_at (created_at),
    INDEX idx_action (action)
) {$charset_collate};");
