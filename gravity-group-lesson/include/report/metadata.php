<?php
// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Report metadata configuration
 * Each report has:
 *   - key (internal key, e.g. log_report)
 *   - class (report class)
 *   - title (full report name, used in views)
 *   - button_title (shorter label for button)
 *   - file (php file that implements it)
 *   - slug (short identifier used in button name and URLs)
 */
return [
    'lesson_summary_report' => [
        'class'         => \skibacs\lesson\LessonSummaryReport::class,
        'title'         => 'Registration Summary Report',
        'button_title'  => 'Summary',
        'file'          => 'registration-summary.php',
        'empty_message' => 'No summary data available.',
        'slug'          => 'registration_summary',
    ],
    'lesson_detail_report' => [
        'class'         => \skibacs\lesson\LessonDetailReport::class,
        'title'         => 'Registration Detail Report',
        'button_title'  => 'Detail',
        'file'          => 'registration-detail.php',
        'empty_message' => 'No registration records found.',
        'slug'          => 'registration_detail',
    ],
    'class_report' => [
        'class'         => \skibacs\lesson\ClassReport::class,
        'title'         => 'Class Report',
        'button_title'  => 'Class Report',
        'file'          => 'class-report.php',
        'empty_message' => 'No class data available.',
        'slug'          => 'class_report',
    ],
    'ability_summary_report' => [
        'class'         => \skibacs\lesson\AbilitySummaryReport::class,
        'title'         => 'Ability Summary Report',
        'button_title'  => 'Ability Summary',
        'file'          => 'ability-summary.php',
        'empty_message' => 'No ability summary data available.',
        'slug'          => 'ability_summary',
    ],
    'age_summary_report' => [
        'class'         => \skibacs\lesson\AgeSummaryReport::class,
        'title'         => 'Age Summary Report',
        'button_title'  => 'Age Summary',
        'file'          => 'age-summary.php',
        'empty_message' => 'No age summary data available.',
        'slug'          => 'age_summary',
    ],
    'waitlist_report' => [
        'class'         => \skibacs\lesson\WaitListReport::class,
        'title'         => 'WaitList Report',
        'button_title'  => 'WaitList',
        'file'          => 'waitlist.php',
        'empty_message' => 'No waitlist entries found.',
        'slug'          => 'waitlist_report',
    ],

    // 'group_lesson_report' => [
    //     'class'         => \skibacs\lesson\GroupLessonReport::class,
    //     'title'         => 'Group Lesson Report',
    //     'button_title'  => 'Group Lessons',
    //     'file'          => 'group-lesson.php',
    //     'empty_message' => 'No group lesson data available.',
    //     'slug'          => 'group_lesson',
    // ],
    'log_report' => [
        'class'         => \skibacs\lesson\LogReport::class,
        'title'         => 'Log Report',
        'button_title'  => 'Action Log',
        'file'          => 'log.php',
        'empty_message' => 'No log data available.',
        'slug'          => 'log',
    ],
];
