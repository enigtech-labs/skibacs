<?php
/**
 * Sample settings for building and testing. All IDs, links and prices are
 * invented. script/build.sh copies this file to build/env/config.php.
 */

if (!defined('ABSPATH')) exit;

return [
    'quick_links' => [
        'blocked_rooms' => '/wp-admin/admin.php?page=gf_entries&id=11',
        'winter_rooms' => '/wp-admin/admin.php?page=gf_entries&id=12',
        'winter_booking' => '/sample-winter-booking/',
        'summer_rooms' => '/wp-admin/admin.php?page=gf_entries&id=13',
        'summer_booking' => '/sample-summer-booking/',
    ],

    // Winter Booking form
    'winter_booking' => [
        'lodge_id' => 1,
        'form_id' => 12,
        'page_ids' => [],
        'gv_id' => -1,
        'finger_print' => 'winter-lodge-booking',

        // Pricing
        'pricing' => [
            'member' => [
                'adult' => 40,
                'child' => 20
            ],
            'non_member' => [
                'adult' => 50,
                'child' => 30
            ]
        ],
    ],

    // Summer Booking form
    'summer_booking' => [
        'lodge_id' => 2,
        'form_id' => 13,
        'gv_id' => -1,
        'page_ids' => [],
        'finger_print' => 'summer-lodge-booking',

        // Pricing
        'pricing' => [
            'member' => [
                'adult' => 35,
                'child' => 15
            ],
            'non_member' => [
                'adult' => 45,
                'child' => 20
            ]
        ],
    ],

    // Blocking form
    'blocking' => [
        'form_id' => 11,
        'gv_id' => -1,
        'page_ids' => [],
        'finger_print' => 'lodge-blocking',
    ],

    // email cc list
    'cc' => [
    ],
];
