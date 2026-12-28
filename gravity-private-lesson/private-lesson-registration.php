<?php
/*
Plugin Name: Gravity Forms - Private Lesson Registration
Description: Customizations for private lesson registration, payment, and cancellation using Gravity Forms.
Version: 1.10.0
Author: Alvin Yang
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

namespace skibacs\coaching;

use skibacs\coaching\core\SingletonTrait;
use skibacs\coaching\core\PluginLifecycleTrait;


// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

// Define constants
define('PL_ABBR', 'pl');
define('PL_APP', 'skibacs_private_lesson_registration');
define('PL_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PL_PLUGIN_URL', plugin_dir_url(__FILE__));
// PL_WITHDRAWAL was used by the legacy group-lesson admin override.
// Private-lesson form has no admin override, so the constant is retired.


// Include the Gravity Forms form display class if it is not already loaded
if (class_exists('GFFormsModel') === false) {
    require_once(GFCommon::get_base_path() . '/form_display.php');
}

// Include the class files
require_once PL_PLUGIN_DIR . 'build/scoped/cls-util.php';
require_once PL_PLUGIN_DIR . 'build/scoped/cls-field-meta-collection.php';
require_once PL_PLUGIN_DIR . 'build/scoped/cls-session.php';
require_once PL_PLUGIN_DIR . 'build/scoped/cls-database.php';
require_once PL_PLUGIN_DIR . 'build/scoped/admin-abstract.php';
require_once PL_PLUGIN_DIR . 'build/scoped/report-abstract.php';
require_once PL_PLUGIN_DIR . 'build/scoped/gf-abstract.php';
require_once PL_PLUGIN_DIR . 'build/scoped/admin-card-setting.php';
require_once PL_PLUGIN_DIR . 'build/scoped/admin-entry-management.php';
require_once PL_PLUGIN_DIR . 'include/cls-common.php';
require_once PL_PLUGIN_DIR . 'include/cls-lesson-catalog.php';
require_once PL_PLUGIN_DIR . 'include/cls-lesson-pricing.php';
require_once PL_PLUGIN_DIR . 'include/cls-pricing-adapter.php';
require_once PL_PLUGIN_DIR . 'include/cls-my-session.php';
require_once PL_PLUGIN_DIR . 'include/cls-my-database.php';
require_once PL_PLUGIN_DIR . 'include/admin-lesson.php';
require_once PL_PLUGIN_DIR . 'include/admin-registration.php';
require_once PL_PLUGIN_DIR . 'include/admin-report.php';
require_once PL_PLUGIN_DIR . 'include/report/lesson-base-report.php';
require_once PL_PLUGIN_DIR . 'include/admin-devtools.php';
require_once PL_PLUGIN_DIR . 'include/admin-toplevel.php';
require_once PL_PLUGIN_DIR . 'include/gf-private-lesson.php';



// Private Lesson Registration System
class RegistrationSystem
{

    use SingletonTrait;
    use PluginLifecycleTrait;

    private $topLevelAdmin;

    private function __construct()
    {
        $this->register_lifecycle_hooks(__FILE__);
    }

    public function on_plugin_load(): void
    {

        // error_log('Registration System plugin loaded');

        $session = null;
        if (defined('WP_CLI') && WP_CLI) {
            $cli_failure = false;
            try {
                $session = RegistrationSession::get_instance();
                require_once PL_PLUGIN_DIR . 'include/cli-form-id.php';
                $handler = new PrivateLessonFormIdCommand($session);
                \WP_CLI::add_command(
                    'private-lesson form-id',
                    $handler,
                    [
                        'shortdesc' => 'Report the effective Private Lesson form ID.',
                    ]
                );
                require_once PL_PLUGIN_DIR . 'include/cli-form-update.php';
                $fields_meta = require PL_PLUGIN_DIR
                    . 'build/form/fields_meta.php';
                $updater = new PrivateLessonFormUpdater(
                    $session,
                    $fields_meta
                );
                $update_handler = new PrivateLessonFormUpdateCommand($updater);
                \WP_CLI::add_command(
                    'private-lesson form-update',
                    $update_handler,
                    [
                        'shortdesc' =>
                            'Validate and update the Private Lesson form.',
                    ]
                );
            } catch (\Throwable $failure) {
                $cli_failure = true;
            }

            if ($cli_failure) {
                \WP_CLI::error(
                    'unable to resolve the effective Private Lesson form ID.',
                    false
                );
                \WP_CLI::halt(2);
                return;
            }
        }

        if ($session === null) {
            $session = RegistrationSession::get_instance();
        }

        $this->topLevelAdmin = new TopLevelAdmin($session);

        new GravityPrivateLessonRegistration($session);
    }

    public function on_plugin_activate(): void
    {
        error_log('Private Lesson Registration System activated');

        $database_manager = DatabaseManager::get_instance();
        $database_manager->check_and_create_tables();
    }

    public function on_plugin_deactivate(): void
    {
        error_log('Private Lesson Registration System deactivated');

    }

    public static function on_plugin_uninstall(): void
    {
        error_log("Private Lesson Registration System plugin is uninstalled");

        // Pricing now lives in the Gravity Form (product fields + conditional
        // logic), so there is no plugin-side pricing option to delete here.
        // DatabaseManager::get_instance()->purge_tables();
    }
}

RegistrationSystem::get_instance();
