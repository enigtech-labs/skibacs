<?php

namespace Tests\Integration;

use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\LessonAdmin;
use skibacs\coaching\LessonCatalog;
use skibacs\coaching\LessonPricing;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Saving the pricing card in WordPress.
 *
 * Real WP options, users, nonces, manifest and pricing-card dispatch.
 * GF remains stubbed; redirect termination is intercepted after dispatch.
 * Run exclusively: the controlled build/env seed is restored in finally.
 */
class HouseholdPricingIntegrationTest extends TestCase
{
    private const SLUG = 'pl-lesson-admin';
    private const ACTION = 'pl-lesson-admin_action';
    private const NONCE = 'pl-lesson-admin_nonce';
    private const PRICES = [
        'private_weekday_base' => '101.11',
        'private_weekend_base' => '202.22',
        'private_weekday_addl' => '3.33',
        'private_weekend_addl' => '4.44',
        'household_weekday_base' => '305.55',
        'household_weekend_base' => '406.66',
        'household_weekday_addl' => '7.77',
        'household_weekend_addl' => '8.88',
    ];
    private const CENTS = [
        'private_weekday_base_cents' => 10111,
        'private_weekend_base_cents' => 20222,
        'private_weekday_addl_cents' => 333,
        'private_weekend_addl_cents' => 444,
        'household_weekday_base_cents' => 30555,
        'household_weekend_base_cents' => 40666,
        'household_weekday_addl_cents' => 777,
        'household_weekend_addl_cents' => 888,
    ];

    private LessonAdmin $admin;
    private array $savedPost;
    private array $savedGet;
    private int $savedUser;
    private array $savedOptions = [];
    private array $users = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->savedPost = $_POST;
        $this->savedGet = $_GET;
        $this->savedUser = get_current_user_id();
        foreach ([LessonPricing::OPTION_KEY, LessonCatalog::OPTION_KEY] as $key) {
            $this->savedOptions[$key] = $this->optionRow($key);
        }
        delete_option(LessonPricing::OPTION_KEY);
        LessonPricing::reset();
        LessonCatalog::reset();
        $_POST = [];
        $_GET = ['page' => self::SLUG, 'tab' => 'lesson-pricing'];
        $this->admin = new LessonAdmin((object) ['plugin_dir' => PL_PLUGIN_DIR], self::SLUG);
    }

    public function tearDown(): void
    {
        global $wpdb;
        try {
            foreach ($this->users as $id) {
                wp_delete_user($id);
            }
            foreach ($this->savedOptions as $key => $row) {
                $wpdb->delete($wpdb->options, ['option_name' => $key]);
                if ($row !== null) {
                    $wpdb->insert($wpdb->options, $row);
                }
                wp_cache_delete($key, 'options');
            }
            foreach ($this->savedOptions as $key => $row) {
                $this->assertSame($row, $this->optionRow($key), 'Option fixture restoration: ' . $key);
            }
        } finally {
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
            LessonPricing::reset();
            LessonCatalog::reset();
            $_POST = $this->savedPost;
            $_GET = $this->savedGet;
            wp_set_current_user($this->savedUser);
            remove_action('admin_menu', [$this->admin, 'add_sub_menu'], 20);
            remove_action('admin_enqueue_scripts', [$this->admin, 'enqueue_scripts']);
            remove_action('admin_post_' . self::ACTION, [$this->admin, 'handle_post_action']);
            remove_action('admin_post_nopriv_' . self::ACTION, [$this->admin, 'handle_post_action']);
            parent::tearDown();
        }
    }

    private function optionRow(string $key = LessonPricing::OPTION_KEY): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT option_id, option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s",
            $key
        ), ARRAY_A);
    }

    private function become(string $role): void
    {
        $id = self::factory()->user->create(['role' => $role]);
        $this->users[] = $id;
        wp_set_current_user($id);
    }

    /**
     * Use controlled data with the real filesystem reader, never a fake seed API.
     * Only the ignored build copy changes, not tracked deploy/environment seeds.
     */
    private function withSeed(array $seed, callable $assertions): void
    {
        $path = PL_PLUGIN_DIR . LessonPricing::SEED_RELPATH;
        $this->assertDirectoryExists(dirname($path), 'Build/env fixture prerequisite missing.');
        $this->assertFalse(is_link($path), 'Do not replace a linked seed.');
        $existed = file_exists($path);
        $original = $existed ? file_get_contents($path) : null;
        if ($existed) {
            $this->assertIsString($original);
        }
        try {
            $bytes = json_encode(['pricing' => $seed]);
            $this->assertSame(strlen($bytes), file_put_contents($path, $bytes));
            clearstatcache(true, $path);
            LessonPricing::reset();
            $assertions();
        } finally {
            if ($existed) {
                $this->assertSame(strlen($original), file_put_contents($path, $original));
                $this->assertSame($original, file_get_contents($path), 'Seed bytes restored.');
            } else {
                if (file_exists($path)) {
                    $this->assertTrue(unlink($path));
                }
                $this->assertFileDoesNotExist($path);
            }
            clearstatcache(true, $path);
            LessonPricing::reset();
        }
    }

    /** @dataProvider fallbackProvider */
    public function test_effective_fallback_and_booking_read_never_write($stored, array $expected): void
    {
        $this->become('administrator');
        if ($stored !== null) {
            update_option(LessonPricing::OPTION_KEY, $stored, false);
        }
        $before = $this->optionRow();
        $writes = [];
        $observe = static function ($option) use (&$writes): void {
            if ($option === LessonPricing::OPTION_KEY) {
                $writes[] = $option;
            }
        };
        foreach (['added_option', 'updated_option', 'deleted_option'] as $hook) {
            add_action($hook, $observe);
        }
        try {
            $this->withSeed([
                'private_weekday_base' => '11.11', 'private_weekend_base' => '22.22',
                'private_weekday_addl' => 'invalid',
                'household_weekday_base' => '33.33', 'household_weekend_base' => '44.44',
                'household_weekday_addl' => '5.55',
            ], function () use ($expected, $before): void {
                $this->assertSame($expected, LessonPricing::get_instance()->all());
                $this->renderPage();
                $this->assertSame($before, $this->optionRow(), 'Effective read must not repair storage.');
                foreach ([[], ['time_slot' => 'Friday'], ['duration' => 'unknown']] as $row) {
                    $this->assertSame('household', LessonPricing::resolve_lesson_kind($row));
                }
                LessonPricing::reset();
                $form = $this->bookingForm();
                $session = (object) [
                    'config' => ['private-lesson-registration' => [
                        'form_id' => 9910, 'finger_print' => 'local-only',
                        'max_group_size' => 5,
                    ]],
                    'fields' => new FieldMetaCollection([]),
                ];
                $booking = new GravityPrivateLessonRegistration($session);
                try {
                    $priced = $booking->handle_pre_validation($form);
                    $this->assertSame('$' . number_format($expected['private_weekend_base_cents'] / 100, 2, '.', ''),
                        $priced['fields'][0]->basePrice, 'Actual booking read reached pricing.');
                    $this->assertSame('$' . number_format($expected['household_weekend_base_cents'] / 100, 2, '.', ''),
                        $priced['fields'][1]->basePrice);
                    foreach (['handle_pre_rendering', 'handle_pre_validation', 'handle_pre_submission_filter'] as $method) {
                        $this->assertSame(serialize($priced), serialize($booking->$method($priced)), $method . ' is idempotent.');
                        $this->assertSame($before, $this->optionRow(), $method . ' never persists pricing.');
                    }
                    $this->assertSame($expected, LessonPricing::get_instance()->all());
                    $this->assertSame($before, $this->optionRow(), 'Booking read must not persist.');
                    // Pricing may alter price/label/formula only, never validation or other fields.
                    foreach ($form['fields'] as $index => $field) {
                        $field = (array) $field;
                        $actual = (array) $priced['fields'][$index];
                        foreach (['label', 'basePrice', 'calculationFormula'] as $allowed) {
                            unset($field[$allowed], $actual[$allowed]);
                        }
                        if ((int) ($field['id'] ?? 0) === 89) {
                            unset($actual['rangeMin'], $actual['rangeMax']);
                        }
                        $this->assertSame($field, $actual);
                    }
                    $this->assertSame(array_keys($form), array_keys($priced));
                    $this->assertCount(count($form['fields']), $priced['fields']);
                    $this->assertSame(1, $priced['fields'][3]->rangeMin);
                    $this->assertSame(5, $priced['fields'][3]->rangeMax);
                    $this->assertSame($form['fields'][4], $priced['fields'][4], 'Total field is unchanged.');
                } finally {
                    remove_filter('gform_notification_9910', [$booking, 'handle_notification'], 10);
                }
            });
            $this->assertSame([], $writes, 'No transient write/delete cycle may hide behind unchanged final bytes.');
        } finally {
            foreach (['added_option', 'updated_option', 'deleted_option'] as $hook) {
                remove_action($hook, $observe);
            }
        }
    }

    public function fallbackProvider(): array
    {
        $seed = [
            'private_weekday_base_cents' => 1111, 'private_weekend_base_cents' => 2222,
            'private_weekday_addl_cents' => 0, 'private_weekend_addl_cents' => 0,
            'household_weekday_base_cents' => 3333, 'household_weekend_base_cents' => 4444,
            'household_weekday_addl_cents' => 555, 'household_weekend_addl_cents' => 0,
        ];
        $legacy = [
            'weekday_base_cents' => 12345, 'weekend_base_cents' => 23456,
            'weekday_addl_cents' => 789, 'weekend_addl_cents' => 1234,
        ];
        $mapped = [
            'private_weekday_base_cents' => 12345, 'private_weekend_base_cents' => 23456,
            'private_weekday_addl_cents' => 789, 'private_weekend_addl_cents' => 1234,
            'household_weekday_base_cents' => 23456, 'household_weekend_base_cents' => 23456,
            'household_weekday_addl_cents' => 1234, 'household_weekend_addl_cents' => 1234,
        ];
        return [
            'absent' => [null, $seed],
            'malformed option' => ['not-an-array', $seed],
            'legacy only' => [$legacy, $mapped],
            'mixed new legacy seed zero' => [[
                'private_weekday_base_cents' => 0, 'weekend_base_cents' => 23456,
                'private_weekend_base_cents' => 'invalid',
            ], array_replace($seed, [
                'private_weekday_base_cents' => 0, 'private_weekend_base_cents' => 23456,
                'household_weekday_base_cents' => 23456, 'household_weekend_base_cents' => 23456,
            ])],
            'partial with malformed member' => [[
                'private_weekday_base_cents' => '3456', 'private_weekend_base_cents' => -1,
                'private_weekday_addl_cents' => 78,
            ], array_replace($seed, ['private_weekday_base_cents' => 3456, 'private_weekday_addl_cents' => 78])],
        ];
    }

    private function bookingForm(): array
    {
        return ['id' => 9910, 'fields' => array_map(static function (array $field): object {
            return (object) $field;
        }, [
            ['id' => 136, 'type' => 'product', 'label' => 'Single', 'basePrice' => '$999.99',
                'isRequired' => true, 'failed_validation' => false, 'validation_message' => ''],
            ['id' => 137, 'type' => 'product', 'label' => 'Multi', 'basePrice' => '$999.99'],
            ['id' => 138, 'type' => 'product', 'label' => 'Additional',
                'calculationFormula' => '({Number of Students:89} - 1) * 99'],
            ['id' => 89, 'type' => 'number', 'label' => 'Number of Students', 'isRequired' => true],
            ['id' => 35, 'type' => 'total', 'label' => 'Total'],
        ])];
    }

    /**
     * Invoke the registered real handler, including capability, nonce, manifest
     * routing and save/error behavior. Intercept only redirect/exit termination.
     */
    private function dispatch(array $post): array
    {
        $_POST = $post;
        $this->assertNotFalse(has_action('admin_post_' . self::ACTION, [$this->admin, 'handle_post_action']));
        $capture = static function ($location, $status) {
            throw new PricingRedirectCaptured($location, $status);
        };
        add_filter('wp_redirect', $capture, PHP_INT_MAX, 2);
        try {
            do_action('admin_post_' . self::ACTION);
            $this->fail('Pricing dispatch did not reach its redirect.');
        } catch (PricingRedirectCaptured $redirect) {
            $this->assertSame(302, $redirect->getCode());
            $this->assertSame(wp_parse_url(admin_url('admin.php'), PHP_URL_PATH),
                wp_parse_url($redirect->getMessage(), PHP_URL_PATH));
            parse_str((string) wp_parse_url($redirect->getMessage(), PHP_URL_QUERY), $query);
            $this->assertSame(self::SLUG, $query['page']);
            return $query;
        } finally {
            remove_filter('wp_redirect', $capture, PHP_INT_MAX);
        }
    }

    private function validPost(): array
    {
        return [
            'action' => self::ACTION, 'save_lesson_pricing' => '1',
            self::NONCE => wp_create_nonce(self::ACTION), 'price' => self::PRICES,
        ];
    }

    public function test_authorized_dispatch_persists_eight_cents_and_direct_non_autoload_row(): void
    {
        $this->become('administrator');
        $this->assertTrue(current_user_can('administrator'));
        $this->assertSame(self::ACTION, $this->admin->get_action());
        $this->assertSame(self::NONCE, $this->admin->get_nounce());
        $this->assertNull($this->optionRow());
        $query = $this->dispatch($this->validPost());
        $this->assertSame('1', $query['success']);
        $this->assertSame('lesson-pricing', $query['tab']);
        $this->assertSame('Lesson prices updated.', $query['message']);
        $this->assertArrayNotHasKey('error', $query);
        $row = $this->optionRow();
        $this->assertNotNull($row, 'Authorized save must create the pricing option row.');
        $observed = $row['autoload'];
        fwrite(STDOUT, "\nTC-027 observed autoload literal: " . $observed . "\n");
        $message = 'Direct database autoload value observed: ' . var_export($observed, true);
        $this->assertContains($observed, ['off', 'no', 'auto-off'], $message);
        $this->assertNotContains($observed, ['on', 'yes', 'auto-on', 'auto'], $message);
        $this->assertSame(self::CENTS, maybe_unserialize($row['option_value']));
        LessonPricing::reset();
        wp_cache_delete(LessonPricing::OPTION_KEY, 'options');
        $this->assertSame(self::CENTS, LessonPricing::get_instance()->all());
        $this->assertSame($row, $this->optionRow(), 'Fresh read must not alter persistence.');
        $this->dispatch($this->validPost());
        $this->assertSame($row, $this->optionRow(), 'Same-payload resave preserves storage.');
    }

    /** @dataProvider deniedPostProvider */
    public function test_nonce_or_role_rejection_preserves_raw_option(string $role, string $nonce): void
    {
        update_option(LessonPricing::OPTION_KEY, self::CENTS, false);
        $before = $this->optionRow();
        $this->become($role);
        $post = $this->validPost();
        $post['price']['private_weekday_base'] = '999.99';
        if ($nonce === 'missing') {
            unset($post[self::NONCE]);
        } elseif ($nonce === 'invalid') {
            $post[self::NONCE] = 'invalid-test-nonce';
        }
        $query = $this->dispatch($post);
        $this->assertArrayHasKey('error', $query);
        $expectedError = $role === 'subscriber'
            ? 'You do not have sufficient permissions to perform this action.'
            : 'Invalid nonce specified.';
        $this->assertSame(WP_DEBUG ? $expectedError
            : 'An unexpected error occurred while processing your request.',
            urldecode($query['error']));
        $this->assertArrayNotHasKey('success', $query);
        $this->assertSame($before, $this->optionRow(), 'Denied request changed raw option bytes.');
    }

    public function deniedPostProvider(): array
    {
        return [
            'missing nonce' => ['administrator', 'missing'],
            'invalid nonce' => ['administrator', 'invalid'],
            'subscriber with its own valid nonce' => ['subscriber', 'valid'],
        ];
    }

    public function test_page_capability_alone_does_not_bypass_card_administrator_check(): void
    {
        update_option(LessonPricing::OPTION_KEY, self::CENTS, false);
        $before = $this->optionRow();
        $this->become('subscriber');
        wp_get_current_user()->add_cap('manage_options');
        $this->assertTrue(current_user_can('manage_options'));
        $this->assertFalse(current_user_can('administrator'));
        $post = $this->validPost();
        $post['price']['private_weekday_base'] = '999.99';
        $query = $this->dispatch($post);
        $this->assertSame('lesson-pricing', $query['tab'], 'Request reached actual pricing-card dispatch.');
        $this->assertSame(WP_DEBUG
            ? 'Only administrators can perform this action.'
            : 'An error occurred while processing your request.', $query['error']);
        $this->assertArrayNotHasKey('success', $query);
        $this->assertSame($before, $this->optionRow());
    }

    /** @dataProvider invalidMemberProvider */
    public function test_invalid_member_returns_existing_error_and_preserves_all_values(string $key, string $mode): void
    {
        update_option(LessonPricing::OPTION_KEY, self::CENTS, false);
        $before = $this->optionRow();
        $this->become('administrator');
        $post = $this->validPost();
        $post['price'] = array_fill_keys(array_keys(self::PRICES), '999.99');
        if ($mode === 'missing') {
            unset($post['price'][$key]);
        } else {
            $post['price'][$key] = $mode === 'negative' ? '-0.01' : 'invalid';
        }
        $query = $this->dispatch($post);
        $this->assertSame('lesson-pricing', $query['tab']);
        $this->assertArrayHasKey('error', $query);
        if (WP_DEBUG) {
            $this->assertStringContainsString($key, $query['error']);
        } else {
            $this->assertSame('An error occurred while processing your request.', $query['error']);
        }
        $this->assertArrayNotHasKey('success', $query);
        $this->assertSame($before, $this->optionRow(), 'Invalid member must not partially save other members.');
        LessonPricing::reset();
        $this->assertSame(self::CENTS, LessonPricing::get_instance()->all());
    }

    public function invalidMemberProvider(): array
    {
        $cases = [];
        foreach (array_keys(self::PRICES) as $key) {
            foreach (['missing', 'negative', 'nonnumeric'] as $mode) {
                $cases[$key . ':' . $mode] = [$key, $mode];
            }
        }
        return $cases;
    }

    private function renderPage(): string
    {
        $initialLevel = ob_get_level();
        ob_start();
        // Keep response capture outside the buffer the permission-error path may discard.
        ob_start();
        try {
            $this->admin->render_page();
            if (ob_get_level() === $initialLevel + 2) {
                ob_end_flush();
            }
            $this->assertSame($initialLevel + 1, ob_get_level(), 'Response capture buffer must remain owned.');
            return ob_get_contents();
        } finally {
            while (ob_get_level() > $initialLevel) {
                ob_end_clean();
            }
        }
    }

    public function test_subscriber_cannot_view_pricing_card(): void
    {
        $this->become('subscriber');
        $_GET['edit_prices'] = '1';
        $before = $this->optionRow();
        $html = $this->renderPage();
        $this->assertStringContainsString('notice-error', $html);
        $this->assertStringNotContainsString('name="price[', $html);
        $this->assertStringNotContainsString('name="save_lesson_pricing"', $html);
        $this->assertSame($before, $this->optionRow());
    }

    public function test_pricing_card_has_only_approved_controls_and_read_only_view(): void
    {
        $this->become('administrator');
        update_option(LessonPricing::OPTION_KEY, self::CENTS, false);
        $before = $this->optionRow();
        $view = $this->renderPage();
        $this->assertStringContainsString('$101.11', $view);
        // The existing admin page title must not satisfy card labels.
        $this->assertPricingHeadings($view);
        $this->assertStringNotContainsString('name="price[', $view);
        $_GET['edit_prices'] = '1';
        $html = $this->renderPage();
        $this->assertPricingHeadings($html);
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//form')->length);
        $nodes = $xpath->query('//form//input[@name] | //form//button[@name] | //form//select[@name] | //form//textarea[@name]');
        $names = [];
        foreach ($nodes as $node) {
            $names[] = $node->getAttribute('name');
        }
        $expected = [self::NONCE, '_wp_http_referer', 'action', 'save_lesson_pricing'];
        foreach (array_keys(self::PRICES) as $key) {
            $expected[] = 'price[' . $key . ']';
        }
        sort($expected);
        sort($names);
        $this->assertSame($expected, $names, 'No pricing import/export/revert/audit or extra input controls.');
        $this->assertSame(8, $xpath->query('//input[@type="number" and @step="0.01" and @min="0"]')->length);
        $nonce = $xpath->query('//input[@name="' . self::NONCE . '"]')->item(0)->getAttribute('value');
        $this->assertNotFalse(wp_verify_nonce($nonce, self::ACTION));
        $manifest = include PL_PLUGIN_DIR . 'include/card-setting/manifast-management.php';
        $this->assertSame(['save_lesson_pricing'], $manifest['lesson-pricing']['action']);
        $this->assertSame($before, $this->optionRow(), 'Neither card view nor edit render may save.');
    }

    private function assertPricingHeadings(string $html): void
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($document);
        $cards = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " settings-card ")]');
        $this->assertSame(1, $cards->length, 'Pricing tab has one scoped card.');
        $headings = $xpath->query('.//h3', $cards->item(0));
        $this->assertSame(2, $headings->length);
        $this->assertSame('Private Lesson', trim($headings->item(0)->textContent));
        $this->assertSame('Household Group Lesson', trim($headings->item(1)->textContent));
        $this->assertStringNotContainsString('Private Group Lesson', $cards->item(0)->textContent);
        $this->assertStringNotContainsString('Three Days Lesson', $cards->item(0)->textContent);
    }
}

/** Stops only the final redirect, after the real WordPress/product dispatch. */
class PricingRedirectCaptured extends \RuntimeException
{
}
