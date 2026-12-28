<?php

namespace skibacs\lesson;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use skibacs\core\SingletonTrait;
use skibacs\core\Session;
use skibacs\core\FieldMetaCollection;

class RegistrationSession extends Session
{
    use SingletonTrait;

    public const ABBR = LR_ABBR;
    public const APP = LR_APP;
    public const PLUGIN_DIR = LR_PLUGIN_DIR;
    public const PLUGIN_URL = LR_PLUGIN_URL;

    private const PRICING_BACKUP_SUFFIX = '__backup';
    private const BACKUP_TTL = 3600; // 1 hour
    private const PRICING_UPLOAD_MAX_BYTES = 1048576; // 1MB

    private $pricing = null;

    public function __construct()
    {
        parent::__construct();
        $config = $this->property_cache['config'];
        $config_form_id = (int)($config['group-lesson-registration']['default_form_id'] ?? 0);
        $saved_form_id = (int) get_option(static::ABBR . '_form_id', 0);
        $this->property_cache['form_id'] = $saved_form_id > 0 ? $saved_form_id : $config_form_id;
        $this->property_cache['form_id_source'] = $saved_form_id > 0
            ? 'saved-option'
            : ($config_form_id > 0 ? 'environment-default' : 'unresolved');
    }

    /**
     * Form ID accessor (used by gf-abstract). Without this method,
     * gf-abstract falls back to $config['form_id'] which doesn't
     * exist for group-lesson (it uses 'default_form_id'), producing
     * "Undefined array key form_id" warnings on every page load.
     */
    public function get_form_id(): int
    {
        return (int) ($this->property_cache['form_id'] ?? 0);
    }

    public function get_form_id_resolution(): array
    {
        return [
            'form_id' => $this->get_form_id(),
            'source' => (string) (
                $this->property_cache['form_id_source'] ?? 'unresolved'
            ),
        ];
    }

    public function get_database_manager(): DatabaseManager
    {
        return DatabaseManager::get_instance();
    }

    public function get_inventory_calculator(): LessonInventoryCalculator
    {
        static $calculator = null;
        if ($calculator === null) {
            $calculator = new LessonInventoryCalculator($this);
        }
        return $calculator;
    }

    // ============================================================
    // Pricing core
    // ============================================================

    private function load_pricing(): array
    {
        // Check if there's a saved override in WP options
        $option = get_option($this->pricing_option_name);
        if (is_array($option) && !empty($option)) {
            return $option;
        }

        // Fallback to session config
        if (isset($this->config['group-lesson-registration']['default_pricing'])) {
            error_log('Loading pricing from session config');
            return $this->config['group-lesson-registration']['default_pricing'];
        }

        // Final fallback: empty array
        return [];
    }

    /**
     * IMPORTANT:
     * Do NOT use $this->pricing directly elsewhere.
     * Always use this helper so pricing is lazy-loaded correctly.
     */
    private function get_pricing_cached(): array
    {
        if ($this->pricing === null) {
            $this->pricing = $this->load_pricing();
        }
        return is_array($this->pricing) ? $this->pricing : [];
    }

    /**
     * Persist pricing data into the WordPress options table.
     * Validates pricing before saving.
     */
    public function save_pricing(array $pricing, bool $autoload = false): bool
    {
        $this->validate_pricing($pricing);

        $updated = update_option($this->pricing_option_name, $pricing, $autoload);

        // Refresh cached version
        $this->pricing = $pricing;

        return (bool)$updated;
    }

    /**
     * Delete the saved pricing option from the WordPress options table.
     * (kept as-is)
     */
    public function delete_pricing_option(): bool
    {
        $option_name = $this->pricing_option_name;
        error_log("Deleting pricing option: {$option_name}");
        $option_value = get_option($option_name, null);

        if ($option_value !== null) {
            $upload_dir = wp_upload_dir();
            $backup_dir = trailingslashit($upload_dir['basedir']) . 'plugin_backups';

            if (!file_exists($backup_dir)) {
                wp_mkdir_p($backup_dir);
            }

            $backup_file = $backup_dir . '/pricing_backup_' . date('Ymd_His') . '.php';
            error_log("Backing up pricing option to: {$backup_file}");

            $exported = var_export($option_value, true);
            $php_code = "<?php\n\nreturn {$exported};\n";

            file_put_contents($backup_file, $php_code);
        }

        return (bool)delete_option($option_name);
    }

    // ============================================================
    // Pricing validation + advanced admin helpers
    // ============================================================

    /**
     * Validate pricing structure.
     *
     * Expected:
     *  $pricing[group]['choices'][lesson][tier] = numeric
     *
     * @throws Exception
     */
    public function validate_pricing(array $pricing): void
    {
        if (empty($pricing)) {
            throw new Exception('Pricing array is empty.');
        }

        foreach ($pricing as $group => $group_data) {
            if (!is_array($group_data)) {
                throw new Exception("Invalid pricing: group '{$group}' is not an array.");
            }
            if (!isset($group_data['choices']) || !is_array($group_data['choices'])) {
                throw new Exception("Invalid pricing: group '{$group}' missing 'choices' array.");
            }

            foreach ($group_data['choices'] as $lesson_name => $lesson_data) {
                if (!is_array($lesson_data)) {
                    throw new Exception("Invalid pricing: lesson '{$lesson_name}' in '{$group}' is not an array.");
                }

                foreach (['member', 'guest', 'instructor'] as $tier) {
                    if (!array_key_exists($tier, $lesson_data)) {
                        continue; // allow missing tiers
                    }
                    if (!is_numeric($lesson_data[$tier])) {
                        throw new Exception("Invalid pricing: '{$group}' -> '{$lesson_name}' -> '{$tier}' must be numeric.");
                    }
                }
            }
        }
    }

    public function get_pricing_backup_option_name(): string
    {
        return $this->pricing_option_name . self::PRICING_BACKUP_SUFFIX;
    }

    /**
     * Template uses this; template should not call get_option().
     */
    public function has_pricing_backup(): bool
    {
        $backup = get_transient($this->get_pricing_backup_option_name());
        return is_array($backup) && !empty($backup['pricing']) && is_array($backup['pricing']);
    }

    private function delete_pricing_backup(): bool
    {
        return (bool)delete_transient($this->get_pricing_backup_option_name());
    }

    /**
     * Backup is session-internal only.
     */
    private function backup_pricing(array $pricing): bool
    {
        // Ensure backups are always valid
        $this->validate_pricing($pricing);

        $payload = [
            'backed_up_at' => gmdate('c'),
            'form_id'      => (int)($this->form_id ?? 0),
            'option_name'  => (string)($this->pricing_option_name ?? ''),
            'pricing'      => $pricing,
        ];

        return (bool)set_transient($this->get_pricing_backup_option_name(), $payload, self::BACKUP_TTL);
    }

    /**
     * Export payload used by "Download JSON".
     * NOTE: uses get_pricing_cached() to avoid exporting [] when cache not loaded yet.
     */
    public function export_pricing(): array
    {
        $pricing = $this->get_pricing_cached();

        return [
            'meta' => [
                'exported_at' => gmdate('c'),
                'form_id'     => (int)($this->form_id ?? 0),
                'option_name' => (string)($this->pricing_option_name ?? ''),
            ],
            'pricing' => $pricing,
        ];
    }

    /**
     * Parse uploaded JSON file into pricing array (internal).
     *
     * Accepts either:
     *  A) { "meta": {...}, "pricing": {...} }
     *  B) { ...pricing... }
     *
     * @throws Exception
     */
    private function parse_pricing(array $file, int $max_bytes = self::PRICING_UPLOAD_MAX_BYTES): array
    {
        if (empty($file) || !isset($file['tmp_name'])) {
            throw new Exception('No JSON file uploaded.');
        }

        if (!empty($file['error'])) {
            throw new Exception('Upload error code: ' . (int)$file['error']);
        }

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('Invalid upload file.');
        }

        if (!empty($file['size']) && (int)$file['size'] > $max_bytes) {
            throw new Exception('JSON file too large (max 1MB).');
        }

        $raw = file_get_contents($file['tmp_name']);
        if ($raw === false) {
            throw new Exception('Failed to read uploaded file.');
        }

        $raw = trim($raw);
        if ($raw === '') {
            throw new Exception('Uploaded file is empty.');
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON: ' . json_last_error_msg());
        }

        $pricing = $decoded['pricing'] ?? $decoded;

        if (!is_array($pricing) || empty($pricing)) {
            throw new Exception('Uploaded JSON does not contain a valid pricing array.');
        }

        $this->validate_pricing($pricing);
        return $pricing;
    }

    /**
     * Import pricing from an uploaded JSON file:
     *  - parse + validate
     *  - backup current pricing
     *  - save new pricing
     */
    public function import_pricing(array $file): void
    {
        $new_pricing = $this->parse_pricing($file);

        // Ensure we backup the *real* current pricing (lazy loaded)
        $current = $this->get_pricing_cached();

        // Best-effort backup; do not block import if backup fails
        if (!empty($current)) {
            try {
                $this->backup_pricing($current);
            } catch (\Throwable $e) {
                // swallow
            }
        }

        $this->save_pricing($new_pricing);
    }

    /**
     * Revert pricing using the latest backup payload.
     *
     * After successful revert:
     *  - delete backup option to prevent another revert
     */
    public function revert_pricing(): void
    {
        $backup = get_transient($this->get_pricing_backup_option_name());
        $backup = is_array($backup) ? $backup : null;

        if (!$backup || empty($backup['pricing']) || !is_array($backup['pricing'])) {
            throw new Exception('No backup available. The 1-hour revert window may have expired.');
        }

        $backup_pricing = $backup['pricing'];

        // Validate backup
        $this->validate_pricing($backup_pricing);

        // Apply backup pricing
        $this->save_pricing($backup_pricing);

        // ✅ cleanup backup so another revert is impossible
        $this->delete_pricing_backup();
    }

    // ============================================================

    public function __get(string $property)
    {
        static $fields = null;

        switch ($property) {
            case 'pricing':
                // Keep behavior: lazy load pricing for external callers too
                return $this->get_pricing_cached();

            case 'pricing_option_name':
                return static::ABBR . '_pricing_' . $this->form_id;

            case 'fields':
                if ($fields === null) {
                    $raw = (include static::PLUGIN_DIR . 'build/form/fields_meta.php');
                    $fields = new FieldMetaCollection(is_array($raw) ? $raw : []);
                }
                return $fields;

            case 'settings_card_style':
                return LR_PLUGIN_DIR . 'asset/css/settings-card.css';

            default:
                return parent::__get($property);
        }
    }

    /**
     * Map short_name → GF field_id for EntryManagementAdmin.
     * Synthetic columns (id, date_created, etc.) map to their own names.
     */
    public function get_fid_map(string $key = 'registration'): array
    {
        $map = [
            'id'             => 'id',
            'date_created'   => 'date_created',
            'transaction_id' => 'transaction_id',
            'lesson'         => 'lesson', // synthetic; resolved by the admin subclass
            'notes'          => 'notes',  // synthetic; populated via extend_entry()
        ];
        foreach ($this->fields->all() as $sn => $meta) {
            $map[$sn] = $meta->field_id;
        }
        return $map;
    }

    /**
     * Returns a map of short_name => ['fid' => mixed, 'label' => string,
     * 'type' => string] for the form. Synthetic columns are included so
     * EntryManagementAdmin's intersect_key with the config field-list works.
     */
    public function get_fields(string $key = 'registration', int $form_id = 0): array
    {
        $fields = [
            'id'             => ['fid' => 'id',             'label' => 'ID',             'type' => 'meta'],
            'date_created'   => ['fid' => 'date_created',   'label' => 'Submitted',      'type' => 'meta'],
            'transaction_id' => ['fid' => 'transaction_id', 'label' => 'Transaction ID', 'type' => 'meta'],
            'lesson'         => ['fid' => 'lesson',         'label' => 'Lesson',         'type' => 'synthetic'],
            'notes'          => ['fid' => 'notes',          'label' => 'Notes',          'type' => 'synthetic'],
        ];
        foreach ($this->fields->all() as $sn => $meta) {
            $fields[$sn] = [
                'fid'   => $meta->field_id,
                'label' => $meta->label !== '' ? $meta->label : $sn,
                'type'  => $meta->type,
            ];
        }
        return $fields;
    }

    public function get_indexed_short_name(int $student_index, string $base): string
    {
        if (isset(self::STUDENT_FIELDS[$student_index][$base])) {
            return self::STUDENT_FIELDS[$student_index][$base];
        }

        $suffix = ($student_index === 1) ? '' : "_{$student_index}";
        return $base . $suffix;
    }

    private const STUDENT_FIELDS = [
        1 => [
            'student_name' => 'student_name_1',
            'age_group' => 'age_group',
            'age' => 'birth_date',
            'lesson_group' => 'lesson_group',
            'adult_group_lesson' => 'adult_group_lesson',
            'youth_group_lesson' => 'youth_group_lesson',
            'jetsters_group_lesson' => 'jetsters_group_lesson',
        ],
        2 => [
            'student_name' => 'student_name_2',
            'age_group' => 'age_group_2',
            'age' => 'birth_date_2',
            'lesson_group' => 'lesson_group_2',
            'adult_group_lesson' => 'adult_group_lesson_2',
            'youth_group_lesson' => 'youth_group_lesson_2',
            'jetsters_group_lesson' => 'jetsters_group_lesson_2',
        ],
        3 => [
            'student_name' => 'student_name_3',
            'age_group' => 'age_group_3',
            'age' => 'birth_date_3',
            'lesson_group' => 'lesson_group_3',
            'adult_group_lesson' => 'adult_group_lesson_3',
            'youth_group_lesson' => 'youth_group_lesson_3',
            'jetsters_group_lesson' => 'jetsters_group_lesson_3',
        ],
        4 => [
            'student_name' => 'student_name_4',
            'age_group' => 'age_group_4',
            'age' => 'birth_date_4',
            'lesson_group' => 'lesson_group_4',
            'adult_group_lesson' => 'adult_group_lesson_4',
            'youth_group_lesson' => 'youth_group_lesson_4',
            'jetsters_group_lesson' => 'jetsters_group_lesson_4',
        ],
        5 => [
            'student_name' => 'student_name_5',
            'age_group' => 'age_group_5',
            'age' => 'birth_date_5',
            'lesson_group' => 'lesson_group_5',
            'adult_group_lesson' => 'adult_group_lesson_5',
            'youth_group_lesson' => 'youth_group_lesson_5',
            'jetsters_group_lesson' => 'jetsters_group_lesson_5',
        ],
        6 => [
            'student_name' => 'student_name_6',
            'age_group' => 'age_group_6',
            'age' => 'birth_date_6',
            'lesson_group' => 'lesson_group_6',
            'adult_group_lesson' => 'adult_group_lesson_6',
            'youth_group_lesson' => 'youth_group_lesson_6',
            'jetsters_group_lesson' => 'jetsters_group_lesson_6',
        ],
    ];
}
