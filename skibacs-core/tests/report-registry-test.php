<?php

define('ABSPATH', __DIR__ . '/fixtures/');
define('WP_DEBUG', false);

function add_action(...$args): void { $GLOBALS['report_test_hooks'][] = $args; }
function current_user_can($capability): bool { return $GLOBALS['report_test_allowed'] ?? true; }
function plugin_dir_path($file): string { return dirname($file) . '/'; }
function plugin_dir_url($file): string { return 'https://example.test/scoped-core/'; }
function wp_enqueue_style(...$args): void { $GLOBALS['report_test_styles'][$args[0]] = $args; }
function wp_nonce_field($action, $name): void { echo '<input type="hidden" name="' . esc_attr($name) . '" value="valid">'; }
function wp_verify_nonce($nonce, $action): bool { return $nonce === 'valid'; }
function wp_get_current_user() { return (object) ['user_email' => 'admin@example.test']; }
function is_email($email): bool { return filter_var($email, FILTER_VALIDATE_EMAIL) !== false; }
function wp_mail(...$args): bool { $GLOBALS['report_test_mail'][] = $args; return $GLOBALS['report_test_mail_success'] ?? true; }
function wp_safe_redirect($url): void { throw new RuntimeException($url); }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function __($text, $domain = ''): string { return $text; }
function esc_html($text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text): string { return esc_html($text); }
function esc_url($text): string { return esc_html($text); }
function esc_html__($text, $domain = ''): string { return esc_html($text); }
function admin_url($path): string { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg(array $args, string $url): string
{
    return $url . '?' . http_build_query($args);
}
function wp_unslash($value) { return $value; }
function sanitize_text_field($value): string { return trim((string) $value); }
function wp_die($message, $title = '', $args = []): void
{
    throw new RuntimeException($message, $args['response'] ?? 0);
}

require_once dirname(__DIR__) . '/php/wordpress/admin-abstract.php';
require_once dirname(__DIR__) . '/php/wordpress/report-abstract.php';

class RegistryPage extends \core\ReadOnlyReportAdminAbstract
{
    protected const DEFAULT_REPORT = 'first';

    public function replace_registry(array $reports): void
    {
        $this->reports = $reports;
    }
}

final class DatedRegistryPage extends RegistryPage
{
    protected const DATE_FILTERS = true;
    protected $default_start_date = '2026-01-01';
    protected $default_end_date = '2026-02-01';
}

function expect($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function output(callable $render): string
{
    ob_start();
    try {
        $render();
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function rendered_data(string $html): array
{
    preg_match('/<pre>(.*?)<\/pre>/', $html, $matches);
    return json_decode($matches[1] ?? '', true) ?? [];
}

$session = (object) [
    'abbr' => 'test',
    'plugin_dir' => __DIR__ . '/fixtures/report-plugin/',
];
$page = new RegistryPage($session, 'parent', 'page-slug');
$page->enqueue_scripts('parent_page_page-slug');
expect(
    $GLOBALS['report_test_styles']['page-slug-style'][1] === 'https://example.test/scoped-core/asset/css/report-admin.css',
    'Report controls must load their shared Core stylesheet.'
);
$GLOBALS['report_test_styles'] = [];
$page->enqueue_scripts('unrelated-page');
expect($GLOBALS['report_test_styles'] === [], 'Report styles must not load on unrelated admin pages.');
expect(!class_exists(\CoreReportTest\FixtureReport::class, false), 'Reports must be loaded lazily.');
$_GET = ['method' => 'export', 'start_date' => ['invalid'], 'end_date' => 'invalid'];
$html = output([$page, 'render_page']);
$data = rendered_data($html);
expect($data['dates'] === [null, null], 'Read-only reports must not require dates or dispatch exports.');
expect($data['meta']['report_key'] === 'first', 'Default selection must use the registry key.');
expect($data['meta']['slug'] === 'page-slug', 'Page context must override metadata slug.');
expect($data['meta']['views'] === ['first' => 'First report', 'second' => 'Second report'], 'Navigation must use registry keys.');
expect(substr_count($html, '<h1>Report</h1>') === 1, 'Core must render the page heading once.');
expect(substr_count($html, '<nav class="nav-tab-wrapper"') === 1, 'Core must render the report tabs once.');
expect(strpos($html, 'page=page-slug&amp;view=first') !== false, 'Tab links must target the owning admin page.');
expect(preg_match('/class="nav-tab nav-tab-active"\s+aria-current="page">First report<\/a>/', $html) === 1, 'The default report tab must be active.');
expect(substr_count($html, 'aria-current="page"') === 1, 'Only the current report tab may be active.');
expect(strpos($html, '</nav>') < strpos($html, '<pre>'), 'Tabs must precede the report body.');
expect(strpos($html, 'value="csv"') !== false && strpos($html, 'value="email"') !== false, 'Every registry page must inherit CSV and email delivery controls.');
expect(strpos($html, 'name="page-slug_nonce"') !== false, 'Delivery actions must carry the page-specific nonce.');
expect(
    preg_match('/<div class="core-report-header"><h1>.*?<\/h1>\s*<form.*?<\/form>\s*<\/div><nav/s', $html) === 1,
    'Delivery actions must share the report heading row above the navigation.'
);
foreach (['csv', 'email'] as $action) {
    preg_match('/<button[^>]*value="' . $action . '"[^>]*>(.*?)<\/button>/s', $html, $button);
    expect(
        strpos($button[0] ?? '', 'title="') !== false && strpos($button[0] ?? '', 'aria-label="') !== false,
        'Each delivery button must have a hover hint and an accessible name.'
    );
    expect(
        preg_match('/^\s*<span aria-hidden="true">[^<]+<\/span>\s*$/', $button[1] ?? '') === 1,
        'Delivery buttons must show only their decorative icons.'
    );
}
expect(preg_match('/<button type="button"[^>]*onclick="window\.print\(\)"[^>]*aria-label="Print report"[^>]*>\s*<span aria-hidden="true">&#128424;&#65039;<\/span>\s*<\/button>/', $html) === 1, 'The header must provide an accessible emoji print button without submitting the form.');
expect(preg_match('/<a class="button" href="[^"]*page=page-slug&amp;view=first[^"]*"[^>]*aria-label="Refresh report"[^>]*>\s*<span aria-hidden="true">&#128260;<\/span>\s*<\/a>/', $html) === 1, 'The header must provide an accessible emoji refresh link for the selected report.');

$_GET = ['view' => 'second', 'status' => '<saved>', 'status_type' => 'info'];
$html = output([$page, 'render_page']);
expect(rendered_data($html)['meta']['report_key'] === 'second', 'Explicit report selection must work.');
expect(strpos($html, '&lt;saved&gt;') !== false, 'The shared status/escaping lifecycle must be preserved.');
expect(substr_count($html, '<div class="wrap">') === 1, 'The shared wrapper must be rendered once.');
expect(preg_match('/class="nav-tab nav-tab-active"\s+aria-current="page">Second report<\/a>/', $html) === 1, 'Explicit selection must activate the selected tab.');
foreach (['unknown', '../report.php', ['first']] as $view) {
    $_GET = ['view' => $view];
    $html = output([$page, 'render_page']);
    expect(strpos($html, 'Invalid report view.') !== false, 'Invalid report selection must be rejected.');
    expect(strpos($html, '<pre>') === false, 'Invalid selection must not render a report.');
}

$GLOBALS['report_test_allowed'] = false;
try {
    $page->render_page();
    throw new RuntimeException('Denied reports must return 403.');
} catch (RuntimeException $error) {
    expect($error->getCode() === 403, 'Denied reports must return 403.');
}
$GLOBALS['report_test_allowed'] = true;
$_POST = ['email' => '1', 'upload_transaction' => '1', 'display_first' => '1'];
foreach ([true, false] as $allowed) {
    $GLOBALS['report_test_allowed'] = $allowed;
    try {
        $page->handle_post_action();
        throw new RuntimeException('Read-only POST must return 405.');
    } catch (RuntimeException $error) {
        expect($error->getCode() === 405, 'Read-only POST must return 405, including unauthenticated hooks.');
    }
}
$GLOBALS['report_test_allowed'] = true;

$_GET = [];
$GLOBALS['report_test_throw'] = true;
$html = output([$page, 'render_page']);
expect(strpos($html, 'An unexpected error occurred.') !== false, 'Report exceptions must use shared error handling.');
expect(strpos($html, 'Private report error') === false, 'Production errors must not expose internal details.');
expect(strpos($html, '<div class="wrap">') === false, 'Partial report output must be discarded on failure.');
unset($GLOBALS['report_test_throw']);

$registry = require $session->plugin_dir . 'include/report/metadata.php';
$table_registry = $registry;
$table_registry['first']['class'] = \CoreReportTest\FixtureTableReport::class;
$page->replace_registry($table_registry);
$_GET = ['view' => 'first'];
$html = output([$page, 'render_page']);
expect(substr_count($html, 'aria-label="Print report"') === 1 && substr_count($html, 'aria-label="Refresh report"') === 1, 'Registry tables must render one set of actions in the header.');
expect(strpos($html, 'aria-label="Print report"') < strpos($html, '</nav>') && strpos($html, 'aria-label="Refresh report"') < strpos($html, '</nav>'), 'Registry table actions must precede navigation.');
$page->replace_registry($registry);
$_GET = [];
$page->replace_registry(['first' => $registry['first']]);
$html = output([$page, 'render_page']);
expect(substr_count($html, 'class="nav-tab nav-tab-active"') === 1, 'A single-report registry must still show its active tab.');
expect(strpos($html, 'Second report</a>') === false, 'Tabs must reflect the current registry only.');

$escaped = $registry;
$escaped['first']['title'] = '<img src=x onerror=alert(1)>';
$page->replace_registry($escaped);
$html = output([$page, 'render_page']);
expect(strpos($html, '&lt;img src=x onerror=alert(1)&gt;</a>') !== false, 'Tab labels must be HTML-escaped.');
expect(strpos(substr($html, 0, strpos($html, '</nav>')), '<img ') === false, 'Tab metadata must not inject markup.');

foreach ([
    ['first' => 'invalid'],
    ['first' => ['title' => 'Missing class/file']],
    ['first' => ['title' => 'Wrong base', 'class' => stdClass::class, 'file' => 'report.php']],
    ['first' => ['title' => 'Missing file', 'class' => \CoreReportTest\FixtureReport::class, 'file' => 'missing.php']],
    $registry + ['broken' => []],
] as $invalid) {
    $page->replace_registry($invalid);
    $html = output([$page, 'render_page']);
    expect(strpos($html, 'An unexpected error occurred.') !== false, 'Invalid registry entries must fail through shared error handling.');
    expect(strpos($html, '<pre>') === false, 'Invalid registries must not render a report.');
}

// The original dispatcher must retain date-based rendering and export behavior.
$_SERVER['QUERY_STRING'] = 'view_report=first&start_date=2026-01-01&end_date=2026-02-01';
$legacy = new \core\ReportAdminAbstract($session, 'parent', 'legacy-page');
$data = rendered_data(output([$legacy, 'render_page']));
expect($data['dates'] === ['2026-01-01', '2026-02-01'], 'Legacy date-based rendering must remain unchanged.');
expect($data['meta']['slug'] === 'legacy-page', 'Legacy page context must remain unchanged.');
$_SERVER['QUERY_STRING'] .= '&method=export';
$legacy = new \core\ReportAdminAbstract($session, 'parent', 'legacy-page');
expect(strpos(output([$legacy, 'render_page']), 'csv-export') !== false, 'Legacy CSV dispatch must remain available.');

$dated = new DatedRegistryPage($session, 'parent', 'dated-page');
$_GET = [];
$html = output([$dated, 'render_page']);
expect(rendered_data($html)['dates'] === ['2026-01-01', '2026-02-01'], 'Opt-in date filters must apply the page defaults.');
expect(strpos($html, 'name="start_date" value="2026-01-01"') !== false, 'The shared date form must show the selected dates.');
expect(strpos($html, 'view=second&amp;start_date=2026-01-01&amp;end_date=2026-02-01') !== false, 'Tab navigation must retain validated date filters.');
expect(preg_match('/<a class="button" href="[^"]*start_date=2026-01-01&amp;end_date=2026-02-01[^"]*"[^>]*aria-label="Refresh report"/', $html) === 1, 'Refresh must retain validated date filters.');
foreach ([
    ['start_date' => ['bad']],
    ['start_date' => '2026-02-30'],
    ['start_date' => 'invalid'],
    ['start_date' => '2026-02-01', 'end_date' => '2026-01-01'],
    ['start_date' => '2026-02-01', 'end_date' => '2026-02-01'],
] as $invalid_dates) {
    $_GET = $invalid_dates;
    $before = $GLOBALS['report_test_data_calls'];
    expect(strpos(output([$dated, 'render_page']), 'An unexpected error occurred.') !== false, 'Invalid dates must be rejected.');
    expect($GLOBALS['report_test_data_calls'] === $before, 'Invalid dates must not query report data.');
}

$GLOBALS['report_test_rows'] = [
    ['Name' => '<script>alert(1)</script>', 'Extra' => ['nested' => '<value>']],
    (object) ['Name' => "\t=1+2", 'Later' => 'last'],
];
$table = new \CoreReportTest\FixtureTableReport($session, ['title' => '<Report>', 'slug' => 'table-page', 'report_key' => 'table']);
$pagination = new ReflectionMethod(\core\BaseReport::class, 'render_pagination');
$pagination->setAccessible(true);
$html = output(static function () use ($pagination, $table): void {
    $pagination->invoke($table, '<filtered records>', 2, 3, 'https://example.test/?channel=sms&paged=1', 'https://example.test/?channel=sms&paged=3');
});
expect(strpos($html, 'class="core-report-pagination"') !== false && strpos($html, 'Page 2 of 3') !== false, 'Core must own the complete pagination footer.');
expect(strpos($html, '&lt;filtered records&gt;') !== false && strpos($html, '&amp;paged=3') !== false, 'Shared pagination must escape summaries and filter-preserving URLs.');
expect(substr_count($html, 'title="Previous page"') === 1 && substr_count($html, 'title="Next page"') === 1, 'Shared pagination controls must include their hover hints.');
expect(substr_count($html, '<a class="button"') === 2 && substr_count($html, '<span aria-hidden="true">') === 2, 'Available directions must render accessible emoji links.');
$html = output(static function () use ($pagination, $table): void {
    $pagination->invoke($table, '0 records', 1, 1, null, null);
});
expect(substr_count($html, '<button type="button" class="button" disabled') === 2 && strpos($html, '<a ') === false, 'Unavailable pagination directions must use disabled buttons.');
expect($table->collect_pages(static function (int $page): array {
    return ['rows' => [['ID' => $page]], 'total' => 2, 'total_pages' => 2, 'page' => $page];
}) === [['ID' => 1], ['ID' => 2]], 'Delivery must collect every page, not just the displayed page.');
foreach ([true, false] as $changed) {
    try {
        $table->collect_pages(static function (int $page) use ($changed): array {
            return ['rows' => $page === 1 ? [['ID' => 1]] : [], 'total' => $changed && $page === 2 ? 1 : 2, 'total_pages' => 2, 'page' => $page];
        });
        throw new RuntimeException('Partial report delivery must fail.');
    } catch (Exception $error) {
        expect(strpos($error->getMessage(), $changed ? 'changed' : 'Incomplete') !== false, 'Changing or incomplete pagination must fail instead of silently truncating delivery.');
    }
}
$html = output(static function () use ($table): void { $table->render(null, null); });
expect(strpos($html, '&lt;Report&gt;') !== false && strpos($html, '&lt;script&gt;') !== false, 'The shared viewer must escape titles and values.');
expect(strpos($html, 'Later</th>') !== false && strpos($html, '<details>') !== false, 'The shared viewer must support union headers, array/object rows and Extra details.');
expect(substr_count($html, 'aria-label="Print report"') === 1 && substr_count($html, 'aria-label="Refresh report"') === 1, 'Standalone tables must retain print and refresh controls.');
$table = new \CoreReportTest\FixtureTableReport($session, ['title' => 'Report', 'slug' => 'table-page', 'report_key' => 'table', 'actions_in_header' => true]);
$html = output(static function () use ($table): void { $table->render(null, null); });
expect(strpos($html, 'aria-label="Print report"') === false && strpos($html, 'aria-label="Refresh report"') === false, 'Table controls must not be duplicated when the registry header owns them.');
$csv = $table->get_csv_content(null, null);
expect(substr($csv, 0, 3) === "\xEF\xBB\xBF", 'CSV must retain its UTF-8 BOM.');
expect(strpos($csv, "'\t=1+2") !== false, 'CSV must neutralize spreadsheet formulas, including leading whitespace.');

// Titles and dates of a dated report come from settings and the request.
$named = new class($session, ['title' => '<i>T & C</i>']) extends \core\BaseReport {
    public function get_data($start_date, $end_date): array { return []; }
    public function set_dates($start, $end): void { $this->start_date = $start; $this->end_date = $end; }
};
expect($named->get_report_name() === '&lt;i&gt;T &amp; C&lt;/i&gt;', 'A report title must be escaped.');
$named->set_dates('<b>', '2026-02-01');
expect($named->get_report_name() === '<strong>&lt;i&gt;T &amp; C&lt;/i&gt;</strong> (&lt;b&gt; - 2026-02-01)', 'Report dates must be escaped.');
$email = $table->get_email_content('2026-01-01', '2026-02-01');
expect(strpos($email, '2026-01-01 - 2026-02-01') !== false && strpos($email, '&lt;script&gt;') !== false, 'Email must contain server-generated, escaped report data and dates.');
expect(strpos($email, '<script>') === false && strpos($email, '<form') === false && strpos($email, 'onclick=') === false, 'Email must not contain executable markup or page controls.');
$GLOBALS['report_test_rows'] = [];
expect(strpos($table->get_email_content(null, null), 'No data available.') !== false, 'Empty reports must have a useful shared view.');
unset($GLOBALS['report_test_rows']);

$page->replace_registry($registry);
$_GET = ['view' => 'first', 'filter' => 'matching', 'paged' => '2'];
foreach ([
    ['report_action' => 'csv'],
    ['report_action' => 'email', 'page-slug_nonce' => ['bad']],
    ['report_action' => 'email', 'page-slug_nonce' => 'bad'],
] as $invalid_post) {
    $_POST = $invalid_post;
    try {
        $page->handle_post_action();
        throw new RuntimeException('Invalid delivery nonce must be rejected.');
    } catch (RuntimeException $error) {
        expect($error->getCode() === 403, 'Missing, malformed and invalid nonces must return 403.');
    }
}
$_POST = ['report_action' => 'csv', 'page-slug_nonce' => 'valid'];
$GLOBALS['report_test_allowed'] = false;
try {
    $page->handle_post_action();
    throw new RuntimeException('Denied delivery must return 403.');
} catch (RuntimeException $error) {
    expect($error->getCode() === 403, 'Delivery must check the page capability.');
}
$GLOBALS['report_test_allowed'] = true;
$page->handle_post_action();
expect(strpos($GLOBALS['report_test_csv'], "'=1+2") !== false, 'The CSV endpoint must dispatch the selected report through its safe delivery API.');

$_POST = ['report_action' => 'email', 'page-slug_nonce' => 'valid', 'email_recipient' => 'other@example.test', 'email_content' => '<script>forged</script>'];
try {
    $page->handle_post_action();
    throw new RuntimeException('Email must redirect after sending.');
} catch (RuntimeException $redirect) {
    expect(strpos($redirect->getMessage(), 'filter=matching') !== false && strpos($redirect->getMessage(), 'status_type=success') !== false, 'Email success must retain filters and return a status.');
}
expect($GLOBALS['report_test_mail'][0][0] === 'admin@example.test', 'Email recipients must come from the authenticated user, not the request.');
expect(strpos($GLOBALS['report_test_mail'][0][2], '&lt;Name&gt;') !== false && strpos($GLOBALS['report_test_mail'][0][2], 'forged') === false, 'Email content must be rebuilt from the selected report, not client HTML.');
$GLOBALS['report_test_mail_success'] = false;
try {
    $page->handle_post_action();
    throw new RuntimeException('Failed email must redirect with an error.');
} catch (RuntimeException $redirect) {
    expect(strpos($redirect->getMessage(), 'status_type=error') !== false, 'Mail failures must not report success.');
}

echo "Report registry tests passed.\n";
