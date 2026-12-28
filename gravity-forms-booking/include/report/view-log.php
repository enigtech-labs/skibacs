<?php
defined('ABSPATH') or exit;

use skibacs\lodge\core\BaseReport;

/**
 * ViewLogReport
 *
 * DB-backed activity log — reads from the general journal via inventory manager.
 * Timestamps are converted from UTC to America/Los_Angeles for display.
 */
class ViewLogReport extends BaseReport
{
    public function get_data($start_date, $end_date): array
    {
        $this->start_date = $start_date;
        $this->end_date   = $end_date;

        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $data              = $inventory_manager->get_general_journal($start_date, $end_date);

        if (empty($data)) {
            return [];
        }

        usort($data, function ($a, $b) { return $b->id - $a->id; });

        $tz = new DateTimeZone('America/Los_Angeles');
        return array_map(function ($item) use ($tz) {
            $dt = new DateTime($item->created_at, new DateTimeZone('UTC'));
            $dt->setTimezone($tz);
            $item->created_at = $dt->format('Y-m-d H:i:s');
            return $item;
        }, $data);
    }
}
