<?php
/*
Plugin Name: Gravity Forms - Group Lesson Registration
Description: Customizations for group lesson registration, payment, and cancellation using Gravity Forms.
Version: 1.0.36
Author: Alvin Yang
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

namespace skibacs\lesson;

use skibacs\core\SingletonTrait;
use skibacs\core\PluginLifecycleTrait;


// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

// Define constants
define('LR_ABBR', 'lr');
define('LR_APP', 'skibacs_lesson_registration');
define('LR_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LR_PLUGIN_URL', plugin_dir_url(__FILE__));
define('LR_WITHDRAWAL', 'Withdrawal');


// Include the Gravity Forms form display class if it is not already loaded
if (class_exists('GFFormsModel') === false) {
    require_once(GFCommon::get_base_path() . '/form_display.php');
}

// Include the class files
require_once LR_PLUGIN_DIR . 'build/scoped/cls-util.php';
require_once LR_PLUGIN_DIR . 'build/scoped/cls-field-meta-collection.php';
require_once LR_PLUGIN_DIR . 'build/scoped/cls-session.php';
require_once LR_PLUGIN_DIR . 'build/scoped/cls-database.php';
require_once LR_PLUGIN_DIR . 'build/scoped/admin-abstract.php';
require_once LR_PLUGIN_DIR . 'build/scoped/report-abstract.php';
require_once LR_PLUGIN_DIR . 'build/scoped/gf-abstract.php';
require_once LR_PLUGIN_DIR . 'build/scoped/admin-card-setting.php';
require_once LR_PLUGIN_DIR . 'build/scoped/admin-entry-management.php';
require_once LR_PLUGIN_DIR . 'include/cls-common.php';
require_once LR_PLUGIN_DIR . 'include/cls-my-session.php';
require_once LR_PLUGIN_DIR . 'include/cls-my-database.php';
require_once LR_PLUGIN_DIR . 'include/admin-lesson.php';
require_once LR_PLUGIN_DIR . 'include/admin-report.php';
require_once LR_PLUGIN_DIR . 'include/admin-registration.php';
require_once LR_PLUGIN_DIR . 'include/admin-devtools.php';
require_once LR_PLUGIN_DIR . 'include/admin-toplevel.php';
require_once LR_PLUGIN_DIR . 'include/gf-lesson.php';



// Lesson Registration System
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
            try {
                $session = RegistrationSession::get_instance();
                require_once LR_PLUGIN_DIR . 'include/cli-form-id.php';
                \WP_CLI::add_command(
                    'group-lesson form-id',
                    new GroupLessonFormIdCommand($session),
                    [
                        'shortdesc' => 'Report the effective Group Lesson form ID.',
                    ]
                );

                require_once LR_PLUGIN_DIR . 'include/cli-form-update.php';
                $fieldsMeta = require LR_PLUGIN_DIR
                    . 'build/form/fields_meta.php';
                \WP_CLI::add_command(
                    'group-lesson form-update',
                    new GroupLessonFormUpdateCommand(
                        new GroupLessonFormUpdater($session, $fieldsMeta)
                    ),
                    [
                        'shortdesc' => 'Validate and update the Group Lesson form.',
                    ]
                );
            } catch (\Throwable $failure) {
                \WP_CLI::error(
                    'unable to register Group Lesson form commands.',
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

        new GravityLessonRegistration($session);
    }

    public function on_plugin_activate(): void
    {
        error_log('Lesson Registration System activated');

        $database_manager = DatabaseManager::get_instance();
        $database_manager->check_and_create_tables();
    }

    public function on_plugin_deactivate(): void
    {
        error_log('Lesson Registration System deactivated');

    }

    public static function on_plugin_uninstall(): void
    {
        error_log("Lesson Registration System plugin is uninstalled");

        $session = RegistrationSession::get_instance();
        $session->delete_pricing_option();
        // DatabaseManager::get_instance()->purge_tables();
    }
}

RegistrationSystem::get_instance();

