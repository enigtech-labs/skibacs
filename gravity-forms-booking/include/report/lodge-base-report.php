<?php
defined('ABSPATH') or exit;

use skibacs\lodge\core\GravityReport;

/**
 * LodgeBaseReport
 *
 * Base class for booking reports that read from the reservation journal database.
 * Handles multi-lodge querying, cancellation filtering, and shared field helpers.
 *
 * Subclasses implement extract_row_data() receiving an associative array with keys:
 *   id, lodge_id, type, arrival_date, departure_date, requester_id, entry_id,
 *   invitation_code, extra (parsed note object), party_members, phone, email,
 *   license_plate, sponsor, coupon_code, user_note
 */
abstract class LodgeBaseReport extends GravityReport
{
    /**
     * Read from the reservation journal instead of Gravity Forms entries.
     * Filters cancelled reservations and deduplicates journal rows (the DB query
     * returns one row per date due to the inventory JOIN).
     */
    public function get_data($start_date, $end_date): array
    {
        $this->start_date = $start_date;
        $this->end_date   = $end_date;

        $lodge_id = $this->meta['lodge_id'] ?? '';
        if (empty($lodge_id)) {
            return [];
        }

        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $journal = $inventory_manager->get_reservation_journal($lodge_id, $start_date, $end_date);

        if (empty($journal)) {
            return [];
        }

        // Collect IDs of cancelled reservations
        $cancelled_ids = [];
        foreach ($journal as $item) {
            if ($item->action === 'cancel') {
                $cancelled_ids[] = $item->target_id;
            }
        }

        // Deduplicate to unique active reservations
        $reservations = [];
        foreach ($journal as $row) {
            if ($row->action !== 'reserve' || in_array($row->id, $cancelled_ids)) {
                continue;
            }
            if (isset($reservations[$row->id])) {
                continue;
            }

            $extra         = !empty($row->note) ? json_decode($row->note) : null;
            $party_members = $this->parse_party_members($extra);

            $reservations[$row->id] = [
                'id'              => $row->id,
                'lodge_id'        => $row->lodge_id,
                'type'            => $row->type,
                'arrival_date'    => $row->arrival_date,
                'departure_date'  => $row->departure_date,
                'requester_id'    => $row->requester_id ?? '',
                'entry_id'        => $row->entry_id ?? '',
                'invitation_code' => $row->invitation_code ?? '',
                'extra'           => $extra,
                'party_members'   => $party_members,
                'phone'           => $extra->phone ?? '',
                'email'           => $extra->email ?? '',
                'license_plate'   => $extra->license_plate ?? '',
                'sponsor'         => $extra->sponsor ?? '',
                'coupon_code'     => $extra->coupon_code ?? '',
                'user_note'       => $extra->user_note ?? $extra->note ?? '',
                'created_at'      => $row->created_at ?? '',
            ];
        }

        $rows = [];
        $this->initialize_extraction();

        foreach ($reservations as $entry) {
            $entry_rows = $this->extract_row_data($entry);
            if (empty($entry_rows)) {
                continue;
            }
            foreach ($entry_rows as $row) {
                if ($row) {
                    $rows[] = $row;
                }
            }
        }

        return $this->process_rows($rows);
    }

    // ---- Helpers available to subclasses ----------------------------------------

    /**
     * Returns true if the entry's arrival_date falls within the report date range.
     */
    protected function in_date_range(array $entry): bool
    {
        $arrival = $entry['arrival_date'] ?? '';
        return $arrival !== ''
            && $arrival >= $this->start_date
            && $arrival <= $this->end_date;
    }

    protected function format_party(array $party_members): string
    {
        return implode(', ', array_map(function ($m) {
            $name       = $m['name'] ?? '';
            $type       = $m['child_or_adult'] ?? '';
            $membership = $m['membership'] ?? '';
            return "$name ($type $membership)";
        }, $party_members));
    }

    /**
     * Extract party members from the decoded note object.
     * Handles both current format (partyMembers) and legacy (partyMember or party string).
     */
    protected function parse_party_members(?object $note): array
    {
        if (!$note) {
            return [];
        }
        $members = $note->partyMembers ?? $note->partyMember ?? null;
        if (!empty($members)) {
            return array_map(function ($m) { return (array) $m; }, (array) $members);
        }
        if (!empty($note->party) && is_string($note->party)) {
            return $this->decompose_party($note->party);
        }
        return [];
    }

    private function decompose_party(string $party): array
    {
        return array_values(array_filter(array_map(function ($member) {
            $parts = explode('(', $member, 2);
            if (count($parts) < 2) {
                return null;
            }
            $name = trim($parts[0]);
            $rest = trim($parts[1], " \n\r\t\v\x00)");
            $bits = explode(' ', $rest, 2);
            return [
                'name'           => $name,
                'child_or_adult' => $bits[0] ?? '',
                'membership'     => $bits[1] ?? '',
            ];
        }, explode(', ', $party))));
    }
}
