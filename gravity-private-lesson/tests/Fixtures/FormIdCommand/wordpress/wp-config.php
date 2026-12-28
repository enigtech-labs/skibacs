<?php

define('DB_NAME', 'fixture');
define('DB_USER', 'fixture');
define('DB_PASSWORD', 'fixture');
define('DB_HOST', 'localhost');

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

require_once ABSPATH . 'wp-settings.php';
