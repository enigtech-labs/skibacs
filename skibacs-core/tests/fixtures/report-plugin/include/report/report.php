<?php

namespace CoreReportTest;

final class FixtureReport extends \core\BaseReport
{
    public function get_data($start_date, $end_date): array
    {
        $GLOBALS['report_test_data_calls'] = ($GLOBALS['report_test_data_calls'] ?? 0) + 1;
        return ['meta' => $this->meta, 'dates' => [$start_date, $end_date]];
    }

    public function get_delivery_rows($start_date, $end_date): iterable
    {
        $GLOBALS['report_test_delivery_dates'][] = [$start_date, $end_date];
        yield from $GLOBALS['report_test_rows'] ?? [['Name' => '<Name>'], ['Name' => '=1+2']];
    }

    public function download_csv($start_date, $end_date): void
    {
        $GLOBALS['report_test_csv'] = $this->get_csv_content($start_date, $end_date);
    }

    public function render($start_date, $end_date): void
    {
        if (!empty($GLOBALS['report_test_throw'])) {
            throw new \Exception('Private report error');
        }

        echo '<pre>' . json_encode($this->get_data($start_date, $end_date)) . '</pre>';
    }

    public function export_csv($start_date, $end_date): void
    {
        echo 'csv-export';
    }
}

final class FixtureTableReport extends \core\ReadOnlyTableReport
{
    public function get_data($start_date, $end_date): array
    {
        return $GLOBALS['report_test_rows'] ?? [];
    }

    public function collect_pages(callable $fetch): array
    {
        return iterator_to_array($this->get_paginated_rows($fetch), false);
    }
}
