<?php

namespace core;

if (!defined('ABSPATH')) exit;

use \Exception;


/**
 * Core Session class — base for plugin-specific session managers.
 *
 * Provides lazy property access to:
 *  - config data
 *  - report metadata
 *  - static constants (ABBR, APP, PLUGIN_DIR, PLUGIN_URL)
 *
 * Subclasses must define constants ABBR, APP, PLUGIN_DIR, and PLUGIN_URL.
 *
 * @internal
 */
class Session
{
    public const ABBR = null;
    public const APP = null;
    public const PLUGIN_DIR = null;
    public const PLUGIN_URL = null;

    protected $property_cache = null;

    /**
     * Constructor
     * Ensures required constants are defined and loads base config.
     *
     * @throws Exception
     */
    public function __construct()
    {
        if (empty(static::ABBR) || empty(static::APP) || empty(static::PLUGIN_DIR) || empty(static::PLUGIN_URL)) {
            throw new Exception("ABBR, APP, PLUGIN_DIR, and PLUGIN_URL must be defined in subclass.");
        }
        $this->property_cache = [
            'abbr' => static::ABBR,
            'app' => static::APP,
            'plugin_dir' => static::PLUGIN_DIR,
            'plugin_url' => static::PLUGIN_URL,
            'config' => file_exists(static::PLUGIN_DIR . 'build/env/config.php')
                ? (include static::PLUGIN_DIR . 'build/env/config.php')
                : (file_exists(static::PLUGIN_DIR . 'conf/config.php')
                    ? (include static::PLUGIN_DIR . 'conf/config.php')
                    : []),
        ];
    }

    /**
     * Lazy property getter for session attributes.
     */
    public function __get(string $property)
    {
        switch ($property) {
            case 'report_metadata':
                static $report_metadata = null;
                if ($report_metadata === null) {
                    $report_metadata = include static::PLUGIN_DIR . 'include/report/metadata.php';
                }
                return $report_metadata;

            default:
                return $this->property_cache[$property] ?? null;
        }
    }
}
