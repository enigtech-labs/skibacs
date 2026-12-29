<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;

/** The Quick Links card always links to the registration page. */
class QuickLinksTest extends TestCase
{
    private function render(array $page_ids, $permalink): string
    {
        Functions\stubs([
            'esc_url'       => static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES),
            'esc_attr'      => static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES),
            'admin_url'     => static fn($path) => 'https://example.test/wp-admin/' . $path,
            'absint'        => static fn($value) => abs((int) $value),
            'get_permalink' => $permalink,
        ]);
        Functions\expect('get_posts')->once()->andReturnUsing(function ($query) use ($page_ids) {
            $this->assertSame('page', $query['post_type']);
            $this->assertSame('publish', $query['post_status']);
            $this->assertSame('general-group-lesson-registration', $query['name']);
            return $page_ids;
        });

        $card = new class {
            public $session;

            public function render(string $template): string
            {
                $this->session = (object) ['form_id' => 7, 'config' => []];
                ob_start();
                include $template;
                return ob_get_clean();
            }
        };

        return $card->render(dirname(__DIR__, 2) . '/template/card/card-quicklink.php');
    }

    /** @dataProvider addresses */
    public function test_link_follows_the_page(string $address): void
    {
        $html = $this->render([42], static fn($id) => $id === 42 ? $address : false);

        $this->assertStringContainsString('<a href="' . $address . '" target="_blank">Register Group Class</a>', $html);
    }

    public static function addresses(): array
    {
        return [
            'other parent page' => ['https://example.test/lessons/general-group-lesson-registration/'],
            'index permalinks'  => ['https://example.test/index.php/lesson/general-group-lesson-registration/'],
        ];
    }

    public function test_link_stays_when_the_page_is_not_found(): void
    {
        $link = '<a href="/lesson/general-group-lesson-registration/" target="_blank">Register Group Class</a>';

        $this->assertStringContainsString($link, $this->render([], static fn() => false));
    }

    public function test_link_stays_without_a_permalink(): void
    {
        $this->assertStringContainsString('href="/lesson/general-group-lesson-registration/"', $this->render([42], static fn() => false));
    }

    public function test_all_links_are_present(): void
    {
        $html = $this->render([42], static fn() => 'https://example.test/x/');

        foreach (['Register Group Class', 'Registration Entries', 'Registration Form', 'Registrations', 'Advanced Admin', 'Report'] as $label) {
            $this->assertStringContainsString('>' . $label . '</a>', $html);
        }
    }
}
