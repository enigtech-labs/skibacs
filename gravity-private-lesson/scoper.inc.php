<?php

use Symfony\Component\Finder\Finder;

return [
    // Namespace prefix that will be added to all your dependencies
    'prefix' => 'skibacs\coaching',

    'finders' => [
        Finder::create()
            ->files()
            ->in(__DIR__ . '/lib/core')
            ->exclude(['bin', 'tests'])
    ],

    // 'exclude-namespaces' => [
    //     'PhpOffice\\PhpSpreadsheet',
    //     'Composer\\Autoload',
    // ],
    // 'exclude-classes' => [
    //     'Composer\\Autoload\\ClassLoader',
    // ],

    // Expose WordPress globals (they should never be prefixed)
    'expose-global-classes' => true,
    'expose-global-functions' => true,
    'expose-global-constants' => true,

    // GravityView is optional. function_exists() must look for the real name.
    'exclude-functions' => ['gravityview'],

    // Explicitly expose classes you want to remain untouched
    'expose-classes' => [
        'WP_*',
        'wpdb',
        'ABSPATH',
        'GFAPI',
        'Exception',
    ],

    'exclude-classes' => [
        'GFAPI',
    ],

    // Whitelist WordPress globals and other things that must stay untouched
    // 'whitelist' => [
    //     'WP_*',
    //     'wpdb',
    //     'ABSPATH',
    // ],
];


