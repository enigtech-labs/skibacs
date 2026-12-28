<?php
/**
 * Sample settings for building and testing. All IDs, links and prices are
 * invented. script/build.sh copies this file to build/env/config.php.
 */

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

return [
    // General Private Lesson Registration form
    'private-lesson-registration' => [
        'dev_mode' => true,
        'default_form_id' => 31,
        'prototype_form_id' => 32,
        'finger_print' => 'private-lesson-registration',

        // Fallback maximum when a selected catalog row cannot yet be
        // resolved. Resolved private/household rows use 3/5 respectively.
        // Per-lesson cumulative capacity is configured separately.
        'max_group_size' => 5,

    ],

    // Registration list admin (extends EntryManagementAdmin).
    'registration' => [
        'list_fields' => ['id', 'date_created', 'member_name', 'discipline', 'lesson', 'num_students'],
        'view_fields' => [
            'id', 'date_created', 'transaction_id', 'member_name', 'email', 'contact_phone', 'discipline',
            'priv_ski', 'priv_sb', 'multi_ski', 'multi_sb', 'num_students',
            // Student 1
            'student_name', 'age_range', 'student_age', 'birth_date', 'lesson_phone', 'lesson_phone_type',
            'ability_level', 'guardian_name', 'guardian_email',
            // Student 2
            'student_name_2', 'age_range_2', 'student_age_2', 'birth_date_2', 'lesson_phone_2', 'lesson_phone_type_2',
            'ability_level_2', 'guardian_name_2', 'guardian_email_2',
            // Student 3
            'student_name_3', 'age_range_3', 'student_age_3', 'birth_date_3', 'lesson_phone_3', 'lesson_phone_type_3',
            'ability_level_3', 'guardian_name_3', 'guardian_email_3',
            // Student 4
            'student_name_4', 'age_range_4', 'student_age_4', 'birth_date_4', 'lesson_phone_4', 'lesson_phone_type_4',
            'ability_level_4', 'guardian_name_4', 'guardian_email_4',
            // Student 5
            'student_name_5', 'age_range_5', 'student_age_5', 'birth_date_5', 'lesson_phone_5', 'lesson_phone_type_5',
            'ability_level_5', 'guardian_name_5', 'guardian_email_5',
            // Payment
            'single_day_product', 'three_day_product', 'addl_student_product', 'coupon', 'total', 'code', 'class',
            // Notes
            'comments', 'notes',
        ],
        'edit_fields' => [],
    ],
];
