<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

use skibacs\coaching\core\EntryManagementAdmin;

/**
 * RegistrationManagementAdmin
 *
 * Lists Gravity Forms entries for the private-lesson registration form
 * with view/delete capabilities. Editing is disabled — corrections go
 * through the native Gravity Forms entry UI.
 *
 * The list view exposes a synthetic "Lesson" column that picks the one
 * populated household-level select (priv_ski / priv_sb / multi_ski /
 * multi_sb) and displays its label.
 */
class RegistrationManagementAdmin extends EntryManagementAdmin
{
    protected const SLUG = PL_ABBR . '-registration';
    public const TITLE = 'Registrations';

    private const LESSON_SELECTS = ['priv_ski', 'priv_sb', 'multi_ski', 'multi_sb'];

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
            'pl-entry-management',
            PL_PLUGIN_URL . 'asset/css/lesson-settings-card.css',
            [],
            '1.0.41'
        );
    }

    /**
     * Render the synthetic 'lesson' column and the meta-style 'date_created'
     * column. All other columns fall through to the parent.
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

        if ($fname === 'discipline') {
            $fid = $fid_map[$fname] ?? null;
            $val = $fid ? rgar($entry, $fid) : '';
            echo esc_html((string) $val);
            return;
        }

        // priv_ski / priv_sb / multi_ski / multi_sb in view mode: strip
        // the "|price" suffix that GF stores for product-priced choices.
        if (in_array($fname, self::LESSON_SELECTS, true)) {
            $fid = $fid_map[$fname] ?? null;
            $val = $fid ? (string) rgar($entry, $fid) : '';
            echo esc_html(trim(explode('|', $val, 2)[0]));
            return;
        }

        parent::render_field_value($fname, $field, $entry, $fid_map);
    }

    /**
     * Inject Gravity Forms entry notes (the per-entry admin notes
     * stored in the gf_entry_note table) into the entry array under
     * the synthetic 'notes' key so entry-view.php can render them
     * through the standard field loop.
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
     * Returns the populated lesson label, prefixed with its select tag for
     * disambiguation. Empty string if nothing is selected.
     */
    private function resolve_lesson_for_entry(array $entry): string
    {
        $fc = $this->session->fields;
        foreach (self::LESSON_SELECTS as $sn) {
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
            return "[{$sn}] {$label}";
        }
        return '';
    }
}
