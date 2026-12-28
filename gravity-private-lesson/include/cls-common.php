<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

use GFAPI;
use skibacs\coaching\core\FieldMetaCollection;
use skibacs\coaching\core\FieldMeta;

/**
 * LessonInventoryCalculator
 *
 * Private-lesson entries are household-level. Valid new entries have one
 * selected lesson among four server-validated selects on page 1:
 *   - priv_ski   (single-day private ski)
 *   - priv_sb    (single-day private snowboard)
 *   - multi_ski  (multi-day private ski)
 *   - multi_sb   (multi-day private snowboard)
 *
 * Each active non-waitlist entry consumes one registration slot per populated
 * historical lesson selection, independently of student count.
 *
 * NOTE: lesson capacity limits are sourced from the LessonCatalog
 * (build/env/lesson-catalog.json + the pl_lesson_catalog WP option).
 * `calculate_remaining_capacity()` joins entry counts to per-slug limits.
 */
class LessonInventoryCalculator
{
    private const LESSON_SELECTS = ['priv_ski', 'priv_sb', 'multi_ski', 'multi_sb'];
    private $session;
    private $form_id;

    public function __construct($session)
    {
        $this->session = $session;
        $this->form_id = $session->form_id;
    }

    /**
     * Count registration slots per selected lesson for a single entry.
     *
     * Returns an array keyed by "{select_short_name}::{lesson label}" so the
     * caller can distinguish (e.g.) "priv_ski::Adult Half-Day Ski Lesson"
     * from a same-named multi-day lesson.
     */
    public function count_people_by_section(array $entry, FieldMetaCollection $fc): array
    {
        $counts = [];

        foreach (self::LESSON_SELECTS as $sn) {
            $field = $fc->by_short_name($sn);
            if (!$field) {
                continue;
            }
            $fid = (string) $field->field_id;
            if ($fid === '' || $fid === '0') {
                continue;
            }

            $raw = trim((string) rgar($entry, $fid));
            if ($raw === '') {
                continue;
            }

            // Choice values may be "Label|price"; we only care about the label.
            $label = trim(explode('|', $raw, 2)[0]);
            if ($label === '' || $this->is_waitlist($label)) {
                continue;
            }

            $key = $sn . '::' . $label;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    public function calculate_lesson_inventory(FieldMetaCollection $fc): array
    {
        $totals = [];
        $criteria = ['status' => 'active'];
        $paging = ['offset' => 0, 'page_size' => 200];

        do {
            $entries = GFAPI::get_entries($this->form_id, $criteria, [], $paging);
            foreach ($entries as $entry) {
                $counts = $this->count_people_by_section($entry, $fc);
                foreach ($counts as $lesson => $qty) {
                    $totals[$lesson] = ($totals[$lesson] ?? 0) + $qty;
                }
            }
            $paging['offset'] += $paging['page_size'];
        } while (!empty($entries) && count($entries) === $paging['page_size']);

        return $totals;
    }

    /**
     * Returns inventory rows enriched with limits from the lesson catalog.
     * Rows whose label cannot be matched to a catalog slug get limit 'N/A'
     * (and remaining 'N/A') so the caller can still display usage.
     */
    public function calculate_remaining_capacity(FieldMetaCollection $fc): array
    {
        $used_counts = $this->calculate_lesson_inventory($fc);
        $catalog = LessonCatalog::get_instance();
        $results = [];

        foreach ($used_counts as $key => $used) {
            [$select, $label] = array_pad(explode('::', $key, 2), 2, '');
            $entry = $catalog->find_by_label($select, $label);
            if ($entry === null) {
                $results[$key] = [
                    'lesson'    => $label,
                    'select'    => $select,
                    'slug'      => null,
                    'limit'     => 'N/A',
                    'used'      => (int) $used,
                    'remaining' => 'N/A',
                ];
                continue;
            }
            $limit = (int) $entry['limit'];
            $results[$key] = [
                'lesson'    => $label,
                'select'    => $select,
                'slug'      => $entry['slug'],
                'limit'     => $limit,
                'used'      => (int) $used,
                'remaining' => max(0, $limit - (int) $used),
            ];
        }

        return $results;
    }

    /**
     * Convenience: total used count for one (select, label) pair, optionally
     * excluding a given entry id (for self-edit scenarios).
     */
    public function used_for_label(string $select_sn, string $label, FieldMetaCollection $fc, $exclude_entry_id = null): int
    {
        $select_field = $fc->by_short_name($select_sn);
        if (!$select_field) {
            return 0;
        }
        $select_fid = (string) $select_field->field_id;
        if ($select_fid === '') {
            return 0;
        }

        $needle = trim($label);
        if ($needle === '' || $this->is_waitlist($needle)) {
            return 0;
        }
        $used = 0;
        $criteria = ['status' => 'active'];
        $paging = ['offset' => 0, 'page_size' => 200];

        do {
            $entries = GFAPI::get_entries($this->form_id, $criteria, [], $paging);
            foreach ($entries as $entry) {
                if ($exclude_entry_id !== null && (string) ($entry['id'] ?? '') === (string) $exclude_entry_id) {
                    continue;
                }
                $raw = trim((string) rgar($entry, $select_fid));
                if ($raw === '') {
                    continue;
                }
                $row_label = trim(explode('|', $raw, 2)[0]);
                if ($row_label !== $needle || $this->is_waitlist($row_label)) {
                    continue;
                }
                $used++;
            }
            $paging['offset'] += $paging['page_size'];
        } while (!empty($entries) && count($entries) === $paging['page_size']);

        return $used;
    }

    private function is_waitlist(string $label): bool
    {
        return stripos($label, 'waitlist') !== false;
    }
}
