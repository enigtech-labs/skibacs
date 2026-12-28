<?php
defined('ABSPATH') or exit;

use skibacs\lodge\core\GravityReport;

/**
 * ForestServiceReport
 *
 * Counts unique members and non-members per night within the report range.
 * Each active booking is expanded across its nightly stay dates (clamped to range).
 * Names are deduplicated per date to avoid double-counting shared parties.
 */
class ForestServiceReport extends LodgeBaseReport
{
    protected function extract_row_data(array $entry): array
    {
        $arrival_date   = $entry['arrival_date'] ?? '';
        $departure_date = $entry['departure_date'] ?? '';

        if (empty($arrival_date) || empty($departure_date)) {
            return [];
        }

        $arrival_ts   = strtotime($arrival_date);
        $departure_ts = strtotime($departure_date);
        $start_ts     = strtotime($this->start_date);
        $end_ts       = strtotime($this->end_date);

        $range_start = max($arrival_ts, $start_ts);
        $range_end   = min($departure_ts, $end_ts);

        if ($range_start >= $range_end) {
            return [];
        }

        $party_members = $entry['party_members'];

        $rows = [];
        for ($ts = $range_start; $ts < $range_end; $ts += 86400) {
            $rows[] = (object) [
                'date'          => date('Y-m-d', $ts),
                'party_members' => $party_members,
            ];
        }

        return $rows;
    }

    protected function process_rows(array $rows): array
    {
        $by_date = [];

        foreach ($rows as $row) {
            $date = $row->date;
            if (!isset($by_date[$date])) {
                $by_date[$date] = ['date' => $date, 'member' => 0, 'non_member' => 0, '_seen' => []];
            }
            foreach ($row->party_members as $m) {
                $name = trim(strtolower($m['name'] ?? ''));
                if (!$name || isset($by_date[$date]['_seen'][$name])) {
                    continue;
                }
                $by_date[$date]['_seen'][$name] = true;
                $membership = strtolower($m['membership'] ?? '');
                if ($membership === 'member') {
                    $by_date[$date]['member']++;
                } elseif ($membership === 'non-member') {
                    $by_date[$date]['non_member']++;
                }
            }
        }

        ksort($by_date);

        return array_values(array_map(function ($d) {
            return (object) [
                'date'       => $d['date'],
                'member'     => $d['member'],
                'non_member' => $d['non_member'],
            ];
        }, $by_date));
    }
}
