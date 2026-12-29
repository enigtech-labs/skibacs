<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Lesson names in notifications must not repeat the availability that the form
 * shows next to a lesson.
 */
class LessonNameInMailTest extends TestCase
{
    private const FORM_ID = 7;

    private $filters = [];

    private function sut(): GravityPrivateLessonRegistration
    {
        $this->filters = [];
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->alias(function ($hook) {
            $this->filters[] = $hook;
        });
        unset($_SERVER['REQUEST_URI'], $_GET['gfid']);

        $session = new \stdClass();
        $session->config = ['private-lesson-registration' => ['form_id' => self::FORM_ID, 'finger_print' => 'private-lesson']];
        $session->fields = new FieldMetaCollection([
            'priv_ski'  => ['field_id' => 130],
            'priv_sb'   => ['field_id' => 131],
            'multi_ski' => ['field_id' => 132],
            'multi_sb'  => ['field_id' => 133],
            'comment'   => ['field_id' => 43],
        ]);

        return new GravityPrivateLessonRegistration($session);
    }

    private function mail($value, int $field_id = 132, int $form_id = self::FORM_ID)
    {
        return $this->sut()->handle_merge_tag($value, 'all_fields', '', (object) ['id' => $field_id, 'formId' => $form_id]);
    }

    /** @dataProvider names */
    public function test_availability_is_removed(string $shown, string $expected): void
    {
        foreach ([130, 131, 132, 133] as $field_id) {
            $this->assertSame($expected, $this->mail($shown, $field_id));
        }
    }

    public static function names(): array
    {
        $lesson = 'Sun Jan 10, 12:45-3:00 PM (3 weeks)';

        return [
            'places left'     => [$lesson . ' (3 left)', $lesson],
            'last place'      => [$lesson . ' (1 left)', $lesson],
            'sold out'        => [$lesson . ' (Sold Out)', $lesson],
            'no availability' => [$lesson, $lesson],
            'waitlist'        => ['Waitlist (Saturday)', 'Waitlist (Saturday)'],
            'empty'           => ['', ''],
        ];
    }

    public function test_other_fields_and_forms_are_unchanged(): void
    {
        $this->assertSame('We are (2 left)', $this->mail('We are (2 left)', 43));
        $this->assertSame('We are (2 left)', $this->mail('We are (2 left)', 999));
        $this->assertSame('Lesson (2 left)', $this->mail('Lesson (2 left)', 132, 8));
    }

    public function test_other_values_are_unchanged(): void
    {
        $sut = $this->sut();

        $this->assertFalse($sut->handle_merge_tag(false, 'all_fields', '', (object) ['id' => 132, 'formId' => self::FORM_ID]));
        $this->assertSame('x (2 left)', $sut->handle_merge_tag('x (2 left)', 'all_fields', '', null));
    }

    public function test_filter_is_registered_outside_the_form_page(): void
    {
        $this->sut();

        $this->assertContains('gform_merge_tag_filter', $this->filters);
        $this->assertNotContains('gform_pre_render_' . self::FORM_ID, $this->filters);
    }
}
