<?php

namespace Tests\Integration;

/**
 * Layer 3 integration test for Gravity Forms hook chain registration.
 *
 * Verifies that constructing GravityPrivateLessonRegistration with a matching
 * REQUEST_URI fingerprint registers the expected WordPress filter/action
 * hooks, and that key hooks execute correctly with minimal form data.
 *
 * Scenarios covered:
 *  - GF submission hook chain (regression scenario 38)
 *  - Confirmation variable replacement (regression scenario 43)
 */
class GravityFormsHooksIntegrationTest extends TestCase
{
    private const FORM_ID = 99;
    private const FINGERPRINT = 'test-lesson-fp';

    private const CONFIG = [
        'private-lesson-registration' => [
            'form_id'         => self::FORM_ID,
            'finger_print'    => self::FINGERPRINT,
            'fid_map'         => [],
            'role_attributes' => [
                'member' => [
                    'pricing_tier'   => 'member',
                    'max_group_size' => 6,
                ],
                'guest' => [
                    'pricing_tier'   => 'guest',
                    'max_group_size' => 2,
                ],
            ],
        ],
    ];

    private string $savedRequestUri;
    private \skibacs\coaching\GravityPrivateLessonRegistration $sut;

    public function setUp(): void
    {
        parent::setUp();

        // Make is_gravity_request() return true.
        $this->savedRequestUri = $_SERVER['REQUEST_URI'] ?? '';
        $_SERVER['REQUEST_URI'] = '/some-page/' . self::FINGERPRINT . '/';

        $session = new \stdClass();
        $session->form_id = self::FORM_ID;
        $session->config = self::CONFIG;
        $session->fields = new \skibacs\coaching\core\FieldMetaCollection(self::CONFIG['private-lesson-registration']['fid_map']);

        $this->sut = new \skibacs\coaching\GravityPrivateLessonRegistration($session);
    }

    public function tearDown(): void
    {
        $_SERVER['REQUEST_URI'] = $this->savedRequestUri;
        parent::tearDown();
    }

    // ── Hook registration ────────────────────────────────────────────────────

    /**
     * @dataProvider hookProvider
     */
    public function test_hook_is_registered(string $type, string $tag): void
    {
        if ($type === 'filter') {
            $this->assertNotFalse(has_filter($tag), "Filter '{$tag}' should be registered");
        } else {
            $this->assertNotFalse(has_action($tag), "Action '{$tag}' should be registered");
        }
    }

    public function hookProvider(): array
    {
        $fid = self::FORM_ID;
        return [
            'notification'       => ['filter', "gform_notification_{$fid}"],
            'admin_pre_render'   => ['filter', "gform_admin_pre_render_{$fid}"],
            'entry_pre_update'   => ['filter', "gform_entry_pre_update"],
            'after_update_entry' => ['action', "gform_after_update_entry_{$fid}"],
            'pre_render'         => ['filter', "gform_pre_render_{$fid}"],
            'pre_validation'     => ['filter', "gform_pre_validation_{$fid}"],
            'validation'         => ['filter', "gform_validation_{$fid}"],
            'pre_submission'     => ['action', "gform_pre_submission_{$fid}"],
            'after_submission'   => ['action', "gform_after_submission_{$fid}"],
            'pre_submission_filter' => ['filter', "gform_pre_submission_filter_{$fid}"],
            'confirmation'       => ['filter', "gform_confirmation_{$fid}"],
            'delete_entry'       => ['action', "gform_delete_entry"],
        ];
    }

    // ── Confirmation variable replacement (scenario 43) ──────────────────────

    public function test_confirmation_replaces_confirmation_number(): void
    {
        $confirmation = 'Your confirmation number is {confirmation_number}.';
        $form = ['id' => self::FORM_ID, 'fields' => []];
        $entry = ['id' => '42', 'form_id' => self::FORM_ID];

        $result = apply_filters("gform_confirmation_" . self::FORM_ID, $confirmation, $form, $entry, false);

        // {confirmation_number} should be replaced with the entry ID.
        $this->assertStringNotContainsString('{confirmation_number}', $result);
        $this->assertStringContainsString('42', $result);
    }

    public function test_confirmation_preserves_text_without_variables(): void
    {
        $confirmation = 'Thank you for your registration.';
        $form = ['id' => self::FORM_ID, 'fields' => []];
        $entry = ['id' => '42', 'form_id' => self::FORM_ID];

        $result = apply_filters("gform_confirmation_" . self::FORM_ID, $confirmation, $form, $entry, false);

        $this->assertSame('Thank you for your registration.', $result);
    }
}
