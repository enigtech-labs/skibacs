<?php

$pluginDir = dirname(__DIR__, 3) . '/';
$mode = getenv('PRIVATE_FORM_ID_DISPATCH_MODE') ?: 'resolved';
$observationPath = getenv('PRIVATE_FORM_ID_OBSERVATION_PATH') ?: '';
$isolatedPluginDir = getenv('PRIVATE_FORM_ID_ISOLATED_PLUGIN_DIR') ?: '';
$GLOBALS['private_form_id_dispatch_mode'] = $mode;
$GLOBALS['private_form_id_isolated_plugin_dir'] = $isolatedPluginDir;
$GLOBALS['private_form_id_dispatch_source_reads'] = 0;

if (!defined('ABSPATH')) {
    define('ABSPATH', $pluginDir);
}
if (!defined('WP_DEBUG')) {
    define('WP_DEBUG', false);
}

if ($observationPath !== '') {
    if (function_exists('xdebug_start_function_monitor')) {
        xdebug_start_function_monitor([
            'skibacs\coaching\RegistrationSession->get_form_id_resolution',
            'skibacs\coaching\RegistrationSystem->on_plugin_load',
        ]);
    }
    register_shutdown_function(
        static function () use ($observationPath): void {
            $counts = [
                'resolution_accessor_calls' => 0,
                'registration_load_calls' => 0,
            ];
            if (function_exists('xdebug_get_monitored_functions')) {
                foreach (xdebug_get_monitored_functions() as $call) {
                    if (
                        $call['function']
                        === 'skibacs\coaching\RegistrationSession->get_form_id_resolution'
                    ) {
                        ++$counts['resolution_accessor_calls'];
                    }
                    if (
                        $call['function']
                        === 'skibacs\coaching\RegistrationSystem->on_plugin_load'
                    ) {
                        ++$counts['registration_load_calls'];
                    }
                }
            }
            $counts['session_source_reads'] =
                $GLOBALS['private_form_id_dispatch_source_reads'];
            $counts['gf_get_calls'] =
                $GLOBALS['form_update_gf']['get_calls'];
            $counts['gf_update_calls'] =
                $GLOBALS['form_update_gf']['update_calls'];
            $counts['stored_form_id'] =
                $GLOBALS['form_update_gf']['stored']['id'] ?? null;
            $counts['included_files'] = array_values(
                array_map(
                    static function ($path) {
                        $resolved = realpath($path);
                        return $resolved === false ? $path : $resolved;
                    },
                    get_included_files()
                )
            );
            $counts['php_version'] = PHP_VERSION;
            $counts['source_hashes'] = [
                'registration' => hash_file(
                    'sha256',
                    dirname(__DIR__, 3) . '/private-lesson-registration.php'
                ),
                'form_update' => hash_file(
                    'sha256',
                    dirname(__DIR__, 3) . '/include/cli-form-update.php'
                ),
                'bootstrap' => hash_file('sha256', __FILE__),
            ];
            file_put_contents(
                $observationPath,
                json_encode($counts, JSON_UNESCAPED_SLASHES)
            );
        }
    );
}

class GFFormsModel
{
}

$GLOBALS['form_update_gf'] = [
    'get_calls' => [],
    'update_calls' => [],
    'stored' => null,
];

if (!class_exists('GFAPI')) {
    class GFAPI
    {
        public static function get_form($formId)
        {
            $GLOBALS['form_update_gf']['get_calls'][] = $formId;
            if ($GLOBALS['private_form_id_dispatch_mode'] === 'missing') {
                return false;
            }
            $envelope = json_decode(
                file_get_contents(
                    dirname(__DIR__, 3)
                        . '/build/form/private-lesson-autogen.json'
                ),
                true
            );
            $form = $envelope['0'];
            $form['id'] = $formId;
            $form['is_trash'] = false;
            return $form;
        }

        public static function update_form($form, $formId)
        {
            $GLOBALS['form_update_gf']['update_calls'][] = [
                'form_id' => $formId,
                'payload_id' => $form['id'] ?? null,
            ];
            $form['id'] = $formId;
            $GLOBALS['form_update_gf']['stored'] = $form;
            $vendorMode = getenv('PRIVATE_FORM_UPDATE_VENDOR_MODE') ?: 'true';
            if ($vendorMode === 'throw') {
                throw new RuntimeException('Synthetic dispatcher vendor failure.');
            }
            if ($vendorMode === 'false') {
                return false;
            }
            return true;
        }
    }
}

function plugin_dir_path($file)
{
    if (
        $GLOBALS['private_form_id_dispatch_mode'] === 'unresolved'
        && $GLOBALS['private_form_id_isolated_plugin_dir'] !== ''
    ) {
        return rtrim(
            $GLOBALS['private_form_id_isolated_plugin_dir'],
            '/\\'
        ) . '/';
    }
    return dirname($file) . '/';
}

function plugin_dir_url($file)
{
    return 'http://localhost/wp-content/plugins/gravity-private-lesson/';
}

function register_activation_hook($file, $callback): void
{
}

function register_deactivation_hook($file, $callback): void
{
}

function register_uninstall_hook($file, $callback): void
{
}

function add_action($hook, $callback, $priority = 10, $acceptedArgs = 1): void
{
    if ($hook === 'plugins_loaded') {
        $callback();
    }
}

function get_option($key, $default = false)
{
    ++$GLOBALS['private_form_id_dispatch_source_reads'];
    return $GLOBALS['private_form_id_dispatch_mode'] === 'unresolved'
        ? -1
        : 41;
}

function is_admin()
{
    return false;
}

require $pluginDir . 'private-lesson-registration.php';
