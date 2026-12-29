<?php

namespace Tests\Unit;

use skibacs\lesson\GravityLessonRegistration;

/**
 * Product names in an order must not repeat the price or the availability that
 * the form shows next to a lesson.
 */
class OrderProductNameTest extends TestCase
{
    private function handle($product_info)
    {
        $sut = (new \ReflectionClass(GravityLessonRegistration::class))->newInstanceWithoutConstructor();

        return $sut->handle_product_info($product_info);
    }

    /** @dataProvider names */
    public function test_name_is_cleaned(string $name, string $expected): void
    {
        $result = $this->handle(['products' => [12 => ['name' => $name, 'price' => '$430.00', 'quantity' => 1]]]);

        $this->assertSame($expected, $result['products'][12]['name']);
        $this->assertSame('$430.00', $result['products'][12]['price']);
        $this->assertSame(1, $result['products'][12]['quantity']);
    }

    public static function names(): array
    {
        $lesson = 'Snowboarding - Sunday Mornings';

        return [
            'price and places left'   => [$lesson . ' — $132.00 (5 left)', $lesson],
            'price and sold out'      => [$lesson . ' — $132.00 (Sold Out)', $lesson],
            'price and limit'         => [$lesson . ' — $132.00 (Max 14)', $lesson],
            'price only'              => [$lesson . ' — $132.00', $lesson],
            'free lesson'             => [$lesson . ' (5 left)', $lesson],
            'plain name'              => [$lesson, $lesson],
            'other brackets are kept' => ['Skiing (Level 1 Only) — $50.00 (1 left)', 'Skiing (Level 1 Only)'],
            'time in the name'        => ['Alpine Skiing - Wednesday 9:30 AM', 'Alpine Skiing - Wednesday 9:30 AM'],
        ];
    }

    public function test_order_without_products_is_unchanged(): void
    {
        $this->assertSame(['products' => []], $this->handle(['products' => []]));
        $this->assertNull($this->handle(null));
    }

    public function test_filter_is_registered_outside_the_form_page(): void
    {
        $filters = [];
        \Brain\Monkey\Functions\when('add_filter')->alias(function ($hook) use (&$filters) {
            $filters[] = $hook;
        });
        \Brain\Monkey\Functions\when('add_action')->justReturn(true);
        unset($_SERVER['REQUEST_URI'], $_GET['gfid']);

        $session = new \stdClass();
        $session->config = ['group-lesson-registration' => ['form_id' => 158, 'finger_print' => 'group-lesson']];
        new GravityLessonRegistration($session);

        $this->assertContains('gform_product_info_158', $filters);
        $this->assertNotContains('gform_pre_render_158', $filters);
    }
}
