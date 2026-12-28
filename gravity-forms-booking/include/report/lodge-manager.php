<?php
defined('ABSPATH') or exit;

use skibacs\lodge\core\GravityReport;

/**
 * LodgeManagerReport
 *
 * One row per active booking whose arrival_date falls within the report range.
 * Groups by party and shows a visual stay bar relative to the report window.
 */
class LodgeManagerReport extends LodgeBaseReport
{
    protected function extract_row_data(array $entry): array
    {
        if (!$this->in_date_range($entry)) {
            return [];
        }

        $arrival_date   = $entry['arrival_date'] ?? '';
        $departure_date = $entry['departure_date'] ?? '';

        $arrival_ts   = strtotime($arrival_date);
        $departure_ts = strtotime($departure_date);
        $start_ts     = strtotime($this->start_date);
        $end_ts       = strtotime($this->end_date);

        $nights    = (int) (($departure_ts - $arrival_ts) / 86400);
        $vis_start = max($arrival_ts, $start_ts);
        $vis_end   = min($departure_ts, $end_ts);

        $days_before = (int) (($vis_start - $start_ts) / 86400);
        $stay_days   = (int) (($vis_end - $vis_start)  / 86400);
        $days_after  = (int) (($end_ts - $vis_end)     / 86400);

        $stay = str_repeat('⬜', $days_before)
              . str_repeat('🛏️', $stay_days)
              . str_repeat('⬜', $days_after);

        $party_members = $entry['party_members'];

        return [(object) [
            'arrival_date'   => $arrival_date,
            'stay'           => $stay,
            'departure_date' => $departure_date,
            'nights'         => $nights,
            'room_type'      => $entry['type'] ?? '',
            'phone'          => $entry['phone'] ?? '',
            'party_size'     => count($party_members),
            'party'          => $this->format_party($party_members),
            'license_plate'  => $entry['license_plate'] ?? '',
            'sponsor'        => $entry['sponsor'] ?? '',
            'note'           => $entry['user_note'] ?? '',
        ]];
    }

    protected function process_rows(array $rows): array
    {
        usort($rows, function ($a, $b) {
            return strcmp($a->arrival_date, $b->arrival_date);
        });
        return $rows;
    }
}
