<?php

if (!defined('WP_DEBUG')) {
    define('WP_DEBUG', false);
}

function add_filter($hook, $callback, $priority = 10, $acceptedArgs = 1): void
{
}

require dirname(__DIR__) . '/wp-cli-bootstrap.php';
