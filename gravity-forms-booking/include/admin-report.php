<?php
defined('ABSPATH') or exit;

use skibacs\lodge\core\ReportAdminAbstract;

/**
 * LodgeReportAdmin
 *
 * Booking-specific report admin page.
 * Extends ReportAdminAbstract with:
 *  - Custom report root (include/report/)
 *  - lodge_id injected into each report's meta
 *  - Foldable menu shown above rendered reports
 *  - lodge_id carried through POST redirects
 */
class LodgeReportAdmin extends ReportAdminAbstract
{
    public const TITLE = 'Booking Reports';

    public function __construct($session, $parent_slug)
    {
        parent::__construct($session, $parent_slug, SLB_ABBR . '-lodge-report');
    }

    protected function get_report_root(): string
    {
        return SLB_PLUGIN_DIR . 'include/report';
    }

    // ---- Hooks ------------------------------------------------------------------

    /**
     * Inject the lodge_id from the current query into every report's meta array
     * so that LodgeBaseReport and DB-backed reports can use it.
     */
    protected function build_report_meta(string $report_key, array $meta): array
    {
        $meta['lodge_id'] = $this->get_query('lodge_id', '99,100');
        return $meta;
    }

    // ---- Rendering --------------------------------------------------------------

    protected function render_page_internal(): void
    {
        require_once SLB_PLUGIN_DIR . 'include/report/lodge-base-report.php';

        $report_key = $this->get_query('view_report');
        if ($report_key) {
            // Show collapsible menu at top of report page
            $start_date = $this->get_query('start_date');
            $end_date   = $this->get_query('end_date');
            $lodge_id   = $this->get_query('lodge_id', '99,100');
            $reports    = $this->reports;
            include SLB_PLUGIN_DIR . 'template/report-foldable-menu.php';
        }
        parent::render_page_internal();
    }

    protected function render_menu_internal(): void
    {
        $start_date = $this->get_query('start_date');
        $end_date   = $this->get_query('end_date');
        $reports    = $this->reports;
        include SLB_PLUGIN_DIR . 'template/report-menu.php';
    }

    // ---- POST handling ----------------------------------------------------------

    protected function handle_post_action_internal(): string
    {
        $lodge_id    = sanitize_text_field($_POST['lodge_id'] ?? '');
        $date_query  = $this->build_query_string();
        $lodge_query = ($lodge_id !== '') ? ('&lodge_id=' . urlencode($lodge_id)) : '';

        foreach ($this->reports as $key => $meta) {
            $button_name = 'display_' . $meta['slug'];
            if (!empty($_POST[$button_name])) {
                return admin_url('admin.php?page=' . $this->get_slug() . "&view_report={$key}" . $date_query . $lodge_query);
            }
        }

        if (!empty($_POST['email'])) {
            $this->send_email(
                sanitize_text_field($_POST['email_subject']),
                wp_kses_post($_POST['email_content']),
                wp_get_current_user()->user_email
            );
            return $_SERVER['HTTP_REFERER'];
        }

        throw new Exception('Invalid action specified.');
    }
}
