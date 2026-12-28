<?php

use Symfony\Component\Finder\Finder;

return [
    // Namespace prefix that will be added to all your dependencies
    'prefix' => 'skibacs\lodge',

    'finders' => [
        Finder::create()
            ->files()
            ->in(__DIR__ . '/lib/core')
            ->exclude(['bin', 'tests'])
    ],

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
        'GFFormsModel',
        'GFCommon',
    ],

    // Fix scoped references to Gravity Forms and WordPress globals
    'patchers' => [
        function (string $filePath, string $prefix, string $content): string {
            // Restore Gravity Forms classes that were incorrectly scoped
            $content = str_replace("use {$prefix}\\GFAPI;", 'use GFAPI;', $content);
            $content = str_replace("use {$prefix}\\GFFormsModel;", 'use GFFormsModel;', $content);
            $content = str_replace("use {$prefix}\\GFCommon;", 'use GFCommon;', $content);
            return $content;
        },
    ],
];


