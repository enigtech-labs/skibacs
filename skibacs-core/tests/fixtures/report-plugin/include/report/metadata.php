<?php

return [
    'first' => [
        'class' => \CoreReportTest\FixtureReport::class,
        'file' => 'report.php',
        'title' => 'First report',
        'slug' => 'not-the-page-slug',
        'report_key' => 'not-the-report-key',
    ],
    'second' => [
        'class' => \CoreReportTest\FixtureReport::class,
        'file' => 'report.php',
        'title' => 'Second report',
        'slug' => 'another-menu-slug',
    ],
];
