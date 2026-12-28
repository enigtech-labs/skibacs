<?php
// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\lodge\core\CardSettingAbstract;

/**
 * RoomSpecSetting
 * Handles saving, exporting, importing, and reverting room specifications.
 */
class RoomSpecSetting extends CardSettingAbstract
{
    private const BACKUP_TRANSIENT_KEY = SLB_ABBR . '_roomspec_backup';
    private const BACKUP_TTL = 3600; // 1 hour

    protected function save_room_spec(array $form_data): string
    {
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $config = $this->session->get_config();

        $winter_lodge_id = (int) $config['winter_booking']['lodge_id'];
        $summer_lodge_id = (int) $config['summer_booking']['lodge_id'];

        // Save winter room specs
        $winter_specs = $this->parse_specs($form_data, 'winter');
        if (!$inventory_manager->save_room_specifications($winter_lodge_id, $winter_specs)) {
            throw new \Exception('Failed to save winter room specifications.');
        }

        // Save summer room specs
        $summer_specs = $this->parse_specs($form_data, 'summer');
        if (!$inventory_manager->save_room_specifications($summer_lodge_id, $summer_specs)) {
            throw new \Exception('Failed to save summer room specifications.');
        }

        return 'Room specifications have been updated successfully.';
    }

    protected function export_room_spec(array $form_data): string
    {
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $config = $this->session->get_config();

        $winter_lodge_id = (int) $config['winter_booking']['lodge_id'];
        $summer_lodge_id = (int) $config['summer_booking']['lodge_id'];

        $winter_specs = $inventory_manager->get_room_specifications($winter_lodge_id);
        $summer_specs = $inventory_manager->get_room_specifications($summer_lodge_id);

        $filename = 'room-spec-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['lodge_id', 'type', 'room_capacity', 'number_of_rooms', 'note']);

        foreach ($winter_specs as $spec) {
            fputcsv($output, [$winter_lodge_id, $spec->type, $spec->room_capacity, $spec->number_of_rooms, $spec->note]);
        }
        foreach ($summer_specs as $spec) {
            fputcsv($output, [$summer_lodge_id, $spec->type, $spec->room_capacity, $spec->number_of_rooms, $spec->note]);
        }

        fclose($output);
        exit;
    }

    protected function import_room_spec(array $form_data): string
    {
        if (!isset($_FILES['roomspec_csv']) || $_FILES['roomspec_csv']['error'] !== UPLOAD_ERR_OK) {
            throw new \Exception('Please select a CSV file to import.');
        }

        $csv_content = file_get_contents($_FILES['roomspec_csv']['tmp_name']);
        $rows = array_map('str_getcsv', explode("\n", $csv_content));
        $rows = array_filter($rows, fn($r) => count($r) > 1 || (count($r) === 1 && trim($r[0]) !== ''));

        if (count($rows) < 2) {
            throw new \Exception('CSV file is empty or has no data rows.');
        }

        // Validate headers
        $headers = array_map('trim', array_shift($rows));
        $required = ['lodge_id', 'type', 'room_capacity', 'number_of_rooms', 'note'];
        $missing = array_diff($required, $headers);
        if (!empty($missing)) {
            throw new \Exception('CSV is missing required columns: ' . implode(', ', $missing));
        }

        // Parse and validate rows
        $config = $this->session->get_config();
        $winter_lodge_id = (int) $config['winter_booking']['lodge_id'];
        $summer_lodge_id = (int) $config['summer_booking']['lodge_id'];
        $valid_lodge_ids = [$winter_lodge_id, $summer_lodge_id];

        $parsed = ['winter' => [], 'summer' => []];
        $line = 1;
        foreach ($rows as $row) {
            $line++;
            if (count($row) !== count($headers)) continue;
            $data = array_combine($headers, array_map('trim', $row));

            $lodge_id = (int) $data['lodge_id'];
            if (!in_array($lodge_id, $valid_lodge_ids)) {
                throw new \Exception("Line $line: Invalid lodge_id '$lodge_id'. Expected $winter_lodge_id (winter) or $summer_lodge_id (summer).");
            }

            $type = sanitize_text_field($data['type']);
            if (empty($type)) {
                throw new \Exception("Line $line: Room type cannot be empty.");
            }

            $capacity = (int) $data['room_capacity'];
            if ($capacity < 1) {
                throw new \Exception("Line $line: Room capacity must be at least 1.");
            }

            $num_rooms = (int) $data['number_of_rooms'];
            if ($num_rooms < 0) {
                throw new \Exception("Line $line: Number of rooms cannot be negative.");
            }

            $spec = [
                'type'            => $type,
                'room_capacity'   => $capacity,
                'number_of_rooms' => $num_rooms,
                'note'            => $data['note'] ?? '',
            ];

            self::validate_note($spec['note'], "Line $line");

            $season = ($lodge_id === $winter_lodge_id) ? 'winter' : 'summer';
            $parsed[$season][] = $spec;
        }

        if (empty($parsed['winter']) && empty($parsed['summer'])) {
            throw new \Exception('CSV contains no valid room specification rows.');
        }

        // Backup current specs before replacement
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $backup = [
            'winter' => $inventory_manager->get_room_specifications($winter_lodge_id),
            'summer' => $inventory_manager->get_room_specifications($summer_lodge_id),
            'winter_lodge_id' => $winter_lodge_id,
            'summer_lodge_id' => $summer_lodge_id,
        ];
        set_transient(self::BACKUP_TRANSIENT_KEY, $backup, self::BACKUP_TTL);

        // Replace specs
        if (!empty($parsed['winter'])) {
            if (!$inventory_manager->save_room_specifications($winter_lodge_id, $parsed['winter'])) {
                throw new \Exception('Failed to save imported winter room specifications.');
            }
        }
        if (!empty($parsed['summer'])) {
            if (!$inventory_manager->save_room_specifications($summer_lodge_id, $parsed['summer'])) {
                throw new \Exception('Failed to save imported summer room specifications.');
            }
        }

        $count = count($parsed['winter']) + count($parsed['summer']);
        return "Imported $count room specifications successfully. Please verify the result — you have 1 hour to revert if something went wrong.";
    }

    protected function revert_room_spec(array $form_data): string
    {
        $backup = get_transient(self::BACKUP_TRANSIENT_KEY);
        if (!$backup) {
            throw new \Exception('No backup available. The 1-hour revert window may have expired.');
        }

        $inventory_manager = $this->session->get_lodge_room_inventory_manager();

        $winter_lodge_id = (int) $backup['winter_lodge_id'];
        $summer_lodge_id = (int) $backup['summer_lodge_id'];

        // Convert backup objects back to arrays
        $winter_specs = array_map(fn($s) => [
            'type'            => $s->type,
            'room_capacity'   => (int) $s->room_capacity,
            'number_of_rooms' => (int) $s->number_of_rooms,
            'note'            => $s->note ?? '',
        ], $backup['winter']);

        $summer_specs = array_map(fn($s) => [
            'type'            => $s->type,
            'room_capacity'   => (int) $s->room_capacity,
            'number_of_rooms' => (int) $s->number_of_rooms,
            'note'            => $s->note ?? '',
        ], $backup['summer']);

        if (!$inventory_manager->save_room_specifications($winter_lodge_id, $winter_specs)) {
            throw new \Exception('Failed to revert winter room specifications.');
        }
        if (!$inventory_manager->save_room_specifications($summer_lodge_id, $summer_specs)) {
            throw new \Exception('Failed to revert summer room specifications.');
        }

        delete_transient(self::BACKUP_TRANSIENT_KEY);
        return 'Room specifications have been reverted to the previous state.';
    }

    public static function has_backup(): bool
    {
        return get_transient(self::BACKUP_TRANSIENT_KEY) !== false;
    }

    /**
     * Validate that a note is valid JSON with required 'alias' and 'rank' attributes.
     */
    private static function validate_note(string $note, string $context): void
    {
        if ($note === '') {
            throw new \Exception("$context: Note cannot be empty. It must be JSON with 'alias' and 'rank' attributes.");
        }

        $decoded = json_decode($note, true);
        if ($decoded === null) {
            throw new \Exception("$context: Note is not valid JSON.");
        }

        if (!array_key_exists('alias', $decoded)) {
            throw new \Exception("$context: Note JSON is missing the 'alias' attribute.");
        }

        if (!array_key_exists('rank', $decoded)) {
            throw new \Exception("$context: Note JSON is missing the 'rank' attribute.");
        }
    }

    /**
     * Parse room spec rows from form data for a given season prefix.
     * Reads alias and rank as separate fields and merges them into the original note JSON.
     */
    private function parse_specs(array $form_data, string $prefix): array
    {
        $types           = $form_data["{$prefix}_type"]            ?? [];
        $capacities      = $form_data["{$prefix}_capacity"]        ?? [];
        $number_of_rooms = $form_data["{$prefix}_number_of_rooms"] ?? [];
        $aliases         = $form_data["{$prefix}_alias"]           ?? [];
        $ranks           = $form_data["{$prefix}_rank"]            ?? [];
        $note_originals  = $form_data["{$prefix}_note_original"]   ?? [];

        $specs = [];
        $count = count($types);
        for ($i = 0; $i < $count; $i++) {
            $type = sanitize_text_field(trim($types[$i] ?? ''));
            if ($type === '') continue;

            $alias = trim($aliases[$i] ?? '');
            $rank  = trim($ranks[$i] ?? '');

            if ($alias === '') {
                throw new \Exception(ucfirst($prefix) . " row " . ($i + 1) . ": Alias cannot be empty.");
            }
            if ($rank === '' || !is_numeric($rank)) {
                throw new \Exception(ucfirst($prefix) . " row " . ($i + 1) . ": Rank must be a number.");
            }

            // Merge alias/rank into original note JSON, preserving other fields
            $original = json_decode($note_originals[$i] ?? '{}', true);
            if (!is_array($original)) {
                $original = [];
            }
            $original['alias'] = $alias;
            $original['rank']  = (int) $rank;
            $note = json_encode($original, JSON_UNESCAPED_UNICODE);

            $specs[] = [
                'type'            => $type,
                'room_capacity'   => (int) ($capacities[$i] ?? 0),
                'number_of_rooms' => (int) ($number_of_rooms[$i] ?? 0),
                'note'            => $note,
            ];
        }

        return $specs;
    }
}
