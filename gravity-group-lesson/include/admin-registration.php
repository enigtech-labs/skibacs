<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) {
    exit;
}

use skibacs\core\EntryManagementAdmin;

/**
 * RegistrationManagementAdmin
 *
 * Lists Gravity Forms entries for the group-lesson registration form
 * with view/delete capabilities. Editing is disabled — corrections go
 * through the native Gravity Forms entry UI.
 *
 * The list view exposes a synthetic "Lesson" column that aggregates
 * the populated lesson selects across all students in the entry.
 */
class RegistrationManagementAdmin extends EntryManagementAdmin
{
    protected const SLUG = LR_ABBR . '-registration';
    public const TITLE = 'Registrations';

    private const LESSON_SELECTS = ['adult_group_lesson', 'youth_group_lesson', 'jetsters_group_lesson'];

    protected function get_config_key(): string
    {
        return 'registration';
    }

    protected function is_edit_enabled(): bool
    {
        return false;
    }

    protected function get_search_placeholder(): string
    {
        return 'Search by name or lesson…';
    }

    protected function enqueue_scripts_internal($hook)
    {
        wp_enqueue_style(
            'lr-entry-management',
            LR_PLUGIN_URL . 'asset/css/lesson-settings-card.css',
            [],
            '1.0.41'
        );
    }

    /**
     * Render the synthetic 'lesson' column, meta-style 'date_created',
     * and product-select columns (strip |price suffix).
     */
    protected function render_field_value(string $fname, array $field, array $entry, array $fid_map): void
    {
        if ($fname === 'lesson') {
            echo esc_html($this->resolve_lesson_for_entry($entry));
            return;
        }

        if ($fname === 'date_created') {
            $raw = (string) ($entry['date_created'] ?? '');
            if ($raw === '') {
                return;
            }
            $ts = strtotime($raw);
            echo esc_html($ts ? date_i18n('Y-m-d H:i', $ts) : $raw);
            return;
        }

        // Lesson product selects (base + indexed): strip "|price" suffix
        if (preg_match('/^(adult|youth|jetsters)_group_lesson(?:_\d+)?$/', $fname)) {
            $fid = $fid_map[$fname] ?? null;
            $val = $fid ? (string) rgar($entry, $fid) : '';
            echo esc_html(trim(explode('|', $val, 2)[0]));
            return;
        }

        parent::render_field_value($fname, $field, $entry, $fid_map);
    }

    /**
     * Inject Gravity Forms entry notes into the entry array under
     * the synthetic 'notes' key.
     */
    protected function extend_entry(array $entry): array
    {
        $entry_id = (int) ($entry['id'] ?? 0);
        if ($entry_id <= 0 || !class_exists('GFFormsModel')) {
            return $entry;
        }

        $notes = \GFFormsModel::get_lead_notes($entry_id);
        if (empty($notes)) {
            return $entry;
        }

        $lines = [];
        foreach ($notes as $n) {
            $when = !empty($n->date_created) ? date_i18n('Y-m-d H:i', strtotime($n->date_created)) : '';
            $who  = (string) ($n->user_name ?? '');
            $body = trim((string) ($n->value ?? ''));
            $head = trim($when . ($who !== '' ? " — {$who}" : ''));
            $lines[] = ($head !== '' ? "[{$head}] " : '') . $body;
        }
        $entry['notes'] = implode("\n", $lines);
        return $entry;
    }

    /**
     * Aggregate lesson selections across all students in the entry.
     * Returns a summary like "[adult] Skiing - Sat AM, [youth] Skiing - Fri PM"
     * or just one label if all students share the same lesson.
     */
    private function resolve_lesson_for_entry(array $entry): string
    {
        $fc = $this->session->fields;
        $lessons = [];

        for ($i = 1; $i <= 6; $i++) {
            foreach (self::LESSON_SELECTS as $base) {
                $sn = $this->session->get_indexed_short_name($i, $base);
                if (!$fc->has($sn)) {
                    continue;
                }
                $fid = (string) $fc->fid($sn);
                $raw = trim((string) rgar($entry, $fid));
                if ($raw === '') {
                    continue;
                }
                $label = trim(explode('|', $raw, 2)[0]);
                if ($label === '') {
                    continue;
                }
                // Determine group prefix from the base name
                $group = explode('_', $base, 2)[0]; // adult, youth, or jetsters
                $lessons[] = "[{$group}] {$label}";
            }
        }

        if (empty($lessons)) {
            return '';
        }

        // Dedupe identical entries
        $lessons = array_unique($lessons);
        return implode(', ', $lessons);
    }
}
