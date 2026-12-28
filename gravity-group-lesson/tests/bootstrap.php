<?php
/**
 * PHPUnit bootstrap for gravity-group-lesson unit tests.
 *
 * Goals:
 *  - Define the minimum WordPress constants required to satisfy ABSPATH guards
 *    in plugin files (every file exits early if ABSPATH is not defined).
 *  - Load the Composer autoloader so Brain\Monkey, Mockery, and the Tests\
 *    namespace are all available.
 *  - Define plugin constants that lesson-registration.php normally sets.
 *  - Require only the plugin PHP files that unit tests actually exercise.
 *    Do NOT load lesson-registration.php (it references GFCommon, plugin_dir_path,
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

// ---------------------------------------------------------------------------
// 2. Plugin constants (normally set in lesson-registration.php)
// ---------------------------------------------------------------------------
define('LR_ABBR', 'lr');
define('LR_WITHDRAWAL', 'Withdrawal');

// ---------------------------------------------------------------------------
// 3. Composer autoloader (Brain\Monkey, Mockery, Tests\ namespace)
// ---------------------------------------------------------------------------
require_once dirname(__DIR__) . '/vendor/autoload.php';

// ---------------------------------------------------------------------------
// 4. Gravity Forms function stubs
//
// rgar() is a GF helper used in cls-common.php. Define it so plugin files
// can be loaded without a full GravityForms installation.
// ---------------------------------------------------------------------------
if (!function_exists('rgar')) {
    function rgar($array, $name, $default = '')
    {
        return isset($array[$name]) ? $array[$name] : $default;
    }
}

// ---------------------------------------------------------------------------
// 5. Additional Gravity Forms / WordPress function stubs
// ---------------------------------------------------------------------------
if (!function_exists('rgpost')) {
    function rgpost($name, $default = '')
    {
        return isset($_POST[$name]) ? $_POST[$name] : $default;
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str)
    {
        return trim(strip_tags((string) $str));
    }
}

if (!function_exists('is_admin')) {
    function is_admin()
    {
        return false;
    }
}

// ---------------------------------------------------------------------------
// 6. Plugin constants needed by RegistrationSession / gf-lesson.php
// ---------------------------------------------------------------------------
if (!defined('LR_APP'))        define('LR_APP', 'lesson-registration');
if (!defined('LR_PLUGIN_DIR')) define('LR_PLUGIN_DIR', dirname(__DIR__) . '/');
if (!defined('LR_PLUGIN_URL')) define('LR_PLUGIN_URL', 'http://localhost/wp-content/plugins/gravity-group-lesson/');

// ---------------------------------------------------------------------------
// 7. GravityForms / WordPress class stubs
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

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing) {
        return $thing instanceof WP_Error;
    }
}

if (!class_exists('GFAPI')) {
    class GFAPI {
        public static $next_entries = [];
        public static $next_entry = null;
        public static $forms_by_id = [];
        public static $get_form_calls = [];
        public static $write_calls = [];
        public static function get_entry($id) {
            return static::$next_entry !== null ? static::$next_entry : [];
        }
        public static function get_entries($form_id, $criteria = [], $sorting = [], &$paging = []) {
            return static::$next_entries;
        }
        public static function update_entry($entry) { return true; }
        public static function get_form($id) {
            static::$get_form_calls[] = $id;
            return static::$forms_by_id[$id] ?? false;
        }
        public static function update_form($form, $id) {
            static::$write_calls[] = [
                'form_id' => $id,
                'payload_id' => $form['id'] ?? null,
            ];
            $form['id'] = $id;
            static::$forms_by_id[$id] = $form;
            return true;
        }
        public static function reset() {
            static::$next_entries = [];
            static::$next_entry = null;
            static::$forms_by_id = [];
            static::$get_form_calls = [];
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

// ---------------------------------------------------------------------------
// 8. Plugin files needed for currently active unit tests
//
// Add a line here every time a new test file introduces a dependency on a
// plugin class. Keep this list short — only files the tests actually use.
// ---------------------------------------------------------------------------
require_once dirname(__DIR__) . '/build/scoped/cls-util.php';  // SingletonTrait, Logger, Result
require_once dirname(__DIR__) . '/build/scoped/cls-field-meta-collection.php'; // FieldMeta, FieldMetaCollection
require_once dirname(__DIR__) . '/include/cls-common.php';      // LessonInventoryCalculator

// Session & abstract classes needed for GravityLessonRegistration tests
require_once dirname(__DIR__) . '/build/scoped/cls-session.php';   // skibacs\core\Session
require_once dirname(__DIR__) . '/build/scoped/gf-abstract.php';   // skibacs\core\GravityAbstract
require_once dirname(__DIR__) . '/include/cls-my-session.php';     // RegistrationSession, Fields
require_once dirname(__DIR__) . '/include/gf-lesson.php';          // GravityLessonRegistration
