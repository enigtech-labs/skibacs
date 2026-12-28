<?php

$pluginDir = dirname(__DIR__, 3) . '/';
$mode = $argv[1] ?? 'undefined';

define('ABSPATH', $pluginDir);
define('WP_DEBUG', false);
if ($mode === 'true' || $mode === 'throw') {
    define('WP_CLI', true);
} elseif ($mode === 'false') {
    define('WP_CLI', false);
}

$GLOBALS['private_form_id_fixture'] = [
    'actions' => [],
    'commands' => [],
    'routes' => 0,
    'lifecycle_calls' => 0,
    'gf_get_calls' => 0,
    'gf_update_calls' => 0,
    'session_source_reads' => 0,
    'stdout' => '',
    'stderr' => '',
    'status' => 0,
    'uncaught' => null,
];

final class PrivateFormIdFixtureHalt extends RuntimeException
{
    public $status;

    public function __construct(int $status)
    {
        parent::__construct('halt');
        $this->status = $status;
    }
}

final class WP_CLI
{
    public static function add_command($name, $handler, $args = []): void
    {
        $GLOBALS['private_form_id_fixture']['commands'][] = [
            'name' => $name,
            'handler' => is_object($handler) ? get_class($handler) : gettype($handler),
            'args' => $args,
        ];
    }

    public static function line($message): void
    {
        $GLOBALS['private_form_id_fixture']['stdout'] .= $message . "\n";
    }

    public static function error($message, $exit = true): void
    {
        $GLOBALS['private_form_id_fixture']['stderr'] .= 'Error: ' . $message . "\n";
        if ($exit) {
            self::halt(1);
        }
    }

    public static function halt($status): void
    {
        throw new PrivateFormIdFixtureHalt((int) $status);
    }
}

class GFFormsModel
{
}

class GFAPI
{
    public static function get_form($formId)
    {
        ++$GLOBALS['private_form_id_fixture']['gf_get_calls'];
        return false;
    }

    public static function update_form($form, $formId)
    {
        ++$GLOBALS['private_form_id_fixture']['gf_update_calls'];
        return true;
    }
}

function plugin_dir_path($file)
{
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
        $GLOBALS['private_form_id_fixture']['actions'][] = $callback;
    }
}

function add_filter($hook, $callback, $priority = 10, $acceptedArgs = 1): void
{
}

function register_rest_route($namespace, $route, $args = [], $override = false): void
{
    ++$GLOBALS['private_form_id_fixture']['routes'];
}

function get_option($key, $default = false)
{
    global $mode;
    ++$GLOBALS['private_form_id_fixture']['session_source_reads'];
    if ($mode === 'throw') {
        throw new RuntimeException('synthetic-cold-start-marker');
    }
    return 41;
}

function is_admin()
{
    return false;
}

try {
    require $pluginDir . 'private-lesson-registration.php';
    foreach ($GLOBALS['private_form_id_fixture']['actions'] as $callback) {
        ++$GLOBALS['private_form_id_fixture']['lifecycle_calls'];
        $callback();
    }
} catch (PrivateFormIdFixtureHalt $halt) {
    $GLOBALS['private_form_id_fixture']['status'] = $halt->status;
} catch (Throwable $failure) {
    $GLOBALS['private_form_id_fixture']['uncaught'] = [
        'class' => get_class($failure),
        'message' => $failure->getMessage(),
    ];
}

$GLOBALS['private_form_id_fixture']['class_declared'] = class_exists(
    'skibacs\\coaching\\PrivateLessonFormIdCommand',
    false
);
$GLOBALS['private_form_id_fixture']['update_class_declared'] = class_exists(
    'skibacs\\coaching\\PrivateLessonFormUpdateCommand',
    false
);
$GLOBALS['private_form_id_fixture']['updater_class_declared'] = class_exists(
    'skibacs\\coaching\\PrivateLessonFormUpdater',
    false
);
$GLOBALS['private_form_id_fixture']['included_files'] = array_values(
    array_map(
        static function ($path) {
            $resolved = realpath($path);
            return $resolved === false ? $path : $resolved;
        },
        get_included_files()
    )
);
unset($GLOBALS['private_form_id_fixture']['actions']);

echo json_encode($GLOBALS['private_form_id_fixture'], JSON_UNESCAPED_SLASHES);
