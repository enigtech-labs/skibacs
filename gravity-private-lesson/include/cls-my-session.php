<?php

namespace skibacs\coaching;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

use skibacs\coaching\core\SingletonTrait;
use skibacs\coaching\core\Session;
use skibacs\coaching\core\FieldMetaCollection;

class RegistrationSession extends Session
{
    use SingletonTrait;

    public const ABBR = PL_ABBR;
    public const APP = PL_APP;
    public const PLUGIN_DIR = PL_PLUGIN_DIR;
    public const PLUGIN_URL = PL_PLUGIN_URL;

    public function __construct()
    {
        parent::__construct();
        $config = $this->property_cache['config'];
        $config_form_id = (int)($config['private-lesson-registration']['default_form_id'] ?? 0);
        $saved_form_id = (int) get_option(static::ABBR . '_form_id', 0);
        $form_id = $saved_form_id > 0 ? $saved_form_id : $config_form_id;
        $source = $saved_form_id > 0
            ? 'saved-option'
            : ($config_form_id > 0 ? 'environment-default' : 'unresolved');
        $this->property_cache['form_id_resolution'] = [
            'form_id' => $form_id,
            'source' => $source,
        ];
        $this->property_cache['form_id'] = $form_id;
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

    public function __get(string $property)
    {
        static $fields = null;

        switch ($property) {
            case 'fields':
                if ($fields === null) {
                    $raw = (include static::PLUGIN_DIR . 'build/form/fields_meta.php');
                    $fields = new FieldMetaCollection(is_array($raw) ? $raw : []);
                }
                return $fields;

            case 'settings_card_style':
                return PL_PLUGIN_DIR . 'asset/css/settings-card.css';

            default:
                return parent::__get($property);
        }
    }

    public function get_indexed_short_name(int $student_index, string $base): string
    {
        return $student_index === 1 ? $base : "{$base}_{$student_index}";
    }

    /**
     * Form ID accessor (used by EntryManagementAdmin).
     */
    public function get_form_id(): int
    {
        return (int) ($this->property_cache['form_id'] ?? 0);
    }

    /**
     * @return array{form_id:int,source:string}
     */
    public function get_form_id_resolution(): array
    {
        return $this->property_cache['form_id_resolution'];
    }

    /**
     * Returns a map of short_name => field_id for every field in the
     * currently-loaded form (plus the synthetic 'id' and 'date_created'
     * keys that EntryManagementAdmin expects to round-trip via rgar()).
     *
     * @param string $key  Config section key (unused; reserved for forms
     *                     that expose multiple field sets).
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
     * 'type' => string] for the form. Synthetic columns (id, date_created,
     * lesson) are included so EntryManagementAdmin's intersect_key with the
     * config field-list works for them too.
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
}
