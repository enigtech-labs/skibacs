<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;

class QuickLinksTest extends TestCase
{
    public function test_template_uses_configured_links(): void
    {
        $root = dirname(__DIR__, 2);
        $config = require $root . '/sample/env/config.php';
        Functions\stubs([
            'esc_url' => function ($value) { return htmlspecialchars($value, ENT_QUOTES); },
            'esc_attr' => function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES); },
        ]);
        $renderer = new class($config) {
            public $session;

            public function __construct(array $config)
            {
                $this->session = new class($config) {
                    private $config;

                    public function __construct(array $config)
                    {
                        $this->config = $config;
                    }

                    public function get_config(): array
                    {
                        return $this->config;
                    }
                };
            }

            public function render(string $template): string
            {
                ob_start();
                include $template;
                return ob_get_clean();
            }
        };

        $html = $renderer->render($root . '/template/card/card-quicklink.php');
        foreach ($config['quick_links'] as $url) {
            $this->assertStringContainsString('href="' . htmlspecialchars($url, ENT_QUOTES) . '"', $html);
        }
        foreach (['winter_booking', 'summer_booking'] as $season) {
            $this->assertStringContainsString(
                'subview=confirmation&id=' . $config[$season]['form_id'],
                $html
            );
        }
    }
}
