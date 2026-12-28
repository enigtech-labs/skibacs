<?php

namespace core;

// Prevent direct access to the file
if (!\defined('ABSPATH')) {
    exit;
}

use \Exception;
/**
 * Convert a string representation of a currency value to a float.
 *
 * @param string $value The currency value as a string, e.g., "$1,234.56".
 * @return float The numeric value as a float.
 * @internal
 */
function to_float($value)
{
    // Remove dollar sign and any other non-numeric characters (except decimal)
    $cleaned = \preg_replace('/[^\\d.-]/', '', $value);
    return \floatval($cleaned);
    // Convert to float
}
/**
 * Format a currency amount for display.
 *
 * @param float|string $amount The amount to format, can be a float or a string.
 * @return string The formatted currency string.
 * @internal
 */
function format_currency($amount) : string
{
    // check if $amount is string
    if (\is_string($amount)) {
        $amount = to_float($amount);
    }
    if (empty($amount) || $amount == 0) {
        return '-';
    } else {
        if ($amount < 0) {
            return '($' . \number_format(\abs($amount), 2) . ')';
            // Wrap in parentheses
        } else {
            return '$' . \number_format($amount, 2);
        }
    }
}


/****************************************************************************************************************
 * Lightweight Logger.
 *
 * Usage:
 *   use core\Logger;
 *   Logger::info('Plugin activated');
 *   Logger::debug(['request' => $_POST]);
 *
 ***************************************************************************************************************/
class Logger
{
    protected const ENABLED = null;   // null = follow WP_DEBUG; true/false = explicit override
    protected const PREFIX = 'DefaultPrefix';

    /**
     * Whether logging is enabled.
     * ENABLED=null (default) defers to WP_DEBUG; true/false overrides.
     */
    protected static function is_enabled(): bool
    {
        if (static::ENABLED !== null) {
            return static::ENABLED;
        }
        return defined('WP_DEBUG') && WP_DEBUG;
    }

    // ---------------------------------------------------------------------
    // Public logging methods
    // ---------------------------------------------------------------------

    public static function info($message): void
    {
        self::write('INFO', $message);
    }

    public static function warning($message): void
    {
        self::write('WARNING', $message);
    }

    public static function error($message): void
    {
        self::write('ERROR', $message);
    }

    public static function debug($message): void
    {
        self::write('DEBUG', $message);
    }

    // ---------------------------------------------------------------------
    // Internal write method
    // ---------------------------------------------------------------------

    private static function write(string $level, $message): void
    {
        if (!static::is_enabled()) {
            return;
        }

        // Normalize message
        if (is_array($message) || is_object($message)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- Structured debug output is intentional for shared library logging.
            $message = print_r($message, true);
        }

        // $timestamp = date('Y-m-d H:i:s');
        $prefix = static::PREFIX;

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
        error_log(sprintf('[%s] [%s] %s', $prefix, $level, $message));
    }
}



/**************************************************************************************************************
 *
 * SingletonTrait
 *
 * Trait to implement the Singleton design pattern.
 *
 * This trait ensures that a class can only have one instance and provides a global point of access to it.
 * It prevents external instantiation, cloning, and unserialization.
 *
 **************************************************************************************************************/
/** @internal */
trait SingletonTrait
{
    private static $instances = [];
    public static function get_instance()
    {
        $cls = static::class;
        // Get the name of the called class
        if (!isset(self::$instances[$cls])) {
            self::$instances[$cls] = new static();
        }
        return self::$instances[$cls];
    }
    // Prevent external instantiation, cloning, and unserialization
    private function __construct()
    {
    }
    private function __clone()
    {
    }
}
/***************************************************************************************************************
 * Interface PluginEventListener
 *
 * This interface defines methods that should be implemented by any class that wants to listen to plugin events.
 * It includes methods for handling plugin load, activation, and deactivation events.
 **************************************************************************************************************/
/** @internal */
interface PluginEventListener
{
    public function on_plugin_load() : void;
    public function on_plugin_activate() : void;
    public function on_plugin_deactivate() : void;
}

trait PluginLifecycleTrait
{
    /**
     * Register WordPress plugin lifecycle hooks.
     */
    protected function register_lifecycle_hooks($plugin_file) {
        // Lifecycle hooks call directly into your overridable methods
        register_activation_hook($plugin_file, [$this, 'on_plugin_activate']);
        register_deactivation_hook($plugin_file, [$this, 'on_plugin_deactivate']);
        register_uninstall_hook($plugin_file, [static::class, 'on_plugin_uninstall']);

        // Fire on_plugin_load after plugins are loaded
        add_action('plugins_loaded', [$this, 'on_plugin_load']);
    }

    /**
     * Called on every request once plugins are loaded.
     */
    public function on_plugin_load() : void
    {
    }

    /**
     * Called on plugin activation.
     */
    public function on_plugin_activate() : void
    {
    }

    /**
     * Called on plugin deactivation.
     */
    public function on_plugin_deactivate() : void
    {
    }

    /**
     * Called on plugin uninstall (must be static).
     */
    public static function on_plugin_uninstall() : void
    {
    }
}



/**************************************************************************************************************
 *
 * Result Class
 *
 * Represents the result of an operation, typically used for AJAX responses.
 *
 **************************************************************************************************************/
/** @internal */
class Result
{
    /**
     * @var bool
     */
    public $success;

    /**
     * @var string
     */
    public $message;

    /**
     * @var mixed
     */
    public $value;

    /**
     * @var array
     */
    public $extra;

    /**
     * @param bool   $success
     * @param string $message
     * @param mixed  $value
     * @param array  $extra
     */
    public function __construct($success = true, $message = '', $value = null, array $extra = [])
    {
        $this->success = $success;
        $this->message = $message;
        $this->value   = $value;
        $this->extra   = $extra;
    }

    /**
     * @return array
     */
    public function toArray()
    {
        return [
            'success' => $this->success,
            'message' => $this->message,
            'value'   => $this->value,
            'extra'   => $this->extra,
        ];
    }

    /**
     * @return self
     */
    public static function true()
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self(true, 'Success');
        }
        return $instance;
    }

    /**
     * @param string $message
     * @param mixed  $value
     * @param array  $extra
     * @return self
     */
    public static function success($message = 'Success', $value = null, array $extra = [])
    {
        return new self(true, $message, $value, $extra);
    }

    /**
     * @param string $message
     * @param mixed  $value
     * @param array  $extra
     * @return self
     */
    public static function failure($message = 'Failure', $value = null, array $extra = [])
    {
        return new self(false, $message, $value, $extra);
    }
}

