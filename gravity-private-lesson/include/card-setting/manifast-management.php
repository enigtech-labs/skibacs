<?php
return [
    'quicklink' => [
        'id' => 'quicklink',
        'title' => 'Quick Links',
        'icon' => 'dashicons-admin-links',
        'template' => 'card-quicklink.php',
        'desc' => 'Manage shortcuts and direct actions for lodge operations.',
    ],
    'lesson-catalog' => [
        'id' => 'lesson-catalog',
        'title' => 'Lesson Catalog',
        'icon' => 'dashicons-list-view',
        'template' => 'card-lesson-catalog.php',
        'desc' => 'Edit lesson label, sport, duration, and time slot.',
        'file' => 'include/card-setting/setting-lesson-catalog.php',
        'class' => 'skibacs\\coaching\\LessonCatalogSetting',
        'action' => [
            'save_lesson_catalog',
            'download_catalog_json',
            'upload_catalog_json',
            'revert_catalog_json',
        ],
    ],
    'lesson-limit' => [
        'id' => 'lesson-limit',
        'title' => 'Lesson Limits',
        'icon' => 'dashicons-chart-bar',
        'template' => 'card-lesson-limit.php',
        'desc' => 'Set per-lesson registration limits. Use 0 for uncapped.',
        'file' => 'include/card-setting/setting-lesson-limit.php',
        'class' => 'skibacs\\coaching\\LessonLimitSetting',
        'action' => [
            'save_lesson_limit',
        ],
    ],
    'lesson-pricing' => [
        'id' => 'lesson-pricing',
        'title' => 'Lesson Pricing',
        'icon' => 'dashicons-tickets-alt',
        'template' => 'card-lesson-pricing.php',
        'desc' => 'Set weekday and weekend base rates and the per-additional-person fee.',
        'file' => 'include/card-setting/setting-lesson-pricing.php',
        'class' => 'skibacs\\coaching\\LessonPricingSetting',
        'action' => [
            'save_lesson_pricing',
        ],
    ],
    [
        'id' => 'advanced_admin',
        'title' => 'Advanced Admin',
        'desc' => 'Configure form ID and other advanced settings.',
        'file' => 'include/card-setting/setting-advanced.php',
        'class' => 'skibacs\\coaching\\AdvancedAdminSetting',
        'template' => 'card-advanced.php',
        'action' => [
            'save_form_id',
        ],
    ],
];
