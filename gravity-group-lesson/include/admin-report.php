<?php
namespace skibacs\lesson;

use skibacs\core\ReportAdminAbstract;

if (!defined('ABSPATH')) {
    exit;
}


class ReportAdmin extends ReportAdminAbstract
{
    protected const SLUG = LR_ABBR . '-report';
    public const TITLE = 'Report';
    protected const REPORT_ROOT = LR_PLUGIN_DIR . 'include/report';

    public function __construct($session, $parent_slug)
    {
        parent::__construct($session, $parent_slug);
        $this->REPORT_MENU = LR_PLUGIN_DIR . 'template/lesson-report-menu.php';
    }

    protected function get_query($name, $default_value = null)
    {
        parent::get_query($name, $default_value);  // build the cache
        $this->cached_query['start_date'] = null;
        $this->cached_query['end_date'] = null;
        return $this->cached_query[$name] ?? $default_value;
    }

    protected function build_query_string(): string
    {
        $time_slot = isset($_POST['time_slot']) ? sanitize_text_field($_POST['time_slot']) : '';

        $query = '';

        if (!empty($time_slot)) {
            // URL-encode to safely handle spaces (e.g. "Saturday Morning")
            $query .= "&time_slot=" . rawurlencode($time_slot);
        }

        error_log('Built query string: ' . $query);

        return $query;
    }
}

