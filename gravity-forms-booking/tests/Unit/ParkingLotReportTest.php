<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;

require_once dirname(__DIR__, 2) . '/build/scoped/report-abstract.php';
require_once dirname(__DIR__, 2) . '/include/report/lodge-base-report.php';
require_once dirname(__DIR__, 2) . '/include/report/parking-lot.php';

class ParkingLotReportTest extends TestCase
{
    private $old_wpdb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->old_wpdb = $GLOBALS['wpdb'] ?? null;
        \GFAPI::reset();
        \GFAPI::$next_entry = ['status' => 'active', 'payment_status' => 'Paid'];
        Functions\when('plugin_dir_path')->justReturn('/');
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('get_userdata')->justReturn(false);
        Functions\when('get_user_by')->justReturn(false);
        Functions\when('esc_html')->alias('htmlspecialchars');
        Functions\when('esc_attr')->alias('htmlspecialchars');
        Functions\when('wp_die')->alias(static function ($message) {
            throw new \RuntimeException($message);
        });
    }

    protected function tearDown(): void
    {
        $GLOBALS['wpdb'] = $this->old_wpdb;
        \GFAPI::reset();
        parent::tearDown();
    }

    private function report(array $records): \ParkingLotReport
    {
        $GLOBALS['wpdb'] = new class($records) {
            public $last_error = '';
            public $sql = '';
            public $args = [];
            private $records;

            public function __construct(array $records)
            {
                $this->records = $records;
            }

            public function prepare($sql, $args)
            {
                $this->sql = $sql;
                $this->args = $args;
                return $sql;
            }

            public function get_results($sql, $output)
            {
                return $this->records;
            }
        };
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        $session = new class {
            public function get_lodge_room_inventory_manager()
            {
                return new class {
                    public function get_reservation_journal_table()
                    {
                        return 'wp_lrim_reservation_journal';
                    }
                };
            }
        };
        return new \ParkingLotReport($session, [
            'report_key' => 'parking_lot',
            'title' => 'Parking Lot Report',
            'slug' => 'parking_lot',
            'lodge_id' => '99,100',
        ]);
    }

    private function record(int $id, string $name, string $phone, string $plate): array
    {
        return [
            'id' => $id,
            'lodge_id' => 99,
            'arrival_date' => '2030-01-04',
            'departure_date' => '2030-01-06',
            'requester_id' => "$name (user$id)",
            'entry_id' => $id,
            'note' => json_encode(['phone' => $phone, 'license_plate' => $plate]),
        ];
    }

    private function html(\ParkingLotReport $report): string
    {
        ob_start();
        try {
            $report->render('2030-01-06', '2030-01-07');
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function download(string $html, string $type): string
    {
        $this->assertSame(1, preg_match('#data:' . preg_quote($type, '#') . '[^,"]*;base64,([A-Za-z0-9+/=]+)#', $html, $m));
        return base64_decode($m[1]);
    }

    public function test_report_is_registered(): void
    {
        $reports = require dirname(__DIR__, 2) . '/include/report/metadata.php';

        $this->assertSame(\ParkingLotReport::class, $reports['parking_lot']['class']);
        $this->assertFileExists(dirname(__DIR__, 2) . '/include/report/' . $reports['parking_lot']['file']);
    }

    public function test_query_includes_departure_day_and_excludes_cancellations(): void
    {
        $this->report([])->get_data('2030-01-06', '2030-01-07');

        $this->assertSame([99, 100, '2030-01-07', '2030-01-06'], $GLOBALS['wpdb']->args);
        $this->assertStringContainsString('r.departure_date >= %s', $GLOBALS['wpdb']->sql);
        $this->assertStringContainsString('NOT EXISTS', $GLOBALS['wpdb']->sql);
        $this->assertStringContainsString("c.action = 'cancel' AND c.target_id = r.id", $GLOBALS['wpdb']->sql);
    }

    public function test_multiple_and_duplicate_plates_give_one_row_per_vehicle(): void
    {
        $rows = $this->report([
            $this->record(1, 'Jane Sample', '(206) 555-0100', 'abc-123, XYZ 9'),
            $this->record(2, 'Jane Sample', '206-555-0100', 'ABC123'),
        ])->get_data('2030-01-06', '2030-01-07');

        $this->assertSame(['ABC-123', 'XYZ 9'], array_column($rows, 'License Plate'));
        $this->assertSame(['2065550100', '2065550100'], array_column($rows, 'Cell Number'));
        $this->assertSame('Jane', $rows[0]['First Name']);
        $this->assertSame('Sample', $rows[0]['Last Name']);
    }

    public function test_csv_holds_complete_rows_only(): void
    {
        $html = $this->html($this->report([
            $this->record(1, 'Jane Sample', '206-555-0100', 'ABC123'),
            $this->record(2, 'John Sample', 'unknown', 'NOPHONE'),
        ]));

        $this->assertSame(
            "\xEF\xBB\xBF\"First Name\",\"Last Name\",\"Cell Number\",\"License Plate\"\nJane,Sample,2065550100,ABC123\n",
            $this->download($html, 'text/csv')
        );
        $this->assertStringContainsString('NOPHONE', $html);
        $this->assertStringContainsString('Missing or invalid name/phone', $html);
    }

    public function test_excel_file_is_a_readable_workbook(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('The zip extension is not installed.');
        }
        $html = $this->html($this->report([$this->record(1, 'Jane Sample', '206-555-0100', 'ABC123')]));
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            file_put_contents($file, $this->download($html, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($file, \ZipArchive::CHECKCONS));
            $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
        } finally {
            unlink($file);
        }

        $this->assertCount(2, $sheet->sheetData->row);
        $this->assertSame('2065550100', (string) $sheet->sheetData->row[1]->c[2]->is->t);
    }

    public function test_page_escapes_reservation_text(): void
    {
        $html = $this->html($this->report([
            $this->record(1, 'Jane Sample', '<b>phone</b>', '<script>alert(1)</script>'),
        ]));

        $this->assertStringNotContainsStringIgnoringCase('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<b>phone</b>', $html);
    }

    public function test_access_requires_administrator_capability(): void
    {
        Functions\when('current_user_can')->justReturn(false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not authorized');
        $this->report([])->get_data('2030-01-06', '2030-01-07');
    }

    public function test_invalid_date_range_is_refused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('valid start date');
        $this->report([])->get_data('2030-01-07', '2030-01-06');
    }
}
