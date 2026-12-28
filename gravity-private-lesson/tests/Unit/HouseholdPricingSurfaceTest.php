<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\LessonCatalog;
use skibacs\coaching\LessonPricing;
use skibacs\coaching\LessonPricingSetting;
use skibacs\coaching\core\CardSettingAbstract;
use skibacs\coaching\core\DownloadableCardSetting;

/**
 * Household pricing card: registration, rendered markup and labels.
 *
 * Unit tests only; they do not prove authorization on a running site.
 */
class HouseholdPricingSurfaceTest extends TestCase
{
    private $session;

    protected function setUp(): void
    {
        parent::setUp();
        $calculator = new class {
            public function calculate_lesson_inventory($fields): array
            {
                return [];
            }
        };
        $this->session = new class($calculator) {
            public $fields;
            private $calculator;
            public function __construct($calculator)
            {
                $this->calculator = $calculator;
                $this->fields = new \stdClass();
            }
            public function get_inventory_calculator()
            {
                return $this->calculator;
            }
        };
    }

    /** Eight distinct recognizable amounts, in the order of the pricing form. */
    private const EIGHT_DECIMALS = [
        'private_weekday_base'   => '11.11',
        'private_weekend_base'   => '22.22',
        'private_weekday_addl'   => '0.00',
        'private_weekend_addl'   => '0.33',
        'household_weekday_base' => '44.44',
        'household_weekend_base' => '55.55',
        'household_weekday_addl' => '6.66',
        'household_weekend_addl' => '7.77',
    ];

    private const EIGHT_CENTS = [
        'private_weekday_base_cents'   => 1111,
        'private_weekend_base_cents'   => 2222,
        'private_weekday_addl_cents'   => 0,
        'private_weekend_addl_cents'   => 33,
        'household_weekday_base_cents' => 4444,
        'household_weekend_base_cents' => 5555,
        'household_weekday_addl_cents' => 666,
        'household_weekend_addl_cents' => 777,
    ];

    private function get_action(): string
    {
        return 'pl-lesson-admin_action';
    }

    private function get_nounce(): string
    {
        return 'pl-lesson-admin_nonce';
    }

    private function prepareRendering(): void
    {
        Functions\stubs([
            'esc_html' => function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); },
            'esc_attr' => function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); },
            'esc_url' => function ($v) { return (string) $v; },
            'admin_url' => function ($p) { return '/wp-admin/' . $p; },
            'get_transient' => false,
            'remove_query_arg' => '/wp-admin/admin.php?page=pl-lesson-admin&tab=lesson-pricing',
            'add_query_arg' => function ($key, $value, $url) {
                return $url . '&' . http_build_query([$key => $value]);
            },
            'selected' => function ($a, $b) { if ($a === $b) { echo ' selected="selected"'; } },
            'wp_nonce_field' => function ($action, $name) {
                echo '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="controlled-nonce">';
            },
        ]);
    }

    private function renderCard(string $name): \DOMXPath
    {
        $path = dirname(__DIR__, 2) . '/template/card/' . $name;
        $this->assertFileExists($path, 'The pricing template file is missing.');
        ob_start();
        try {
            include $path;
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return new \DOMXPath($doc);
    }

    public function test_duration_phrases_are_on_lesson_rows_not_just_headings(): void
    {
        $this->prepareRendering();
        $stored = [];
        foreach (['priv_ski' => 'single-day', 'multi_sb' => 'multi-day'] as $select => $duration) {
            $stored[] = [
                'slug' => $select . '_controlled', 'select' => $select, 'duration' => $duration,
                'time_slot' => '', 'sport' => $select === 'priv_ski' ? 'ski' : 'snowboard',
                'label' => $select . ' controlled row', 'limit' => 5,
            ];
        }

        Functions\when('get_option')->justReturn($stored);
        Functions\expect('update_option')->never();
        $savedGet = $_GET;
        $_GET = [];
        LessonCatalog::reset();
        try {
            foreach (['card-lesson-catalog.php', 'card-lesson-limit.php'] as $file) {
                $xpath = $this->renderCard($file);
                foreach (['priv_ski' => 'Private Lesson', 'multi_sb' => 'Household Group Lesson'] as $select => $phrase) {
                    $rows = $xpath->query('//tbody/tr[contains(string(.), "' . $select . ' controlled row")]');
                    $this->assertSame(1, $rows->length, $file . ':' . $select);
                    $this->assertStringContainsString($phrase, $rows->item(0)->textContent, 'The phrase must be on the row, not only in the heading.');
                    $this->assertStringNotContainsString('Private Group Lesson', $rows->item(0)->textContent);
                    $this->assertStringNotContainsString('Three Days Lesson', $rows->item(0)->textContent);
                }
            }

            // Edit controls keep their persisted values; only text changes.
            $_GET = ['edit_catalog' => '1'];
            $edit = $this->renderCard('card-lesson-catalog.php');
            foreach (array_column($stored, 'slug') as $slug) {
                $control = '//select[@name="lesson_row[' . $slug . '][duration]"]';
                $this->assertSame(1, $edit->query($control)->length);
                $this->assertSame(2, $edit->query($control . '/option')->length);
                foreach (['single-day' => 'Private Lesson', 'multi-day' => 'Household Group Lesson'] as $value => $label) {
                    $option = $edit->query($control . '/option[@value="' . $value . '"]');
                    $this->assertSame(1, $option->length);
                    $this->assertSame($label, trim($option->item(0)->textContent));
                }
            }
            $this->assertSame($stored, LessonCatalog::get_instance()->all());
        } finally {
            $_GET = $savedGet;
            LessonCatalog::reset();
        }
    }

    public function test_lesson_limits_use_registration_wording_and_rebaseline_warning(): void
    {
        $manifestPath = dirname(__DIR__, 2) . '/include/card-setting/manifast-management.php';
        $manifest = file_get_contents($manifestPath);
        $template = file_get_contents(dirname(__DIR__, 2) . '/template/card/card-lesson-limit.php');
        $registry = include $manifestPath;

        $this->assertStringContainsString(
            'Set per-lesson registration limits. Use 0 for uncapped.',
            $manifest
        );
        $this->assertSame('Lesson Limits', $registry['lesson-limit']['title']);
        $this->assertSame(
            'Set per-lesson registration limits. Use 0 for uncapped.',
            $registry['lesson-limit']['desc']
        );
        $this->assertStringContainsString('New Limit', $template);
        $this->assertStringContainsString('Enrolled', $template);
        $this->assertStringContainsString('Current Limit', $template);
        $this->assertStringContainsString('active non-waitlist registration', $template);
        $this->assertStringContainsString('review and re-baseline', $template);
        $this->assertStringContainsString('Lesson Limits', $manifest);

        $this->prepareRendering();
        Functions\when('get_option')->justReturn([
            [
                'slug' => 'controlled',
                'select' => 'priv_ski',
                'duration' => 'single-day',
                'time_slot' => 'Saturday',
                'sport' => 'ski',
                'label' => 'Controlled Lesson',
                'limit' => 2,
            ],
            [
                'slug' => 'empty',
                'select' => 'priv_ski',
                'duration' => 'single-day',
                'time_slot' => 'Sunday',
                'sport' => 'ski',
                'label' => 'Empty Lesson',
                'limit' => 4,
            ],
        ]);
        $calculator = new class {
            public $calls = 0;
            public function calculate_lesson_inventory($fields): array
            {
                $this->calls++;
                return ['priv_ski::Controlled Lesson' => 1];
            }
        };
        $this->session = new class($calculator) {
            public $fields;
            private $calculator;
            public function __construct($calculator)
            {
                $this->calculator = $calculator;
                $this->fields = new \stdClass();
            }
            public function get_inventory_calculator()
            {
                return $this->calculator;
            }
        };
        LessonCatalog::reset();
        $xpath = $this->renderCard('card-lesson-limit.php');
        $text = preg_replace('/\s+/', ' ', trim($xpath->document->textContent));
        $this->assertStringContainsString('Each active non-waitlist registration consumes one registration slot.', $text);
        $this->assertStringContainsString('Use 0 for an uncapped lesson; waitlist rows are exempt.', $text);
        $this->assertStringContainsString('Existing values previously represented students', $text);
        $this->assertStringContainsString('review and re-baseline them after deployment.', $text);
        foreach (['New Limit', 'Enrolled', 'Current Limit'] as $header) {
            $this->assertSame(1, $xpath->query('//th[normalize-space(.)="' . $header . '"]')->length);
        }
        $this->assertSame(1, $xpath->query('//input[@name="lesson_limit[controlled]" and @min="0" and @step="1"]')->length);
        $this->assertSame('1', trim($xpath->query('//tr[td[contains(normalize-space(.),"Controlled Lesson")]]/td[contains(@class,"enrolled-count")]')->item(0)->textContent));
        $this->assertSame('2', trim($xpath->query('//tr[td[contains(normalize-space(.),"Controlled Lesson")]]/td[contains(@class,"current-limit")]')->item(0)->textContent));
        $this->assertSame('0', trim($xpath->query('//tr[td[contains(normalize-space(.),"Empty Lesson")]]/td[contains(@class,"enrolled-count")]')->item(0)->textContent));
        $this->assertSame('4', trim($xpath->query('//tr[td[contains(normalize-space(.),"Empty Lesson")]]/td[contains(@class,"current-limit")]')->item(0)->textContent));
        $this->assertSame(1, $calculator->calls);
        LessonCatalog::reset();
    }

    public function test_pricing_template_view_edit_and_existing_post_contract(): void
    {
        $path = dirname(__DIR__, 2) . '/include/cls-lesson-pricing.php';
        $this->assertFileExists($path, 'The pricing implementation file is missing.');
        require_once $path;
        $this->prepareRendering();
        Functions\when('get_option')->justReturn(self::EIGHT_CENTS);
        Functions\expect('update_option')->never();
        $savedGet = $_GET;
        LessonPricing::reset();
        try {
            $_GET = [];
            $view = $this->renderCard('card-lesson-pricing.php');
            $this->assertSame(0, $view->query('//input[@type="number"]')->length);
            $this->assertGreaterThan(0, $view->query('//a[contains(@href,"edit_prices")]')->length);
            foreach (self::EIGHT_DECIMALS as $amount) {
                $this->assertStringContainsString($amount, $view->document->textContent);
            }
            $_GET = ['edit_prices' => '1'];
            $edit = $this->renderCard('card-lesson-pricing.php');
            $this->assertSame(8, $edit->query('//input[@type="number" and @step="0.01" and @min="0"]')->length);
            foreach (self::EIGHT_DECIMALS as $key => $value) {
                $this->assertSame(1, $edit->query('//input[@name="price[' . $key . ']" and @value="' . $value . '"]')->length, $key);
            }
            $this->assertSame(1, $edit->query('//form[@method="post" and contains(@action,"admin-post.php")]')->length);
            $this->assertSame(1, $edit->query('//input[@name="pl-lesson-admin_nonce"]')->length);
            $this->assertSame(1, $edit->query('//input[@name="action" and @value="pl-lesson-admin_action"]')->length);
            $this->assertSame(1, $edit->query('//button[@name="save_lesson_pricing"]')->length);
            $this->assertGreaterThan(0, $edit->query('//a[contains(string(.),"Cancel")]')->length);
            foreach ([$view, $edit] as $xpath) {
                foreach (['settings-card', 'settings-table', 'table-head'] as $class) {
                    $this->assertGreaterThan(0, $xpath->query('//*[contains(concat(" ",normalize-space(@class)," "), " ' . $class . ' ")]')->length);
                }
                $this->assertSame(0, $xpath->query('//input[@type="file"] | //link[@rel="stylesheet"]')->length);
                $this->assertSame(0, $xpath->query('//a[contains(string(.),"Export") or contains(string(.),"Import") or contains(string(.),"Revert")]')->length);
            }
        } finally {
            $_GET = $savedGet;
            LessonPricing::reset();
        }
    }

    public function test_duration_row_labels_are_exact_without_changing_catalog(): void
    {
        $this->assertTrue(
            method_exists(LessonCatalog::class, 'duration_label'),
            'The duration label helper is missing.'
        );
        $stored = [[
            'slug' => 'controlled', 'select' => 'multi_ski', 'duration' => 'multi-day',
            'time_slot' => 'Friday Evening', 'sport' => 'ski', 'label' => 'Controlled', 'limit' => 5,
        ]];
        Functions\when('get_option')->justReturn($stored);
        Functions\expect('update_option')->never();
        LessonCatalog::reset();
        $catalog = LessonCatalog::get_instance();
        try {
            $before = $catalog->all();
            $this->assertSame('Private Lesson', LessonCatalog::duration_label('single-day'));
            $this->assertSame('Household Group Lesson', LessonCatalog::duration_label('multi-day'));
            foreach (['unknown', '', 'Single-Day', ' single-day '] as $duration) {
                $this->assertSame($duration, LessonCatalog::duration_label($duration));
                $this->assertSame($duration, LessonCatalog::duration_label(LessonCatalog::duration_label($duration)));
            }
            $this->assertSame($stored, $before);
            $this->assertSame($before, $catalog->all());
        } finally {
            LessonCatalog::reset();
        }
    }

    public function test_manifest_registers_existing_card_save_only(): void
    {
        $manifest = require dirname(__DIR__, 2) . '/include/card-setting/manifast-management.php';
        $cards = array_column($manifest, null, 'id');
        $this->assertArrayHasKey('lesson-pricing', $cards, 'The pricing card file is missing.');
        $card = $cards['lesson-pricing'];
        $this->assertSame('Lesson Pricing', $card['title']);
        $this->assertNotEmpty($card['icon']);
        $this->assertNotEmpty($card['desc']);
        $this->assertSame('card-lesson-pricing.php', $card['template']);
        $this->assertSame(LessonPricingSetting::class, $card['class']);
        $this->assertSame('include/card-setting/setting-lesson-pricing.php', $card['file']);
        $this->assertSame(['save_lesson_pricing'], $card['action']);
        foreach (['quicklink', 'lesson-catalog', 'lesson-limit', 'advanced_admin'] as $id) {
            $this->assertArrayHasKey($id, $cards);
        }
    }

    public function cardSaves(): array
    {
        return [
            'authorized-valid' => [true, false, true],
            'authorized-invalid' => [true, true, false],
            'unauthorized' => [false, false, false],
        ];
    }

    /** @dataProvider cardSaves */
    public function test_actual_card_action_reuses_authorization_and_atomic_save(bool $admin, bool $bad, bool $succeeds): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['include/cls-lesson-pricing.php', 'include/card-setting/setting-lesson-pricing.php'] as $file) {
            $this->assertFileExists($root . '/' . $file, 'The pricing/card implementation file is missing.');
            require_once $root . '/' . $file;
        }
        $stored = self::EIGHT_CENTS;
        $before = $stored;
        $writes = [];
        $capabilities = [];
        Functions\when('get_option')->alias(function ($key, $default = false) use (&$stored) {
            return $key === 'pl_lesson_pricing' ? $stored : $default;
        });
        Functions\when('update_option')->alias(function ($key, $value, $autoload = null) use (&$stored, &$writes) {
            $writes[] = [$key, $value, $autoload];
            $stored = $value;
            return true;
        });
        Functions\when('current_user_can')->alias(function ($capability) use ($admin, &$capabilities) {
            $capabilities[] = $capability;
            return $admin;
        });
        LessonPricing::reset();
        try {
            $card = new LessonPricingSetting((object) [], 'pl-lesson-admin', [
                'id' => 'lesson-pricing', 'action' => ['save_lesson_pricing'],
            ]);
            $this->assertInstanceOf(CardSettingAbstract::class, $card);
            $this->assertNotInstanceOf(DownloadableCardSetting::class, $card);
            $payload = ['price' => self::EIGHT_DECIMALS];
            if ($bad) {
                $payload['price']['household_weekend_addl'] = '-0.01';
            }
            $error = null;
            $message = null;
            try {
                $message = $card->handle_card_action($payload, 'save_lesson_pricing');
            } catch (\Exception $e) {
                $error = $e;
            }
            $this->assertContains('administrator', $capabilities, 'The card keeps the existing capability check.');
            if ($succeeds) {
                $this->assertNull($error);
                $this->assertIsString($message);
                $this->assertNotSame('', $message);
                $this->assertSame([['pl_lesson_pricing', self::EIGHT_CENTS, false]], $writes);
            } else {
                $this->assertInstanceOf(\Exception::class, $error);
                $this->assertNotSame('', $error->getMessage());
                $this->assertSame([], $writes);
                $this->assertSame($before, $stored);
            }
        } finally {
            LessonPricing::reset();
        }
    }

    public function test_sample_seed_has_exactly_eight_decimals(): void
    {
        $path = dirname(__DIR__, 2) . '/sample/env/lesson-pricing.json';
        $decoded = json_decode(file_get_contents($path), true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertSame(['pricing'], array_keys($decoded));
        $this->assertSame(array_keys(self::EIGHT_DECIMALS), array_keys($decoded['pricing']));
        foreach ($decoded['pricing'] as $member => $amount) {
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $amount, $member);
        }
    }

    // ------------------------------------------------------------------
    // Pricing card markup
    // ------------------------------------------------------------------

    /**
     * The card renders two labelled kind sections, weekday/weekend
     * columns, base/additional rows, eight individually associated inputs,
     * and exactly one form with one Save.
     */
    public function test_card_renders_two_sections_with_eight_associated_inputs(): void
    {
        require_once dirname(__DIR__, 2) . '/include/cls-lesson-pricing.php';
        $this->prepareRendering();
        Functions\when('get_option')->justReturn(self::EIGHT_CENTS);
        Functions\expect('update_option')->never();
        $savedGet = $_GET;
        LessonPricing::reset();
        try {
            $_GET = ['edit_prices' => '1'];
            $edit = $this->renderCard('card-lesson-pricing.php');

            foreach (['Private Lesson', 'Household Group Lesson'] as $heading) {
                $this->assertSame(
                    1,
                    $edit->query('//*[self::h2 or self::h3 or self::h4 or self::caption or self::th][normalize-space(string(.))="' . $heading . '"]')->length,
                    $heading . ' section heading'
                );
            }
            foreach (['Weekday', 'Weekend'] as $column) {
                $this->assertSame(2, $edit->query('//th[normalize-space(string(.))="' . $column . '"]')->length, $column . ' column header');
            }
            foreach (['Base rate', 'Additional person'] as $row) {
                $this->assertSame(2, $edit->query('//th[normalize-space(string(.))="' . $row . '"]')->length, $row . ' row header');
            }

            // Every input is individually identified and labelled; nothing is
            // identified by table position alone.
            $this->assertSame(1, $edit->query('//form')->length, 'One form covers all eight values.');
            $this->assertSame(1, $edit->query('//button[@name="save_lesson_pricing"]')->length, 'One Save control.');
            $ids = [];
            foreach (array_keys(self::EIGHT_DECIMALS) as $key) {
                $input = $edit->query('//input[@name="price[' . $key . ']"]');
                $this->assertSame(1, $input->length, $key);
                $id = $input->item(0)->getAttribute('id');
                $this->assertNotSame('', $id, $key . ' needs its own id');
                $this->assertNotContains($id, $ids, 'input ids must be distinct');
                $ids[] = $id;
                $labels = $edit->query('//label[@for="' . $id . '"]');
                $this->assertSame(1, $labels->length, $key . ' needs one associated label');
                $text = strtolower($labels->item(0)->textContent);
                foreach (explode('_', $key) as $token) {
                    $expected = $token === 'addl' ? 'additional' : $token;
                    $this->assertStringContainsString($expected, $text, $key . ' label names its own cell');
                }
            }

            $_GET = [];
            $view = $this->renderCard('card-lesson-pricing.php');
            foreach (self::EIGHT_DECIMALS as $amount) {
                $this->assertStringContainsString($amount, $view->document->textContent);
            }
            foreach (['Private Lesson', 'Household Group Lesson'] as $heading) {
                $this->assertSame(1, $view->query('//h3[normalize-space(string(.))="' . $heading . '"]')->length);
            }
            foreach ([$view, $edit] as $mode) {
                foreach (['Private Group Lesson', 'Household Lesson<', 'Three Days Lesson'] as $superseded) {
                    $this->assertStringNotContainsString($superseded, $mode->document->saveHTML());
                }
            }
        } finally {
            $_GET = $savedGet;
            LessonPricing::reset();
        }
    }

    /** Scans presentation sources, not stored form definitions. */
    public function test_runtime_presentation_sources_have_no_superseded_private_label(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [
            $root . '/include/cls-lesson-catalog.php',
            $root . '/include/cls-pricing-adapter.php',
            $root . '/template/card/card-lesson-pricing.php',
        ];
        $files = array_merge($files, glob($root . '/*.php'));
        // Generated presentation copies, if present, are deployable too.
        // Archived form definitions and tests are not included.
        foreach (['include', 'template', 'asset', 'build/template', 'build/asset',
            'build/scoped/template', 'build/scoped/asset'] as $tree) {
            if (!is_dir($root . '/' . $tree)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && in_array(strtolower($file->getExtension()), ['php', 'js', 'html', 'json'], true)) {
                    $files[] = $file->getPathname();
                }
            }
        }
        foreach (array_unique($files) as $file) {
            $this->assertFileExists($file);
            $this->assertStringNotContainsString('Private Group Lesson', file_get_contents($file), $file);
        }
    }

    public function test_plugin_header_has_the_expected_version(): void
    {
        $path = dirname(__DIR__, 2) . '/private-lesson-registration.php';
        $this->assertFileExists($path);
        $header = file_get_contents($path);
        $this->assertSame(
            1,
            preg_match_all('/^\s*(?:\*\s*)?Version:\s*(\S+)\s*$/m', $header, $matches),
            'Exactly one canonical Version header'
        );
        $this->assertSame(['1.11.0'], $matches[1], 'Update this together with the plugin version.');
    }
}
