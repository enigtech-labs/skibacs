<?php
defined('ABSPATH') or exit;

use skibacs\lodge\core\GravityReport;

/**
 * ReservationDetailReport
 *
 * One row per active booking whose arrival_date falls within the report range.
 * Reads from the reservation journal database.
 */
class ReservationDetailReport extends LodgeBaseReport
{
    protected function extract_row_data(array $entry): array
    {
        if (!$this->in_date_range($entry)) {
            return [];
        }

        return [(object) [
            'arrival_date'    => $entry['arrival_date'] ?? '',
            'departure_date'  => $entry['departure_date'] ?? '',
            'invitation_code' => $entry['invitation_code'] ?? '',
            'room_type'       => $entry['type'] ?? '',
            'phone'           => $entry['phone'] ?? '',
            'email'           => $entry['email'] ?? '',
            'requester_id'    => $entry['requester_id'] ?? '',
            'coupon_code'     => $entry['coupon_code'] ?? '',
            'license_plate'   => $entry['license_plate'] ?? '',
            'sponsor'         => $entry['sponsor'] ?? '',
            'party'           => $this->format_party($entry['party_members']),
            'note'            => $entry['user_note'] ?? '',
            'created_at'      => $entry['created_at'] ?? '',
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
