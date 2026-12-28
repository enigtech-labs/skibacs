<?php

namespace Tests\Integration;

/**
 * Layer 3 integration test for Gravity Forms hook chain registration.
 *
 * Verifies that constructing a GravityAbstract subclass with a matching
 * REQUEST_URI fingerprint registers the expected WordPress filter/action
 * hooks for the booking plugin.
 *
 * Scenario covered:
 *  - GF submission hook chain (regression scenario 37)
 */
class GravityFormsHooksIntegrationTest extends TestCase
{
    private const FORM_ID = 29;
    private const FINGERPRINT = 'test-booking-fp';

    private const CONFIG = [
        'winter_booking' => [
            'form_id'      => self::FORM_ID,
            'finger_print' => self::FINGERPRINT,
            'fid_map'      => [],
        ],
    ];

    private string $savedRequestUri;

    public function setUp(): void
    {
        parent::setUp();

        $this->savedRequestUri = $_SERVER['REQUEST_URI'] ?? '';
        $_SERVER['REQUEST_URI'] = '/some-page/' . self::FINGERPRINT . '/';

        $session = new \stdClass();
        $session->form_id = self::FORM_ID;
        $session->config = self::CONFIG;

        new TestableBookingGravity($session, 'winter_booking');
    }

    public function tearDown(): void
    {
        $_SERVER['REQUEST_URI'] = $this->savedRequestUri;
        parent::tearDown();
    }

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
            'notification'          => ['filter', "gform_notification_{$fid}"],
            'admin_pre_render'      => ['filter', "gform_admin_pre_render_{$fid}"],
            'entry_pre_update'      => ['filter', "gform_entry_pre_update"],
            'after_update_entry'    => ['action', "gform_after_update_entry_{$fid}"],
            'pre_render'            => ['filter', "gform_pre_render_{$fid}"],
            'pre_validation'        => ['filter', "gform_pre_validation_{$fid}"],
            'validation'            => ['filter', "gform_validation_{$fid}"],
            'pre_submission'        => ['action', "gform_pre_submission_{$fid}"],
            'after_submission'      => ['action', "gform_after_submission_{$fid}"],
            'pre_submission_filter' => ['filter', "gform_pre_submission_filter_{$fid}"],
            'confirmation'          => ['filter', "gform_confirmation_{$fid}"],
            'delete_entry'          => ['action', "gform_delete_entry"],
        ];
    }
}

/**
 * Minimal concrete subclass of booking GravityAbstract for testing hook registration.
 */
class TestableBookingGravity extends \skibacs\lodge\core\GravityAbstract
{
    public function handle_admin_pre_rendering($form) { return $form; }
    public function handle_pre_rendering($form) { return $form; }
    public function handle_pre_validation($form) { return $form; }
    public function handle_validation($vr) { return $vr; }
    public function handle_pre_submission($form) {}
    public function handle_post_submission($entry, $form) {}
    public function handle_pre_submission_filter($form) { return $form; }
    public function handle_confirmation($c, $f, $e, $a) { return $c; }
    public function handle_notification($n, $f, $e) { return $n; }
    public function handle_pre_update($entry, $orig) { return $entry; }
    public function handle_post_update($form, $eid, $orig) {}
    public function handle_entry_deletion($eid) {}
    public function enqueue_scripts(): void {}
}
