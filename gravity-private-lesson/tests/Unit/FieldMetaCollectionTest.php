<?php

namespace Tests\Unit;

use skibacs\coaching\core\FieldMeta;
use skibacs\coaching\core\FieldMetaCollection;

class FieldMetaCollectionTest extends TestCase
{
    private function sampleMeta(): array
    {
        return [
            'student_name_1' => [
                'field_id'     => 71,
                'label'        => 'Student Name (1)',
                'type'         => 'name',
                'page_name'    => 'page1',
                'section_name' => 'student_1',
            ],
            'age_group' => [
                'field_id'     => 53,
                'label'        => 'Age Range',
                'type'         => 'select',
                'page_name'    => 'page1',
                'section_name' => 'student_1',
            ],
            'adult_group_lesson' => [
                'field_id'     => 3,
                'label'        => 'Adult Group Lesson',
                'type'         => 'product',
                'page_name'    => 'page1',
                'section_name' => 'lessons',
            ],
            'student_name_2' => [
                'field_id'     => 271,
                'label'        => 'Student Name (2)',
                'type'         => 'name',
                'page_name'    => 'page3',
                'section_name' => 'student_2',
            ],
        ];
    }

    private function makeCollection(): FieldMetaCollection
    {
        return new FieldMetaCollection($this->sampleMeta());
    }

    // ── Construction ──────────────────────────────────────────────────────

    public function test_count_matches_input(): void
    {
        $c = $this->makeCollection();
        $this->assertSame(4, $c->count());
    }

    // ── by_short_name ─────────────────────────────────────────────────────

    public function test_by_short_name_returns_field_meta(): void
    {
        $c = $this->makeCollection();
        $meta = $c->by_short_name('student_name_1');

        $this->assertInstanceOf(FieldMeta::class, $meta);
        $this->assertSame('student_name_1', $meta->short_name);
        $this->assertSame(71, $meta->field_id);
        $this->assertSame('Student Name (1)', $meta->label);
        $this->assertSame('name', $meta->type);
        $this->assertSame('page1', $meta->page_name);
        $this->assertSame('student_1', $meta->section_name);
    }

    public function test_by_short_name_returns_null_for_unknown(): void
    {
        $this->assertNull($this->makeCollection()->by_short_name('nonexistent'));
    }

    // ── by_field_id ───────────────────────────────────────────────────────

    public function test_by_field_id_returns_field_meta(): void
    {
        $meta = $this->makeCollection()->by_field_id(53);

        $this->assertInstanceOf(FieldMeta::class, $meta);
        $this->assertSame('age_group', $meta->short_name);
        $this->assertSame(53, $meta->field_id);
    }

    public function test_by_field_id_returns_null_for_unknown(): void
    {
        $this->assertNull($this->makeCollection()->by_field_id(9999));
    }

    // ── Shorthands ────────────────────────────────────────────────────────

    public function test_fid_returns_field_id_from_short_name(): void
    {
        $c = $this->makeCollection();
        $this->assertSame(71, $c->fid('student_name_1'));
        $this->assertSame(3, $c->fid('adult_group_lesson'));
    }

    public function test_fid_returns_zero_for_unknown(): void
    {
        $this->assertSame(0, $this->makeCollection()->fid('nope'));
    }

    public function test_sn_returns_short_name_from_field_id(): void
    {
        $c = $this->makeCollection();
        $this->assertSame('student_name_1', $c->sname(71));
        $this->assertSame('age_group', $c->sname(53));
    }

    public function test_sn_returns_empty_for_unknown(): void
    {
        $this->assertSame('', $this->makeCollection()->sname(9999));
    }

    // ── Filtered queries ──────────────────────────────────────────────────

    public function test_by_type_returns_matching_fields(): void
    {
        $names = $this->makeCollection()->by_type('name');

        $this->assertCount(2, $names);
        $short_names = array_map(function (FieldMeta $m) { return $m->short_name; }, $names);
        $this->assertContains('student_name_1', $short_names);
        $this->assertContains('student_name_2', $short_names);
    }

    public function test_by_type_returns_empty_for_unknown(): void
    {
        $this->assertCount(0, $this->makeCollection()->by_type('checkbox'));
    }

    public function test_by_page_returns_matching_fields(): void
    {
        $page1 = $this->makeCollection()->by_page('page1');
        $this->assertCount(3, $page1);

        $page3 = $this->makeCollection()->by_page('page3');
        $this->assertCount(1, $page3);
        $this->assertSame('student_name_2', $page3[0]->short_name);
    }

    public function test_by_section_returns_matching_fields(): void
    {
        $student1 = $this->makeCollection()->by_section('student_1');
        $this->assertCount(2, $student1);

        $lessons = $this->makeCollection()->by_section('lessons');
        $this->assertCount(1, $lessons);
        $this->assertSame('adult_group_lesson', $lessons[0]->short_name);
    }

    // ── has / has_fid ─────────────────────────────────────────────────────

    public function test_has_checks_short_name_existence(): void
    {
        $c = $this->makeCollection();
        $this->assertTrue($c->has('age_group'));
        $this->assertFalse($c->has('nonexistent'));
    }

    public function test_has_fid_checks_field_id_existence(): void
    {
        $c = $this->makeCollection();
        $this->assertTrue($c->has_fid(71));
        $this->assertFalse($c->has_fid(9999));
    }

    // ── all() ─────────────────────────────────────────────────────────────

    public function test_all_returns_all_fields_keyed_by_short_name(): void
    {
        $all = $this->makeCollection()->all();
        $this->assertCount(4, $all);
        $this->assertArrayHasKey('student_name_1', $all);
        $this->assertArrayHasKey('adult_group_lesson', $all);
        $this->assertInstanceOf(FieldMeta::class, $all['student_name_1']);
    }

    // ── Edge: empty input ─────────────────────────────────────────────────

    public function test_empty_collection(): void
    {
        $c = new FieldMetaCollection([]);
        $this->assertSame(0, $c->count());
        $this->assertNull($c->by_short_name('x'));
        $this->assertNull($c->by_field_id(1));
        $this->assertSame(0, $c->fid('x'));
        $this->assertSame('', $c->sname(1));
        $this->assertCount(0, $c->by_type('text'));
    }
}
