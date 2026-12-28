<?php
namespace core;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

use Exception;

// =================================================================================================
//
//  Base Report
//
// =================================================================================================

abstract class BaseReport
{
    protected const NAME = '';
    protected $REPORT_VIEWER;

    protected $session;
    protected $meta;
    protected $start_date = null;
    protected $end_date = null;

    public function __construct(
        $session,
        $meta
    ) {
        $this->session = $session;
        $this->meta = $meta;
        $this->REPORT_VIEWER = plugin_dir_path(__FILE__) . 'template/report-viewer.php';
    }

    abstract public function get_data($start_date, $end_date): array;

    public function get_name(): string
    {
        return static::NAME;
    }

    public function get_report_key(): string
    {
        return $this->meta['report_key'];
    }

    public function get_report_name(): string
    {
        if ($this->start_date === null || $this->end_date === null) {
            return esc_html($this->meta['title']);
        } else {
            return '<strong>' . esc_html($this->meta['title']) . '</strong> (' . esc_html("{$this->start_date} - {$this->end_date}") . ')';
        }
    }

    public function get_delivery_rows($start_date, $end_date): iterable
    {
        yield from $this->get_data($start_date, $end_date);
    }

    protected function get_paginated_rows(callable $fetch_page): iterable
    {
        $total = null;
        $delivered = 0;
        $page_count = 1;
        for ($page = 1; $page <= $page_count; $page++) {
            $result = $fetch_page($page);
            if ($total === null) {
                $total = (int) $result['total'];
                $page_count = max(1, (int) $result['total_pages']);
            }
            if ((int) $result['page'] !== $page || (int) $result['total'] !== $total) {
                throw new Exception('Report changed while being generated. Please try again.');
            }
            foreach ($result['rows'] as $row) {
                $delivered++;
                yield $row;
            }
        }
        if ($delivered !== $total) {
            throw new Exception('Incomplete report data. Please try again.');
        }
    }

    protected function build_table(iterable $data): array
    {
        $headers = [];
        $rows = [];
        foreach ($data as $row) {
            if (!is_array($row) && !is_object($row)) {
                throw new Exception('Report delivery requires tabular rows.');
            }
            $row = (array) $row;
            foreach (array_keys($row) as $header) {
                $headers[$header] = true;
            }
            $rows[] = $row;
        }
        return [array_keys($headers), $rows];
    }

    protected function format_delivery_value($value): string
    {
        if ($value === null || is_scalar($value)) {
            return (string) $value;
        }
        $json = wp_json_encode($value, JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new Exception('Report value could not be encoded.');
        }
        return $json;
    }

    private function csv_value($value): string
    {
        $text = $this->format_delivery_value($value);
        // Keep spreadsheet applications from interpreting user data as formulas.
        return is_string($value) && preg_match('/^[\s]*[=+@-]/', $text) ? "'" . $text : $text;
    }

    public function get_csv_content($start_date, $end_date): string
    {
        [$headers, $rows] = $this->build_table($this->get_delivery_rows($start_date, $end_date));
        $output = fopen('php://temp', 'w+');
        if ($output === false) {
            throw new Exception('CSV output could not be opened.');
        }
        try {
            if (fwrite($output, "\xEF\xBB\xBF") !== 3) {
                throw new Exception('CSV output could not be written.');
            }
            if ($headers) {
                if (fputcsv($output, array_map([$this, 'csv_value'], $headers), ',', '"', '') === false) {
                    throw new Exception('CSV output could not be written.');
                }
                foreach ($rows as $row) {
                    $values = [];
                    foreach ($headers as $header) {
                        $values[] = $this->csv_value($row[$header] ?? '');
                    }
                    if (fputcsv($output, $values, ',', '"', '') === false) {
                        throw new Exception('CSV output could not be written.');
                    }
                }
            }
            rewind($output);
            $content = stream_get_contents($output);
            if ($content === false) {
                throw new Exception('CSV output could not be read.');
            }
            return $content;
        } finally {
            fclose($output);
        }
    }

    public function download_csv($start_date, $end_date): void
    {
        $content = $this->get_csv_content($start_date, $end_date);
        if (headers_sent()) {
            throw new Exception('CSV download must run before page output.');
        }
        $filename = sanitize_key($this->get_report_key()) ?: 'report';
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        header('X-Content-Type-Options: nosniff');
        echo $content;
        exit;
    }

    public function get_email_content($start_date, $end_date): string
    {
        [$headers, $rows] = $this->build_table($this->get_delivery_rows($start_date, $end_date));
        $title = $this->meta['title'];
        $empty_message = $this->meta['empty_message'] ?? __('No data available.', 'default');
        $email = true;
        ob_start();
        try {
            include plugin_dir_path(__FILE__) . 'template/report-email.php';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    protected function render_pagination(
        string $summary,
        int $page,
        int $total_pages,
        ?string $prev_url,
        ?string $next_url,
        string $text_domain = 'default'
    ): void {
        include plugin_dir_path(__FILE__) . 'template/report-pagination.php';
    }

    public function render($start_date, $end_date): void
    {
        // Get the report data
        $data = $this->get_data($start_date, $end_date);

        // Build variables for the template
        $title = $this->get_report_name();

        $backlink = admin_url('admin.php?page=' . $this->meta['slug'] . '&' . http_build_query([
            'start_date' => $start_date,
            'end_date' => $end_date,
        ]));

        $empty_message = $this->meta['empty_message'] ?? "No data available.";

        $report_key = $this->meta['report_key'];
        $export_filename = $report_key . '-' .
            gmdate('Ymd', strtotime($start_date)) . '-' .
            gmdate('Ymd', strtotime($end_date)) . '.csv';

        // Local scope for template
        include $this->REPORT_VIEWER;
    }

    public function export_csv($start_date, $end_date): void
    {
        $filename = $this->get_report_key() . '-' .
            gmdate('Ymd', strtotime($start_date)) . '-' .
            gmdate('Ymd', strtotime($end_date)) . '.csv';

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
        error_log("Exporting CSV for report: " . $filename);
        $results = $this->get_data($start_date, $end_date);

        // Clean any previous output buffer
        if (ob_get_length()) {
            ob_end_clean();
        }

        // Send headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        // Write BOM so Excel opens UTF-8 properly (important for emoji)
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writing to local temp CSV file.
        fwrite($output, "\xEF\xBB\xBF");


        if (!empty($results)) {
            // Build stable header row from union of all keys
            $headers = [];
            foreach ($results as $row) {
                $headers = array_merge($headers, array_keys((array) $row));
            }
            $headers = array_values(array_unique($headers));

            fputcsv($output, array_map([$this, 'csv_value'], $headers));

            // Output rows in header order
            foreach ($results as $row) {
                $arr = (array) $row;
                $line = [];
                foreach ($headers as $h) {
                    $line[] = $this->csv_value($arr[$h] ?? '');
                }
                fputcsv($output, $line);
            }
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing local temp CSV file.
        fclose($output);

        // Prevent WP footer from polluting CSV
        exit;
    }
}



abstract class ReadOnlyTableReport extends BaseReport
{
    public function render($start_date, $end_date): void
    {
        [$headers, $rows] = $this->build_table($this->get_data($start_date, $end_date));
        $title = $this->meta['title'];
        $empty_message = $this->meta['empty_message'] ?? __('No data available.', 'default');
        $email = false;
        $query = [
            'page' => $this->meta['slug'],
            'view' => $this->get_report_key(),
        ];
        if ($start_date !== null && $end_date !== null) {
            $query['start_date'] = $start_date;
            $query['end_date'] = $end_date;
        }
        $refresh_url = add_query_arg($query, admin_url('admin.php'));
        include plugin_dir_path(__FILE__) . 'template/report-table.php';
    }
}

// =================================================================================================
//
//  Gravity Report
//
// =================================================================================================
abstract class GravityReport extends BaseReport
{
    protected function initialize_extraction()
    {
    }

    /**
     * For each entry, return an array of "row" items.
     * - For single-row reports: return [ (object)$row ].
     * - For multi-row reports (like per-student expansion): return [ $row1, $row2, ... ].
     */
    abstract protected function extract_row_data(array $entry): array;

    /**
     * Final transform/sort/aggregate on the flat list of rows.
     */
    protected function process_rows(array $rows): array
    {
        return $rows;
    }


    public function get_data($start_date, $end_date): array
    {
        $session = $this->session;
        $form_id = $this->meta['form_id'] ?? $session->form_id;

        $criteria = ['status' => 'active'];
        $paging   = ['offset' => 0, 'page_size' => 200];
        $rows     = [];

        $this->initialize_extraction();

        do {
            $entries = \GFAPI::get_entries($form_id, $criteria, [], $paging);
            if (is_wp_error($entries)) {
                throw new Exception('Error retrieving entries: ' . $entries->get_error_message());
            }

            foreach ($entries as $entry) {
                $entry_rows = $this->extract_row_data($entry);

                // Allow empty / no-rows from this entry
                if (empty($entry_rows)) {
                    continue;
                }

                // Treat extract_row_data as returning an array of rows
                foreach ($entry_rows as $row) {
                    if ($row) {
                        $rows[] = $row;
                    }
                }
            }

            // Advance paging so we don't refetch the same page
            $paging['offset'] += $paging['page_size'];

        } while (!empty($entries) && count($entries) === $paging['page_size']);

        $rows = $this->process_rows($rows);

        return $rows;
    }
}



// =================================================================================================
//
//  ReportAdminAbstract
//
// =================================================================================================
class ReportAdminAbstract extends AdminAbstract
{
    protected $reports;
    protected $REPORT_ROOT;
    protected $REPORT_MENU;
    protected $default_start_date = '-1 month';
    protected $default_end_date = '+1 day';

    /**
     * Override in subclasses to change the report directory.
     * Called during __construct so PHP dispatches to the subclass version.
     */
    protected function get_report_root(): string
    {
        return $this->session->plugin_dir . 'include/report';
    }

    /**
     * Report metadata: key => [ 'class' => ..., 'title' => ..., 'file' => ... ]
     *
     * @param string $slug Optional override for the admin page slug.
     *                     Defaults to "{abbr}-report".
     */
    public function __construct($session, $parent_slug, string $slug = '')
    {
        $slug = $slug ?: ($session->abbr . '-report');

        parent::__construct($session, $slug, $parent_slug);

        $this->REPORT_ROOT = $this->get_report_root();
        $this->REPORT_MENU = plugin_dir_path(__FILE__) . 'template/report-menu.php';

        $this->reports = require $this->REPORT_ROOT . '/metadata.php';
    }


    protected $cached_query = null;
    protected function get_query($name, $default_value = null)
    {
        if ($this->cached_query === null) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $raw = $_SERVER['QUERY_STRING'] ?? '';
            parse_str($raw, $params);
            $params = array_map('sanitize_text_field', $params);

            // Normalize dates with fallback
            $params['start_date'] = $this->normalize_date($params['start_date'] ?? '', $this->default_start_date);
            $params['end_date'] = $this->normalize_date($params['end_date'] ?? '', $this->default_end_date);

            $this->cached_query = $params;
        }

        // If name specified, return it or default
        return $this->cached_query[$name] ?? $default_value;
    }



    protected function enqueue_scripts_internal($hook)
    {

        wp_enqueue_style(
            $this->session->abbr . '-report-viewer-style',
            plugin_dir_url(__FILE__) . 'asset/css/report-viewer.css',
            [],
            '1.0.18'
        );
        wp_enqueue_script('jquery');
        wp_enqueue_script(
            $this->session->abbr . '-report-menu-script',
            plugin_dir_url(__FILE__) . 'asset/js/report-menu.js',
            ['jquery'],
            '1.0.0',
            true
        );
        wp_enqueue_script(
            $this->session->abbr . '-report-viewer-script',
            plugin_dir_url(__FILE__) . 'asset/js/report-viewer.js',
            [],
            '1.0.2',
            true
        );
    }

    /**
     * Override in subclasses to inject extra context (e.g. lodge_id) into
     * the meta array before a report class is instantiated.
     */
    protected function build_report_meta(string $report_key, array $meta): array
    {
        return $meta;
    }

    protected function render_page_internal()
    {
        echo '<h1>' . static::TITLE . '</h1>';

        $report_key = $this->get_query('view_report');
        $method = $this->get_query('method', 'render');
        $start_date = $this->get_query('start_date');
        $end_date = $this->get_query('end_date');
        $slug = $this->get_slug();

        if ($report_key && isset($this->reports[$report_key])) {
            $meta = $this->build_report_meta($report_key, $this->reports[$report_key]);

            if (!in_array($method, ['render', 'export'], true)) {
                throw new Exception("Invalid method specified.");
            }

            // Lazy-load the file only when needed
            require_once $this->REPORT_ROOT . '/' . $meta['file'];

            $class = $meta['class'];
            $meta['report_key'] = $report_key;
            $meta['slug'] = $slug;
            $meta['form_nounce'] = $this->get_nounce();
            $meta['form_action'] = $this->get_action();

            $report = new $class($this->session, $meta);

            switch ($method) {
                case 'export':
                    $report->export_csv($start_date, $end_date);
                    break;
                case 'render':
                    $report->render($start_date, $end_date);
                    break;
            }
        } else {
            $this->render_menu_internal();
        }
    }


    protected function render_menu_internal(): void
    {
        $report_metadata = $this->session->report_metadata;
        $start_date = $this->get_query('start_date');
        $end_date = $this->get_query('end_date');

        include $this->REPORT_MENU;
    }


    protected function handle_post_action_internal(): string
    {
        // Build query string for date range
        $date_query = $this->build_query_string();

        // Loop through reports using metadata
        foreach ($this->reports as $key => $meta) {
            $button_name = 'display_' . $meta['slug'];
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in calling code.
            if (!empty($_POST[$button_name])) {
                return admin_url("admin.php?page=" . $this->get_slug() . "&view_report={$key}" . $date_query);
            }
        }

        // Special case: transaction upload
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in calling code.
        if (!empty($_POST['upload_transaction'])) {
            if (!isset($this->reports['transaction_report'])) {
                throw new Exception("Transaction report not defined in metadata.");
            }
            $meta = $this->reports['transaction_report'];
            require_once $this->REPORT_ROOT . '/' . $meta['file'];

            $class = $meta['class'];
            $meta['report_key'] = 'transaction_report';
            $meta['slug'] = $this->get_slug();
            $report = new $class($this->session, $meta);
            $count = $report->upload_transaction();

            $url = admin_url("admin.php?page=" . $this->get_slug() . "&view_report=transaction_report" . $date_query);
            $url = add_query_arg(['success' => '1', 'message' => "Successfully saved {$count} rows."], $url);
            return $url;
        }

        // Special case: email
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in calling code.
        if (!empty($_POST['email'])) {
            $this->send_email(
                // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Nonce verified in calling code.
                sanitize_text_field(wp_unslash($_POST['email_subject'])),
                // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Nonce verified in calling code.
                wp_kses_post(wp_unslash($_POST['email_content'])),
                wp_get_current_user()->user_email
            );
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            return $_SERVER['HTTP_REFERER'];
        }

        throw new Exception("Invalid action specified.");
    }

    /**
     * Build query string for start_date and end_date.
     *
     * @return string Query string (e.g. "&start_date=2024-11-01&end_date=2025-11-30")
     * @throws Exception if date validation fails
     */
    protected function build_query_string(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in calling code.
        $start_date = $this->normalize_date(isset($_POST['start_date']) ? wp_unslash($_POST['start_date']) : '', $this->default_start_date);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in calling code.
        $end_date = $this->normalize_date(isset($_POST['end_date']) ? wp_unslash($_POST['end_date']) : '', $this->default_end_date);

        if (\strtotime($start_date) >= \strtotime($end_date)) {
            throw new Exception("Start date must be before end date.");
        }

        return "&start_date={$start_date}&end_date={$end_date}";
    }


    protected function send_email($subject, $content, $recipient): void
    {
        $headers = array('Content-Type: text/html; charset=UTF-8');

        // Send the email
        $sent = wp_mail($recipient, $subject, $content, $headers);

        if ($sent) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
            error_log("Email sent to $recipient.");
        } else {
            throw new Exception("Failed to send email to $recipient.");
        }
    }

    private function normalize_date(string $input, string $fallback): string
    {
        if (empty($input)) {
            // Fallback if missing
            return gmdate('Y-m-d', strtotime($fallback));
        }

        $dt = \DateTime::createFromFormat('Y-m-d', $input);
        if ($dt) {
            return $dt->format('Y-m-d');
        }
        throw new \Exception("Invalid date format: '$input'. Expected YYYY-MM-DD.");
    }
}

/**
 * Registry-driven reports with optional dates and CSV/email delivery, but no data writes.
 * Subclasses declare DEFAULT_REPORT and keep data and presentation in BaseReport.
 */
abstract class ReadOnlyReportAdminAbstract extends ReportAdminAbstract
{
    public const TITLE = 'Report';
    protected const DEFAULT_REPORT = '';
    protected const TEXT_DOMAIN = 'default';
    protected const DATE_FILTERS = false;
    protected $report_dates = [null, null];
    protected $report_views = [];

    public function render_page(): void
    {
        if (!$this->can_do()) {
            wp_die(esc_html__('Insufficient permissions.', static::TEXT_DOMAIN), '', ['response' => 403]);
        }

        parent::render_page();
    }

    protected function enqueue_scripts_internal($hook)
    {
        wp_enqueue_style(
            $this->get_slug() . '-style',
            plugin_dir_url(__FILE__) . 'asset/css/report-admin.css',
            [],
            hash_file('sha256', __DIR__ . '/asset/css/report-admin.css')
        );
    }

    protected function get_report_view()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only registry selection.
        return $_GET['view'] ?? static::DEFAULT_REPORT;
    }

    protected function get_report_dates(): array
    {
        if (!static::DATE_FILTERS) {
            return [null, null];
        }

        $dates = [];
        foreach (['start_date' => $this->default_start_date, 'end_date' => $this->default_end_date] as $key => $fallback) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only date filter.
            $value = isset($_GET[$key]) ? wp_unslash($_GET[$key]) : gmdate('Y-m-d', strtotime($fallback));
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
                throw new Exception(__('Invalid report date. Use YYYY-MM-DD.', static::TEXT_DOMAIN));
            }
            $date = \DateTime::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                throw new Exception(__('Invalid report date. Use YYYY-MM-DD.', static::TEXT_DOMAIN));
            }
            $dates[] = $value;
        }
        if ($dates[0] >= $dates[1]) {
            throw new Exception(__('Start date must be before end date.', static::TEXT_DOMAIN));
        }
        return $dates;
    }

    protected function load_report(string $view): BaseReport
    {
        if (!is_array($this->reports) || !isset($this->reports[$view])) {
            throw new Exception('Invalid report view.');
        }

        if (!is_array($this->reports[$view])) {
            throw new Exception('Invalid report metadata.');
        }
        $meta = $this->build_report_meta($view, $this->reports[$view]);
        foreach (['class', 'file', 'title'] as $field) {
            if (!isset($meta[$field]) || !is_string($meta[$field]) || $meta[$field] === '') {
                throw new Exception("Invalid report metadata: {$field}.");
            }
        }
        $file = $this->REPORT_ROOT . '/' . $meta['file'];
        if (!is_readable($file)) {
            throw new Exception('Report file is not readable.');
        }
        require_once $file;
        $class = $meta['class'];
        if (!is_subclass_of($class, BaseReport::class)) {
            throw new Exception('Report class must extend BaseReport.');
        }

        // Page context takes precedence over report/menu metadata.
        $meta['report_key'] = $view;
        $meta['slug'] = $this->get_slug();
        $meta['actions_in_header'] = true;
        $meta['views'] = [];
        foreach ($this->reports as $key => $entry) {
            if (!is_array($entry) || !isset($entry['title']) || !is_string($entry['title'])) {
                throw new Exception('Invalid report title.');
            }
            $meta['views'][$key] = $entry['title'];
        }
        $this->report_views = $meta['views'];
        return new $class($this->session, $meta);
    }

    protected function render_page_internal(): void
    {
        $view = $this->get_report_view();
        if (!is_string($view) || !is_array($this->reports) || !isset($this->reports[$view])) {
            echo '<div class="notice notice-error"><p>'
                . esc_html__('Invalid report view.', static::TEXT_DOMAIN) . '</p></div>';
            return;
        }
        $this->report_dates = $this->get_report_dates();
        $report = $this->load_report($view);
        echo '<div class="core-report-header"><h1>' . esc_html(__(static::TITLE, static::TEXT_DOMAIN)) . '</h1>';
        $this->render_delivery_actions($view);
        echo '</div>';
        $this->render_navigation($view, $this->report_views);
        $report->render($this->report_dates[0], $this->report_dates[1]);
    }

    protected function render_navigation(string $active_report_view, array $report_views): void
    {
        $page_slug = $this->get_slug();
        $navigation_label = __('Report views', static::TEXT_DOMAIN);
        [$start_date, $end_date] = $this->report_dates;
        $date_query = static::DATE_FILTERS ? compact('start_date', 'end_date') : [];
        include plugin_dir_path(__FILE__) . 'template/report-navigation.php';
        if (static::DATE_FILTERS) {
            $text_domain = static::TEXT_DOMAIN;
            include plugin_dir_path(__FILE__) . 'template/report-date-filters.php';
        }
    }

    final public function handle_post_action(): void
    {
        $operation = $_POST['report_action'] ?? null;
        if (!is_string($operation) || !in_array($operation, ['csv', 'email'], true)) {
            wp_die(esc_html__('Unsupported report action.', static::TEXT_DOMAIN), '', ['response' => 405]);
        }
        if (!$this->can_do()) {
            wp_die(esc_html__('Insufficient permissions.', static::TEXT_DOMAIN), '', ['response' => 403]);
        }
        $nonce = $_POST[$this->get_nounce()] ?? null;
        if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), $this->get_action())) {
            wp_die(esc_html__('Invalid nonce specified.', static::TEXT_DOMAIN), '', ['response' => 403]);
        }
        try {
            $url = $this->handle_post_action_internal();
        } catch (\Throwable $error) {
            error_log('Report delivery failed: ' . $error->getMessage());
            $url = add_query_arg([
                'page' => $this->get_slug(),
                'status' => __('Unable to deliver the report. Please try again.', static::TEXT_DOMAIN),
                'status_type' => 'error',
            ], admin_url('admin.php'));
        }
        if ($url !== '') {
            wp_safe_redirect($url);
            exit;
        }
    }

    final protected function handle_post_action_internal(): string
    {
        $view = $this->get_report_view();
        if (!is_string($view) || !isset($this->reports[$view])) {
            throw new Exception('Invalid report view.');
        }
        $this->report_dates = $this->get_report_dates();
        $report = $this->load_report($view);
        if ($_POST['report_action'] === 'csv') {
            $report->download_csv($this->report_dates[0], $this->report_dates[1]);
            return '';
        }
        $user = wp_get_current_user();
        if (!is_email($user->user_email)) {
            throw new Exception('Current user has no valid email address.');
        }
        $content = $report->get_email_content($this->report_dates[0], $this->report_dates[1]);
        if (!wp_mail($user->user_email, sanitize_text_field(html_entity_decode($report->get_report_name(), ENT_QUOTES, 'UTF-8')), $content, ['Content-Type: text/html; charset=UTF-8'])) {
            throw new Exception('Report email could not be sent.');
        }
        return add_query_arg(
            $this->get_report_query($view) + ['status' => __('Report emailed to you.', static::TEXT_DOMAIN), 'status_type' => 'success'],
            admin_url('admin.php')
        );
    }

    protected function get_report_query(string $view): array
    {
        $query = wp_unslash($_GET);
        foreach (['action', 'report_action', 'method', 'view_report', 'status', 'status_type', 'success', 'message', 'error', $this->get_nounce()] as $key) {
            unset($query[$key]);
        }
        $query['page'] = $this->get_slug();
        $query['view'] = $view;
        if (static::DATE_FILTERS) {
            [$query['start_date'], $query['end_date']] = $this->report_dates;
        }
        return $query;
    }

    protected function render_delivery_actions(string $view): void
    {
        $delivery_url = add_query_arg($this->get_report_query($view), admin_url('admin-post.php'));
        $refresh_url = add_query_arg($this->get_report_query($view), admin_url('admin.php'));
        $text_domain = static::TEXT_DOMAIN;
        include plugin_dir_path(__FILE__) . 'template/report-delivery-actions.php';
    }
}

