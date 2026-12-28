<?php
/**
 * PHPUnit bootstrap for gravity-private-lesson unit tests.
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
define('PL_ABBR', 'pl');
define('PL_WITHDRAWAL', 'Withdrawal');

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
if (!defined('PL_APP'))        define('PL_APP', 'lesson-registration');
if (!defined('PL_PLUGIN_DIR')) define('PL_PLUGIN_DIR', dirname(__DIR__) . '/');
if (!defined('PL_PLUGIN_URL')) define('PL_PLUGIN_URL', 'http://localhost/wp-content/plugins/gravity-private-lesson/');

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
        public static $entries_callback = null;
        public static $get_entries_calls = [];
        public static $forms_by_id = [];
        public static $get_form_calls = [];
        public static $get_form_callback = null;
        public static $update_form_result = true;
        public static $update_form_callback = null;
        public static $partial_update_form = null;
        public static $write_calls = [];
        public static function get_entry($id) {
            return static::$next_entry !== null ? static::$next_entry : [];
        }
        public static function get_entries($form_id, $criteria = [], $sorting = [], &$paging = []) {
            static::$get_entries_calls[] = compact('form_id', 'criteria', 'sorting', 'paging');
            if (is_callable(static::$entries_callback)) {
                return call_user_func_array(static::$entries_callback, [$form_id, $criteria, $sorting, &$paging]);
            }
            return static::$next_entries;
        }
        public static function update_entry($entry) {
            static::$write_calls[] = ['method' => 'update_entry', 'args' => func_get_args()];
            return true;
        }
        public static function add_form($form) {
            static::$write_calls[] = ['method' => 'add_form', 'args' => func_get_args()];
            return 1;
        }
        public static function update_form($form, $form_id = null) {
            static::$write_calls[] = ['method' => 'update_form', 'args' => func_get_args()];
            if (is_callable(static::$update_form_callback)) {
                return call_user_func(
                    static::$update_form_callback,
                    $form,
                    $form_id
                );
            }
            if (is_array(static::$partial_update_form) && is_int($form_id)) {
                static::$forms_by_id[$form_id] = static::$partial_update_form;
            }
            if (static::$update_form_result === true && is_int($form_id)) {
                $stored = unserialize(serialize($form));
                $stored['id'] = $form_id;
                static::$forms_by_id[$form_id] = $stored;
            }
            return static::$update_form_result;
        }
        public static function delete_form($form_id) {
            static::$write_calls[] = ['method' => 'delete_form', 'args' => func_get_args()];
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
        public static function reset() {
            static::$next_entries = [];
            static::$next_entry = null;
            static::$entries_callback = null;
            static::$get_entries_calls = [];
            static::$forms_by_id = [];
            static::$get_form_calls = [];
            static::$get_form_callback = null;
            static::$update_form_result = true;
            static::$update_form_callback = null;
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

// ---------------------------------------------------------------------------
// 8. Plugin files needed for currently active unit tests
//
// Add a line here every time a new test file introduces a dependency on a
// plugin class. Keep this list short — only files the tests actually use.
// ---------------------------------------------------------------------------
require_once dirname(__DIR__) . '/build/scoped/cls-util.php';  // SingletonTrait, Logger, Result
require_once dirname(__DIR__) . '/build/scoped/cls-field-meta-collection.php'; // FieldMeta, FieldMetaCollection
require_once dirname(__DIR__) . '/include/cls-common.php';      // LessonInventoryCalculator
require_once dirname(__DIR__) . '/include/cls-lesson-catalog.php'; // LessonCatalog
require_once dirname(__DIR__) . '/include/cls-lesson-pricing.php'; // LessonPricing

// Session & abstract classes needed for GravityPrivateLessonRegistration tests
require_once dirname(__DIR__) . '/build/scoped/cls-session.php';   // skibacs\coaching\core\Session
require_once dirname(__DIR__) . '/build/scoped/gf-abstract.php';   // skibacs\coaching\core\GravityAbstract
require_once dirname(__DIR__) . '/build/scoped/admin-abstract.php';         // core\AdminAbstract
require_once dirname(__DIR__) . '/build/scoped/admin-card-setting.php';     // core\CardSettingAbstract, AdminCardAbstract
require_once dirname(__DIR__) . '/build/scoped/admin-entry-management.php'; // core\EntryManagementAdmin
require_once dirname(__DIR__) . '/include/cls-my-session.php';     // RegistrationSession, Fields
require_once dirname(__DIR__) . '/include/gf-private-lesson.php';          // GravityPrivateLessonRegistration
require_once dirname(__DIR__) . '/include/admin-registration.php';         // RegistrationManagementAdmin
require_once dirname(__DIR__) . '/include/card-setting/setting-devtools.php'; // DevToolsSetting

// Report classes (BaseReport / GravityReport / LessonReportBase + concrete reports)
require_once dirname(__DIR__) . '/build/scoped/report-abstract.php';        // core\BaseReport, core\GravityReport
require_once dirname(__DIR__) . '/include/report/lesson-base-report.php';   // LessonReportBase
require_once dirname(__DIR__) . '/include/report/registration-summary.php'; // LessonSummaryReport
require_once dirname(__DIR__) . '/include/report/registration-detail.php';  // LessonDetailReport
require_once dirname(__DIR__) . '/include/report/class-report.php';         // ClassReport
require_once dirname(__DIR__) . '/include/report/ability-summary.php';      // AbilitySummaryReport
require_once dirname(__DIR__) . '/include/report/age-summary.php';          // AgeSummaryReport
require_once dirname(__DIR__) . '/include/report/waitlist.php';             // WaitListReport
require_once dirname(__DIR__) . '/include/report/signup-report.php';        // SignupReport
