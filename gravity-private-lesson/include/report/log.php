<?php
namespace skibacs\coaching;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

use \Exception;
use skibacs\coaching\core\ReadOnlyTableReport;


class LogReport extends ReadOnlyTableReport {

    protected const NAME = 'Log';

    public function get_data($start_date, $end_date): array {

        // If either start_date or end_date is null/empty,
        // default to: start = 1 year ago, end = tomorrow (America/Los_Angeles)
        if (empty($start_date) || empty($end_date)) {
            $tz   = new \DateTimeZone('America/Los_Angeles');
            $now  = new \DateTime('now', $tz);

            $end  = clone $now;
            $end->modify('+1 day');

            $start = clone $now;
            $start->modify('-1 year');

            // Use date-only strings since get_general_journal normalizes to Y-m-d anyway
            $start_date = $start->format('Y-m-d');
            $end_date   = $end->format('Y-m-d');
        }
        error_log("LogReport::get_data() called with start_date={$start_date}, end_date={$end_date}");

        $db = $this->session->get_database_manager();
        $journal = $db->get_general_journal($start_date, $end_date);

        if (empty($journal)) {
            throw new \Exception("No log data found from {$this->start_date} to {$this->end_date}.");
        }

        // Sort & format
        usort($journal, fn($a, $b) => $b->id - $a->id);
        $tz = new \DateTimeZone('America/Los_Angeles');
        foreach ($journal as $item) {
            $created_at = new \DateTime($item->created_at, new \DateTimeZone('UTC'));
            $created_at->setTimezone($tz);
            $item->created_at = $created_at->format('Y-m-d H:i:s');
        }

        return $journal;
    }
}