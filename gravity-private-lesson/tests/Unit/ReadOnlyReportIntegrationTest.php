<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\LessonReportBase;
use skibacs\coaching\LessonCatalog;
use skibacs\coaching\ReportAdmin;
use skibacs\coaching\core\BaseReport;
use skibacs\coaching\core\ReadOnlyReportAdminAbstract;

require_once PL_PLUGIN_DIR . 'include/admin-report.php';

class TableFixtureReport extends LessonReportBase
{
    public static $rows = [];

    protected function extract_row_data(array $entry): array
    {
        return [];
    }

    public function get_data($start_date, $end_date): array
    {
        return self::$rows;
    }
}

class ReadOnlyReportIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_GET = [];
        $_POST = [];
        \GFAPI::reset();
        $GLOBALS['private_report_allowed'] = true;
        $GLOBALS['private_report_mail'] = [];
        TableFixtureReport::$rows = [(object) ['name' => '<script>alert(1)</script>', 'value' => '=1+1']];
        Functions\stubs([
            'add_action' => null,
            'plugin_dir_path' => function ($file) { return dirname($file) . '/'; },
            'admin_url' => function ($path) { return 'https://example.test/wp-admin/' . $path; },
            'add_query_arg' => function ($args, $url) { return $url . '?' . http_build_query($args); },
            'current_user_can' => function () { return $GLOBALS['private_report_allowed']; },
            'wp_die' => function ($message, $title = '', $args = []) {
                throw new \RuntimeException($message, $args['response'] ?? 0);
            },
            'wp_unslash' => function ($value) { return $value; },
            'wp_verify_nonce' => function ($nonce) { return $nonce === 'valid'; },
            'wp_get_current_user' => function () { return (object) ['user_email' => 'admin@example.test']; },
            'is_email' => function ($email) { return filter_var($email, FILTER_VALIDATE_EMAIL) !== false; },
            'wp_mail' => function (...$args) { $GLOBALS['private_report_mail'][] = $args; return true; },
            '__' => function ($text) { return $text; },
            'esc_html' => function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); },
            'esc_attr' => function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); },
            'esc_url' => function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); },
            'esc_html__' => function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); },
            'wp_json_encode' => function ($value) { return json_encode($value); },
        ]);
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        LessonCatalog::reset();
        parent::tearDown();
    }

    public function test_registry_and_legacy_links_select_all_eight_reports(): void
    {
        $session = (object) ['abbr' => 'pl', 'plugin_dir' => PL_PLUGIN_DIR];
        $page = new ReportAdmin($session, 'pl-lesson-admin');
        $this->assertInstanceOf(ReadOnlyReportAdminAbstract::class, $page);

        $select = new \ReflectionMethod($page, 'get_report_view');
        $select->setAccessible(true);
        $load = new \ReflectionMethod($page, 'load_report');
        $load->setAccessible(true);
        $registry = require PL_PLUGIN_DIR . 'include/report/metadata.php';
        $this->assertCount(8, $registry);
        $this->assertSame('lesson_summary_report', $select->invoke($page));

        foreach ($registry as $key => $entry) {
            $_GET = ['view_report' => $key];
            $this->assertSame($key, $select->invoke($page));
            $report = $load->invoke($page, $key);
            $this->assertInstanceOf(BaseReport::class, $report);
            $this->assertInstanceOf($entry['class'], $report);
        }

        $_GET = ['view_report' => 'lesson_summary_report', 'view' => 'log_report'];
        $this->assertSame('log_report', $select->invoke($page));
        $_GET = ['view_report' => ['invalid']];
        $this->assertIsArray($select->invoke($page));
    }

    public function test_report_theme_is_loaded_after_core_only_on_the_report_page(): void
    {
        $styles = [];
        Functions\stubs([
            'plugin_dir_url' => function () { return 'https://example.test/scoped/'; },
            'wp_enqueue_style' => function (...$args) use (&$styles) { $styles[] = $args; },
        ]);
        $page = new ReportAdmin((object) ['abbr' => 'pl', 'plugin_dir' => PL_PLUGIN_DIR], 'parent');
        $page->enqueue_scripts('unrelated-page');
        $this->assertSame([], $styles);

        $page->enqueue_scripts('parent_page_pl-report');
        $this->assertCount(2, $styles);
        $this->assertSame('pl-report-style', $styles[0][0]);
        $this->assertSame(hash_file('sha256', PL_PLUGIN_DIR . 'build/scoped/asset/css/report-admin.css'), $styles[0][3]);
        $this->assertSame('pl-report-theme', $styles[1][0]);
        $this->assertSame(PL_PLUGIN_URL . 'asset/css/report-admin-private.css', $styles[1][1]);
        $this->assertSame(['pl-report-style'], $styles[1][2]);
    }

    public function test_filter_scripts_are_loaded_only_for_their_reports(): void
    {
        $scripts = [];
        Functions\stubs([
            'plugin_dir_url' => function () { return 'https://example.test/scoped/'; },
            'wp_enqueue_style' => null,
            'wp_enqueue_script' => function (...$args) use (&$scripts) { $scripts[] = $args; },
        ]);
        $page = new ReportAdmin((object) ['abbr' => 'pl', 'plugin_dir' => PL_PLUGIN_DIR], 'parent');
        $page->enqueue_scripts('parent_page_pl-report');
        $this->assertSame([], $scripts);

        $_GET = ['view_report' => 'signup_report'];
        $page->enqueue_scripts('unrelated-page');
        $this->assertSame([], $scripts);
        $page->enqueue_scripts('parent_page_pl-report');
        $this->assertCount(2, $scripts);
        $this->assertSame('pl-signup-report-filter', $scripts[0][0]);
        $this->assertSame(PL_PLUGIN_URL . 'asset/js/signup-report-filter.js', $scripts[0][1]);
        $this->assertSame('1.0.2', $scripts[0][3]);
        $this->assertTrue($scripts[0][4]);
        $this->assertSame('pl-time-slot-filter', $scripts[1][0]);
        $this->assertSame(['pl-signup-report-filter'], $scripts[1][2]);

        $_GET = ['view' => 'class_report', 'view_report' => 'signup_report'];
        $page->enqueue_scripts('parent_page_pl-report');
        $this->assertCount(4, $scripts);
        $this->assertSame('pl-class-report-filters', $scripts[2][0]);
        $this->assertSame(PL_PLUGIN_URL . 'asset/js/class-report-filters.js', $scripts[2][1]);
        $this->assertTrue($scripts[2][4]);
        $this->assertSame(['pl-class-report-filters'], $scripts[3][2]);

        foreach (['ability_summary_report', 'age_summary_report'] as $view) {
            $scripts = [];
            $_GET = ['view' => $view];
            $page->enqueue_scripts('parent_page_pl-report');
            $this->assertCount(1, $scripts);
            $this->assertSame('pl-time-slot-filter', $scripts[0][0]);
            $this->assertSame([], $scripts[0][2]);
        }
    }

    public function test_report_slot_metadata_uses_catalog_without_changing_delivery(): void
    {
        Functions\stubs([
            'get_option' => function () {
                return [
                    ['slug' => 'ski', 'select' => 'priv_ski', 'label' => 'Same', 'time_slot' => 'Saturday Afternoon'],
                    ['slug' => 'sb', 'select' => 'priv_sb', 'label' => 'Same', 'time_slot' => 'Sunday Morning'],
                ];
            },
        ]);
        LessonCatalog::reset();
        TableFixtureReport::$rows = [
            (object) ['lesson_select' => 'priv_ski', 'lesson_label' => 'Same'],
            (object) ['lesson_select' => 'priv_sb', 'lesson_label' => 'Same'],
            (object) ['lesson_select' => 'priv_ski', 'lesson_label' => 'Unknown'],
        ];
        $report = new TableFixtureReport((object) [], [
            'title' => 'Fixture', 'slug' => 'pl-report', 'report_key' => 'class_report',
        ]);
        ob_start();
        $report->render(null, null);
        $html = ob_get_clean();
        $this->assertStringContainsString('data-slots="[&quot;Saturday Afternoon&quot;,&quot;Sunday Morning&quot;,&quot;&quot;]"', $html);
        $this->assertStringNotContainsString('time_slot', $report->get_csv_content(null, null));
    }

    public function test_lesson_table_and_delivery_escape_values_without_legacy_actions(): void
    {
        $report = new TableFixtureReport((object) [], [
            'title' => 'Fixture',
            'slug' => 'pl-report',
            'report_key' => 'fixture',
        ]);
        ob_start();
        $report->render(null, null);
        $html = ob_get_clean();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('exportTableToCSV', $html);
        $this->assertStringNotContainsString('method=export', $html);
        $this->assertStringContainsString("'=1+1", $report->get_csv_content(null, null));
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $report->get_email_content(null, null));

        TableFixtureReport::$rows = [];
        ob_start();
        $report->render(null, null);
        $this->assertStringContainsString('No data available.', ob_get_clean());
    }

    public function test_direct_access_and_delivery_reject_invalid_requests(): void
    {
        $page = new ReportAdmin((object) ['abbr' => 'pl', 'plugin_dir' => PL_PLUGIN_DIR], 'parent');
        $GLOBALS['private_report_allowed'] = false;
        try {
            $page->render_page();
            $this->fail('Denied direct access must fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame(403, $error->getCode());
        }

        foreach ([
            [['report_action' => 'invalid'], true, 405],
            [['report_action' => 'email', 'pl-report_nonce' => 'valid'], false, 403],
            [['report_action' => 'email', 'pl-report_nonce' => 'invalid'], true, 403],
        ] as [$post, $allowed, $status]) {
            $_POST = $post;
            $GLOBALS['private_report_allowed'] = $allowed;
            try {
                $page->handle_post_action();
                $this->fail('Invalid delivery must fail.');
            } catch (\RuntimeException $error) {
                $this->assertSame($status, $error->getCode());
            }
        }
    }

    public function test_email_ignores_client_recipient_and_body(): void
    {
        $session = (object) ['abbr' => 'pl', 'plugin_dir' => PL_PLUGIN_DIR, 'form_id' => 43];
        $page = new ReportAdmin($session, 'parent');
        $_GET = ['view' => 'lesson_summary_report'];
        $_POST = [
            'report_action' => 'email',
            'recipient' => 'other@example.test',
            'body' => 'untrusted client body',
        ];
        $send = new \ReflectionMethod($page, 'handle_post_action_internal');
        $send->setAccessible(true);
        $send->invoke($page);
        $this->assertCount(1, $GLOBALS['private_report_mail']);
        [$recipient, $subject, $body] = $GLOBALS['private_report_mail'][0];
        $this->assertSame('admin@example.test', $recipient);
        $this->assertSame('Registration Summary Report', $subject);
        $this->assertStringNotContainsString('untrusted client body', $body);
        $this->assertStringContainsString('<table', $body);
    }
}
