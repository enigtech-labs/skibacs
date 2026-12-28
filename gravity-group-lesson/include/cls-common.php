<?php
namespace skibacs\lesson;

if (!defined('ABSPATH')) {
    exit;
}

use GFAPI;
use skibacs\core\FieldMetaCollection;
use skibacs\core\FieldMeta;

class LessonInventoryCalculator
{
    private $session;
    private $form_id;

    public function __construct($session)
    {
        $this->session = $session;
        $this->form_id = $session->form_id;
    }

    public function count_people_by_section(array $entry, FieldMetaCollection $fc): array
    {
        $counts = [];

        // --- Group fields by page_name
        $pages = [];
        foreach ($fc->all() as $sn => $field) {
            $page = $field->page_name ?: 'page0';
            if (!isset($pages[$page])) {
                $pages[$page] = [];
            }
            $pages[$page][$sn] = $field;
        }

        foreach ($pages as $page_name => $fields) {
            $override_val = '';
            $adult_f = $youth_f = $jet_f = null;

            foreach ($fields as $sn => $f) {
                $fid = (string) $f->field_id;
                if ($fid === '' || $fid === '0') {
                    continue;
                }

                if (preg_match('/^group_lesson_admin_override(?:_\d+)?$/i', $sn)) {
                    $override_val = trim(rgar($entry, $fid));
                } elseif (preg_match('/^adult_group_lesson(?:_\d+)?$/i', $sn)) {
                    $adult_f = $f;
                } elseif (preg_match('/^youth_group_lesson(?:_\d+)?$/i', $sn)) {
                    $youth_f = $f;
                } elseif (preg_match('/^jetsters_group_lesson(?:_\d+)?$/i', $sn)) {
                    $jet_f = $f;
                }
            }

            // ------------------------------------------------------------
            // Special case: Withdrawal override (no group prefix required)
            // ------------------------------------------------------------
            if ($override_val !== '') {
                $parts = explode('|', $override_val, 2);
                $override_lesson = trim($parts[0] ?? '');

                if ($override_lesson === LR_WITHDRAWAL) {
                    // Determine qty from any group field on this page; default to 1
                    $qty = 1;

                    foreach ([$adult_f, $youth_f, $jet_f] as $gf) {
                        if (!$gf) {
                            continue;
                        }
                        $fid = (string) $gf->field_id;
                        if ($fid === '' || $fid === '0') {
                            continue;
                        }
                        $qty_key = "input_{$fid}.3";
                        if (isset($entry[$qty_key]) && $entry[$qty_key] !== '') {
                            $qty = (int) $entry[$qty_key];
                            break;
                        }
                    }

                    $counts['withdrawal'] = ($counts['withdrawal'] ?? 0) + $qty;

                    // IMPORTANT: do not count the normal lesson fields for this page
                    continue;
                }
            }

            // Determine which group the override targets (if any)
            $override_target = null;
            if ($override_val !== '') {
                if (stripos($override_val, 'adult -') === 0) {
                    $override_target = 'adult';
                } elseif (stripos($override_val, 'youth -') === 0) {
                    $override_target = 'youth';
                } elseif (stripos($override_val, 'jetsters -') === 0) {
                    $override_target = 'jetsters';
                }
            }

            // Adult
            if ($adult_f) {
                $this->add_count_from_field(
                    $counts,
                    $entry,
                    $adult_f,
                    'adult',
                    $override_target === 'adult' ? $override_val : null
                );
            }

            // Youth
            if ($youth_f) {
                $this->add_count_from_field(
                    $counts,
                    $entry,
                    $youth_f,
                    'youth',
                    $override_target === 'youth' ? $override_val : null
                );
            }

            // Jetsters
            if ($jet_f) {
                $this->add_count_from_field(
                    $counts,
                    $entry,
                    $jet_f,
                    'jetsters',
                    $override_target === 'jetsters' ? $override_val : null
                );
            }
        }

        return $counts;
    }


    /**
     * Only admin override can produce LR_WITHDRAWAL.
     * lesson_group is don't care -> use dedicated bucket "withdrawal".
     */
    private function add_count_from_field(array &$counts, array $entry, FieldMeta $field, string $prefix, ?string $override_value = null): void
    {
        $fid = (string) $field->field_id;

        $raw_value = $override_value ?? trim(rgar($entry, $fid));
        if ($raw_value === '') {
            return;
        }

        $parts = explode('|', $raw_value, 2);
        $lesson_raw = trim($parts[0] ?? '');
        if ($lesson_raw === '') {
            return;
        }

        $qty_key = "input_{$fid}.3";
        $qty = isset($entry[$qty_key]) && $entry[$qty_key] !== '' ? (int) $entry[$qty_key] : 1;

        // Withdrawal: only from override
        if ($override_value !== null && $lesson_raw === LR_WITHDRAWAL) {
            $counts['withdrawal'] = ($counts['withdrawal'] ?? 0) + $qty;
            return;
        }

        // Normal lessons
        $lesson = preg_replace('/^(Adult|Youth|Jetsters)\s*-\s*/i', '', $lesson_raw);
        $lesson = trim($lesson);
        if ($lesson === '') {
            return;
        }

        $key = strtolower("$prefix - $lesson");
        $counts[$key] = ($counts[$key] ?? 0) + $qty;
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

    public function calculate_remaining_capacity(FieldMetaCollection $fc): array
    {
        $used_counts = $this->calculate_lesson_inventory($fc);
        $results = [];

        foreach ($this->session->pricing as $group_name => $group) {
            foreach ($group['choices'] as $lesson_name => $lesson_detail) {
                $limit = (int) ($lesson_detail['limit'] ?? 0);
                $key = strtolower("$group_name - $lesson_name");
                $used = (int) ($used_counts[$key] ?? 0);

                $results[$key] = [
                    'lesson' => $lesson_name,
                    'limit' => $limit,
                    'used' => $used,
                    'remaining' => max($limit - $used, 0),
                ];
            }
        }

        // Dedicated "Withdrawal" row
        $results['withdrawal'] = [
            'lesson' => LR_WITHDRAWAL,
            'limit' => 'N/A',
            'used' => (int) ($used_counts['withdrawal'] ?? 0),
            'remaining' => 'N/A',
        ];

        return $results;
    }
}
