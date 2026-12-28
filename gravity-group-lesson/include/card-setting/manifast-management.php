<?php
return [
    'quicklink' => [
        'id' => 'quicklink',
        'title' => 'Quick Links',
        'icon' => 'dashicons-admin-links',
        'template' => 'card-quicklink.php',
        'desc' => 'Manage shortcuts and direct actions for lodge operations.',
    ],
    'limit' => [
        'id' => 'limit',
        'title' => 'Lesson Limits',
        'class' => '\skibacs\lesson\LimitSetting',
        'file' => 'include/card-setting/setting-limit.php',
        'template' => 'card-limit.php',
        'icon' => 'dashicons-groups',
        'desc' => 'Adjust capacity limits for each lesson group.',
        'action' => ['save_limits', 'reset_limits'], // matches method names
    ],
    'price' => [
        'id' => 'price',
        'title' => 'Lesson Pricing',
        'class' => '\skibacs\lesson\PriceSetting',
        'file' => 'include/card-setting/setting-price.php',
        'template' => 'card-price.php',
        'icon' => 'dashicons-tickets-alt',
        'desc' => 'Edit member, guest, and instructor pricing for each lesson group.',
        'action' => ['save_prices', 'download_pricing_json', 'upload_pricing_json', 'revert_pricing_json'],
    ],
    'lesson-name' => [
        'id' => 'lesson-name',
        'title' => 'Lesson Name',
        'class' => '\skibacs\lesson\cards\CardLessonName',
        'file' => 'include/card-setting/setting-lesson-name.php',
        'template' => 'card-lesson-name.php',
        'icon' => 'dashicons-welcome-learn-more',
        'desc' => 'Update display labels for lessons in the registration form.',
        'action' => ['save_lesson_name'],
    ],
    [
        'id' => 'advanced_admin',
        'title' => 'Advanced Admin',
        'desc' => 'Download / upload / revert pricing option JSON.',
        'file' => 'include/card-setting/setting-advanced.php',
        'class' => 'skibacs\\lesson\\AdvancedAdminSetting',
        'template' => 'card-advanced.php',
        'action' => [
            'save_form_id',
        ],
    ],
];
