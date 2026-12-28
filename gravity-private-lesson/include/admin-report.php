<?php
namespace skibacs\coaching;

use skibacs\coaching\core\ReadOnlyReportAdminAbstract;

if (!defined('ABSPATH')) {
    exit;
}


class ReportAdmin extends ReadOnlyReportAdminAbstract
{
    protected const SLUG = PL_ABBR . '-report';
    public const TITLE = 'Report';
    protected const DEFAULT_REPORT = 'lesson_summary_report';

    protected function enqueue_scripts_internal($hook)
    {
        parent::enqueue_scripts_internal($hook);
        wp_enqueue_style(
            'pl-report-theme',
            PL_PLUGIN_URL . 'asset/css/report-admin-private.css',
            [$this->get_slug() . '-style'],
            '1.0.4'
        );
        if ($this->get_report_view() === 'signup_report') {
            wp_enqueue_script(
                'pl-signup-report-filter',
                PL_PLUGIN_URL . 'asset/js/signup-report-filter.js',
                [],
                '1.0.2',
                true
            );
        }
        if ($this->get_report_view() === 'class_report') {
            wp_enqueue_script(
                'pl-class-report-filters',
                PL_PLUGIN_URL . 'asset/js/class-report-filters.js',
                [],
                '1.0.1',
                true
            );
        }
        $view = $this->get_report_view();
        if (in_array($view, ['signup_report', 'class_report', 'ability_summary_report', 'age_summary_report'], true)) {
            $dependencies = [];
            if ($view === 'signup_report') {
                $dependencies[] = 'pl-signup-report-filter';
            } elseif ($view === 'class_report') {
                $dependencies[] = 'pl-class-report-filters';
            }
            wp_enqueue_script(
                'pl-time-slot-filter',
                PL_PLUGIN_URL . 'asset/js/time-slot-filter.js',
                $dependencies,
                '1.0.0',
                true
            );
        }
    }

    protected function get_report_view()
    {
        return $_GET['view'] ?? $_GET['view_report'] ?? static::DEFAULT_REPORT;
    }
}

