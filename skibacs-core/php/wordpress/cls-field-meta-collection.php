<?php

namespace core;

if (!defined('ABSPATH')) exit;

/**
 * FieldMeta — value object for a single field's metadata.
 */
class FieldMeta
{
    /** @var string */
    public $short_name;
    /** @var int */
    public $field_id;
    /** @var string */
    public $label;
    /** @var string */
    public $type;
    /** @var string */
    public $page_name;
    /** @var string */
    public $section_name;
    /** @var object|null  Gravity Forms field object, set by FieldMetaCollection::bind() */
    public $gravity_field;

    /**
     * @param string $short_name  Key used in fields_meta.php (e.g. 'student_name_1')
     * @param array  $raw         Raw associative array from fields_meta.php
     */
    public function __construct(string $short_name, array $raw)
    {
        $this->short_name   = $short_name;
        $this->field_id     = (int) ($raw['field_id'] ?? 0);
        $this->label        = (string) ($raw['label'] ?? '');
        $this->type         = (string) ($raw['type'] ?? '');
        $this->page_name    = (string) ($raw['page_name'] ?? '');
        $this->section_name = (string) ($raw['section_name'] ?? '');
        $this->gravity_field = null;
    }
}

/**
 * FieldMetaCollection — searchable collection of FieldMeta objects.
 *
 * Supports O(1) lookup by short_name or field_id, plus filtered queries
 * by type, page, or section.
 *
 * Usage:
 *   $collection = FieldMetaCollection::from_file('/path/to/fields_meta.php');
 *   $field = $collection->by_short_name('student_name_1');   // FieldMeta|null
 *   $field = $collection->by_field_id(71);                   // FieldMeta|null
 *   $fields = $collection->by_type('product');               // FieldMeta[]
 *   $fields = $collection->by_page('page1');                 // FieldMeta[]
 *   $id    = $collection->fid('student_name_1');             // int  (shorthand)
 *   $sn    = $collection->sname(71);                         // string (shorthand)
 */
class FieldMetaCollection
{
    /** @var array<string, FieldMeta>  short_name => FieldMeta */
    private $by_sname = [];

    /** @var array<int, FieldMeta>  field_id => FieldMeta */
    private $by_fid = [];

    /** @var array|null  Cached form object from last bind() call */
    private $cached_form;

    /**
     * Build from the raw array returned by fields_meta.php.
     *
     * @param array $raw_meta  [ 'short_name' => ['field_id'=>int, 'label'=>string, ...], ... ]
     */
    public function __construct(array $raw_meta)
    {
        foreach ($raw_meta as $short_name => $entry) {
            $meta = new FieldMeta($short_name, $entry);
            $this->by_sname[$short_name] = $meta;
            $this->by_fid[$meta->field_id] = $meta;
        }
    }

    /**
     * Factory: load from a PHP file that returns an array.
     *
     * @param string $file_path  Absolute path to fields_meta.php
     * @return self
     */
    public static function from_file(string $file_path): self
    {
        $raw = (include $file_path);
        return new self(is_array($raw) ? $raw : []);
    }

    // ── Form binding ────────────────────────────────────────────────────

    /**
     * Bind a Gravity Forms form array to this collection.
     *
     * Assigns each form field object to the matching FieldMeta::$gravity_field.
     * Caches the form so repeated calls with the same form are no-ops.
     *
     * @param array $form  Gravity Forms form array (must have 'fields' key).
     * @return self  For chaining.
     */
    public function bind(array $form): self
    {
        if ($this->cached_form === $form) {
            return $this;
        }
        // Clear previous bindings
        foreach ($this->by_fid as $meta) {
            $meta->gravity_field = null;
        }
        // Assign gravity field objects by matching field ID
        foreach ($form['fields'] as $field) {
            if (!$field) {
                continue;
            }
            $id = (int) $field->id;
            if (isset($this->by_fid[$id])) {
                $this->by_fid[$id]->gravity_field = $field;
            }
        }
        $this->cached_form = $form;
        return $this;
    }

    // ── O(1) lookups ──────────────────────────────────────────────────────

    /**
     * Look up by short name (e.g. 'student_name_1').
     */
    public function by_short_name(string $short_name): ?FieldMeta
    {
        return $this->by_sname[$short_name] ?? null;
    }

    /**
     * Look up by Gravity Forms field ID.
     */
    public function by_field_id(int $field_id): ?FieldMeta
    {
        return $this->by_fid[$field_id] ?? null;
    }

    // ── Shorthand accessors ───────────────────────────────────────────────

    /**
     * short_name → field_id  (returns 0 if not found).
     */
    public function fid(string $short_name): int
    {
        $meta = $this->by_sname[$short_name] ?? null;
        return $meta ? $meta->field_id : 0;
    }

    /**
     * field_id → short_name  (returns '' if not found).
     */
    public function sname(int $field_id): string
    {
        $meta = $this->by_fid[$field_id] ?? null;
        return $meta ? $meta->short_name : '';
    }

    // ── Filtered queries ──────────────────────────────────────────────────

    /**
     * All fields of a given GF type (e.g. 'product', 'select', 'name').
     *
     * @return FieldMeta[]
     */
    public function by_type(string $type): array
    {
        return array_values(array_filter($this->by_sname, function (FieldMeta $m) use ($type) {
            return $m->type === $type;
        }));
    }

    /**
     * All fields on a given page (e.g. 'page1').
     *
     * @return FieldMeta[]
     */
    public function by_page(string $page_name): array
    {
        return array_values(array_filter($this->by_sname, function (FieldMeta $m) use ($page_name) {
            return $m->page_name === $page_name;
        }));
    }

    /**
     * All fields in a given section.
     *
     * @return FieldMeta[]
     */
    public function by_section(string $section_name): array
    {
        return array_values(array_filter($this->by_sname, function (FieldMeta $m) use ($section_name) {
            return $m->section_name === $section_name;
        }));
    }

    // ── Iteration & count ─────────────────────────────────────────────────

    /**
     * @return FieldMeta[]  All fields indexed by short_name.
     */
    public function all(): array
    {
        return $this->by_sname;
    }

    public function count(): int
    {
        return count($this->by_sname);
    }

    /**
     * Check whether a short name exists.
     */
    public function has(string $short_name): bool
    {
        return isset($this->by_sname[$short_name]);
    }

    /**
     * Check whether a field ID exists.
     */
    public function has_fid(int $field_id): bool
    {
        return isset($this->by_fid[$field_id]);
    }
}
