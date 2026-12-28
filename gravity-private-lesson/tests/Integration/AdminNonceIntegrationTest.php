<?php

namespace Tests\Integration;

require_once dirname(__DIR__, 3) . '/skibacs-core/php/wordpress/admin-abstract.php';

/**
 * Layer 3 integration test for admin nonce & capability protection.
 *
 * Verifies that the centralized AdminAbstract nonce verification and
 * capability gating work correctly with real WordPress nonce/user APIs.
 *
 * Scenario covered:
 *  - Admin nonce protection (regression scenario 42)
 */
class AdminNonceIntegrationTest extends TestCase
{
    private TestableAdmin $admin;
    private array $savedPost;

    private const SLUG        = 'lr-lesson-admin';
    private const NONCE_FIELD = 'lr-lesson-admin_nonce';
    private const NONCE_ACTION = 'lr-lesson-admin_action';

    public function setUp(): void
    {
        parent::setUp();
        $this->savedPost = $_POST;
        $_POST = [];
        $this->admin = new TestableAdmin(self::SLUG);
    }

    public function tearDown(): void
    {
        $_POST = $this->savedPost;
        parent::tearDown();
    }

    // ── Nonce verification ───────────────────────────────────────────────────

    public function test_nonce_field_and_action_derived_from_slug(): void
    {
        $this->assertSame(self::NONCE_FIELD, $this->admin->get_nounce());
        $this->assertSame(self::NONCE_ACTION, $this->admin->get_action());
    }

    public function test_verify_nonce_rejects_when_post_field_is_missing(): void
    {
        // $_POST is empty — no nonce field at all.
        $this->assertFalse(
            $this->admin->exposedVerifyNonce(self::NONCE_FIELD, self::NONCE_ACTION)
        );
    }

    public function test_verify_nonce_rejects_invalid_token(): void
    {
        $_POST[self::NONCE_FIELD] = 'bogus-token-value';

        $this->assertFalse(
            $this->admin->exposedVerifyNonce(self::NONCE_FIELD, self::NONCE_ACTION)
        );
    }

    public function test_verify_nonce_accepts_valid_token(): void
    {
        // Generate a real WordPress nonce for the correct action.
        $_POST[self::NONCE_FIELD] = wp_create_nonce(self::NONCE_ACTION);

        $this->assertNotFalse(
            $this->admin->exposedVerifyNonce(self::NONCE_FIELD, self::NONCE_ACTION)
        );
    }

    public function test_verify_nonce_rejects_token_for_wrong_action(): void
    {
        $_POST[self::NONCE_FIELD] = wp_create_nonce('wrong-action');

        $this->assertFalse(
            $this->admin->exposedVerifyNonce(self::NONCE_FIELD, self::NONCE_ACTION)
        );
    }

    // ── Capability check ─────────────────────────────────────────────────────

    public function test_can_do_allows_administrator(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->assertTrue($this->admin->exposedCanDo());
    }

    public function test_can_do_rejects_subscriber(): void
    {
        $sub_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($sub_id);

        $this->assertFalse($this->admin->exposedCanDo());
    }

    public function test_can_do_rejects_anonymous_user(): void
    {
        wp_set_current_user(0);

        $this->assertFalse($this->admin->exposedCanDo());
    }
}

/**
 * Minimal concrete subclass of AdminAbstract for testing.
 *
 * Skips parent constructor side-effects (add_action) and exposes
 * protected security-gate methods for direct assertion.
 */
class TestableAdmin extends \core\AdminAbstract
{
    public function __construct(string $slug)
    {
        // Set fields directly — skip parent __construct to avoid add_action side-effects.
        $this->nounce = "{$slug}_nonce";
        $this->action = "{$slug}_action";
        $this->allowed_capabilities = [static::MIN_CAPABILITY_REQUIRED];
    }

    public function get_nounce(): string { return $this->nounce; }
    public function get_action(): string { return $this->action; }

    public function exposedVerifyNonce(string $nounce, string $action)
    {
        return $this->verify_nonce($nounce, $action);
    }

    public function exposedCanDo(): bool
    {
        return $this->can_do();
    }

    protected function enqueue_scripts_internal($hook) {}
    protected function render_page_internal() {}
    protected function handle_post_action_internal() {}
}
