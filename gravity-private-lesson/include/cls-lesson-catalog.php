<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LessonCatalog
 *
 * Source of truth for the private-lesson catalog at runtime.
 *
 *  - Seed data:   build/env/lesson-catalog.json (from sample/env/ in a source
 *    checkout, from the settings of the site in a deployed package)
 *  - Runtime store: WP option 'pl_lesson_catalog' (seeded from JSON on first
 *    load; subsequent admin edits persist here without touching the file).
 *
 * Each lesson entry is an associative array with keys:
 *   slug       (string, stable identifier; readonly in admin UI)
 *   select     (string, parent select short_name: priv_ski|priv_sb|multi_ski|multi_sb)
 *   label      (string, raw Gravity Forms choice label)
 *   sport      (string, ski|snowboard)
 *   duration   (string, single-day|multi-day)
 *   time_slot  (string, e.g. "Saturday Afternoon", "Friday Evening")
 *   limit      (int, capacity; defaults to 1)
 *
 * Categories are derived from the `select` column at read time but are also
 * cached in the JSON for documentation purposes.
 */
class LessonCatalog
{
    public const OPTION_KEY = 'pl_lesson_catalog';
    public const SEED_RELPATH = 'build/env/lesson-catalog.json';

    /**
     * Sample seed. Keeps a source checkout working without a build; it is not
     * part of a deployed package.
     */
    public const SEED_RELPATH_SOURCE = 'sample/env/lesson-catalog.json';

    private const ALLOWED_SPORTS    = ['ski', 'snowboard'];
    private const ALLOWED_DURATIONS = ['single-day', 'multi-day'];
    private const ALLOWED_SELECTS   = ['priv_ski', 'priv_sb', 'multi_ski', 'multi_sb'];

    private static $instance = null;

    /** @var array<int,array<string,mixed>> */
    private $lessons = [];

    public static function get_instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->load();
    }

    /** Reset cached singleton (mainly for tests). */
    public static function reset(): void
    {
        self::$instance = null;
    }

    /**
     * Load lessons from the WP option, seeding from JSON if absent or empty.
     */
    private function load(): void
    {
        $stored = function_exists('get_option') ? get_option(self::OPTION_KEY, null) : null;
        if (is_array($stored) && !empty($stored)) {
            $this->lessons = $this->normalize_all($stored);
            return;
        }

        $seed = $this->read_seed();
        $this->lessons = $this->normalize_all($seed);

        // Only persist a seed that actually produced lessons. Writing an
        // empty catalog would make the miss permanent: the option then
        // exists, so later loads treat it as authoritative and never seed
        // again, leaving every lesson dropdown empty.
        if (empty($this->lessons)) {
            if (function_exists('error_log')) {
                error_log(
                    '[PL] Lesson catalog seed missing or empty (looked for '
                    . self::SEED_RELPATH . '); leaving the catalog unseeded.'
                );
            }
            return;
        }

        $this->persist();
    }

    /**
     * Resolve the seed file, preferring the deployed copy in build/env/ and
     * falling back to the source tree so an unbuilt checkout still seeds.
     */
    private function seed_path(): string
    {
        $base = defined('PL_PLUGIN_DIR') ? PL_PLUGIN_DIR : '';
        foreach ([self::SEED_RELPATH, self::SEED_RELPATH_SOURCE] as $rel) {
            if (is_readable($base . $rel)) {
                return $base . $rel;
            }
        }
        return $base . self::SEED_RELPATH;
    }

    private function read_seed(): array
    {
        $path = $this->seed_path();
        if (!is_readable($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['lessons']) || !is_array($decoded['lessons'])) {
            return [];
        }
        return $decoded['lessons'];
    }

    private function normalize_all(array $rows): array
    {
        $out = [];
        $seen_slugs = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $entry = $this->normalize_row($row);
            if ($entry === null) {
                continue;
            }
            if (isset($seen_slugs[$entry['slug']])) {
                continue; // dedupe
            }
            $seen_slugs[$entry['slug']] = true;
            $out[] = $entry;
        }
        return $out;
    }

    private function normalize_row(array $row): ?array
    {
        $slug = isset($row['slug']) ? $this->sanitize_slug((string) $row['slug']) : '';
        if ($slug === '') {
            return null;
        }
        $select = (string) ($row['select'] ?? '');
        if (!in_array($select, self::ALLOWED_SELECTS, true)) {
            return null;
        }
        $sport = (string) ($row['sport'] ?? '');
        if (!in_array($sport, self::ALLOWED_SPORTS, true)) {
            $sport = (strpos($select, 'ski') !== false) ? 'ski' : 'snowboard';
        }
        $duration = (string) ($row['duration'] ?? '');
        if (!in_array($duration, self::ALLOWED_DURATIONS, true)) {
            $duration = (strpos($select, 'multi_') === 0) ? 'multi-day' : 'single-day';
        }
        $label = trim((string) ($row['label'] ?? ''));
        $time_slot = trim((string) ($row['time_slot'] ?? ''));
        $limit = isset($row['limit']) ? (int) $row['limit'] : 1;
        if ($limit < 0) {
            $limit = 0;
        }

        $entry = [
            'slug'      => $slug,
            'select'    => $select,
            'label'     => $label,
            'sport'     => $sport,
            'duration'  => $duration,
            'time_slot' => $time_slot,
            'limit'     => $limit,
        ];

        // Keep the stored key order. Normalization exists to correct values,
        // not to rewrite a row that is already valid, and a reordered row
        // would rewrite the option on the next save for no reason.
        $ordered = [];
        foreach ($row as $key => $ignored) {
            if (array_key_exists($key, $entry)) {
                $ordered[$key] = $entry[$key];
            }
        }
        foreach ($entry as $key => $value) {
            if (!array_key_exists($key, $ordered)) {
                $ordered[$key] = $value;
            }
        }

        return $ordered;
    }

    private function sanitize_slug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9_]+/', '_', $slug);
        $slug = preg_replace('/_+/', '_', $slug);
        $slug = trim($slug, '_');
        return $slug;
    }

    private function persist(): void
    {
        if (function_exists('update_option')) {
            update_option(self::OPTION_KEY, $this->lessons, false);
        }
    }

    // --------------------------------------------------------------------
    // Read API
    // --------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function all(): array
    {
        return $this->lessons;
    }

    /**
     * Presentation name for a lesson duration. Stored values are unchanged:
     * this only decides what a lesson row is called on screen.
     */
    public static function duration_label(string $duration): string
    {
        switch ($duration) {
            case 'single-day':
                return 'Private Lesson';
            case 'multi-day':
                return 'Household Group Lesson';
            default:
                return $duration;
        }
    }

    /** Lessons belonging to a parent select short_name. */
    public function by_select(string $select_sn): array
    {
        $out = [];
        foreach ($this->lessons as $l) {
            if ($l['select'] === $select_sn) {
                $out[] = $l;
            }
        }
        return $out;
    }

    public function by_slug(string $slug): ?array
    {
        foreach ($this->lessons as $l) {
            if ($l['slug'] === $slug) {
                return $l;
            }
        }
        return null;
    }

    public function find_by_label(string $select_sn, string $label): ?array
    {
        $needle = trim($label);
        foreach ($this->lessons as $l) {
            if ($l['select'] !== $select_sn) {
                continue;
            }
            if (trim((string) $l['label']) === $needle) {
                return $l;
            }
        }
        return null;
    }

    public function limit_for(string $slug): ?int
    {
        $l = $this->by_slug($slug);
        return $l ? (int) $l['limit'] : null;
    }

    /**
     * Build a Gravity Forms-style choices array for a given select.
     *  [ ['text' => label, 'value' => label, 'isSelected' => false], ... ]
     *
     * Choices preserve the order they appear in the catalog.
     */
    public function choices_for_select(string $select_sn): array
    {
        $choices = [];
        foreach ($this->by_select($select_sn) as $l) {
            $label = (string) $l['label'];
            if ($label === '') {
                continue;
            }
            $choices[] = [
                'text'       => $label,
                'value'      => $label,
                'isSelected' => false,
            ];
        }
        return $choices;
    }

    // --------------------------------------------------------------------
    // Write API (used by admin pages)
    // --------------------------------------------------------------------

    /**
     * Update an existing lesson by slug. The slug itself is immutable.
     * Returns the updated entry.
     */
    public function update(string $slug, array $patch): array
    {
        $found = false;
        foreach ($this->lessons as &$l) {
            if ($l['slug'] !== $slug) {
                continue;
            }
            $found = true;
            $merged = array_merge($l, $patch);
            $merged['slug'] = $slug; // slug is immutable
            $normalized = $this->normalize_row($merged);
            if ($normalized !== null) {
                $l = $normalized;
            }
            break;
        }
        unset($l);

        if (!$found) {
            throw new \Exception("Lesson slug not found: {$slug}");
        }

        $this->persist();
        return $this->by_slug($slug) ?? [];
    }

    /** Convenience: update only the limit field. */
    public function set_limit(string $slug, int $limit): array
    {
        return $this->update($slug, ['limit' => max(0, $limit)]);
    }

    // --------------------------------------------------------------------
    // Export / Import
    // --------------------------------------------------------------------

    /** Export the current catalog as an array suitable for JSON encoding. */
    public function export(): array
    {
        return ['lessons' => $this->lessons];
    }

    /**
     * Import lessons from a decoded JSON array, replacing the current catalog.
     * Validates and normalizes every row; invalid rows are silently dropped.
     */
    public function import(array $decoded): int
    {
        $rows = $decoded['lessons'] ?? $decoded;
        if (!is_array($rows)) {
            throw new \Exception('Invalid catalog format: expected "lessons" array.');
        }
        $normalized = $this->normalize_all($rows);
        if (empty($normalized)) {
            throw new \Exception('Import failed: no valid lesson rows found.');
        }
        $this->lessons = $normalized;
        $this->persist();
        return count($normalized);
    }

    /** Store a backup of the current catalog before an import. */
    public function backup(): void
    {
        if (function_exists('set_transient')) {
            set_transient(self::OPTION_KEY . '_backup', $this->lessons, HOUR_IN_SECONDS);
        }
    }

    /** Check whether a backup exists. */
    public function has_backup(): bool
    {
        if (!function_exists('get_transient')) {
            return false;
        }
        $backup = get_transient(self::OPTION_KEY . '_backup');
        return is_array($backup) && !empty($backup);
    }

    /** Revert to the backup if available. */
    public function revert(): void
    {
        if (!function_exists('get_transient')) {
            throw new \Exception('Cannot revert: WordPress transient API not available.');
        }
        $backup = get_transient(self::OPTION_KEY . '_backup');
        if (!is_array($backup) || empty($backup)) {
            throw new \Exception('No backup available to revert to.');
        }
        $this->lessons = $this->normalize_all($backup);
        $this->persist();
        delete_transient(self::OPTION_KEY . '_backup');
    }
}
