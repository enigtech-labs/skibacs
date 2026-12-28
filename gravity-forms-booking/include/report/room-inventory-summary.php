<?php
defined('ABSPATH') or exit;

use skibacs\lodge\core\BaseReport;

/**
 * RoomInventorySummaryReport
 *
 * DB-backed inventory summary — reads from the inventory manager, not GF entries.
 * Supports comma-separated lodge IDs via meta['lodge_id'].
 */
class RoomInventorySummaryReport extends BaseReport
{
    public function get_data($start_date, $end_date): array
    {
        $this->start_date = $start_date;
        $this->end_date   = $end_date;

        $lodge_id          = $this->meta['lodge_id'] ?? '';
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $data              = $inventory_manager->get_inventory($lodge_id, $start_date, $end_date);

        if (empty($data)) {
            return [];
        }

        usort($data, function ($a, $b) {
            return strcmp($a->date, $b->date)
                ?: strcmp($a->invitation_code, $b->invitation_code)
                ?: strcmp($a->type, $b->type);
        });

        return array_map(function ($item) {
            return (object) [
                'id'              => $item->id,
                'lodge_id'        => $item->lodge_id,
                'date'            => $item->date,
                'invitation_code' => $item->invitation_code,
                'type'            => $item->type,
                'room_capacity'   => $item->room_capacity,
                'number_of_rooms' => $item->number_of_rooms,
                'available_rooms' => $item->available_rooms,
                'created_at'      => $item->created_at,
            ];
        }, $data);
    }
}
