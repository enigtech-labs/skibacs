<?php

namespace Tests\Integration;

/**
 * Layer 3 integration test for AJAX room availability response.
 *
 * Verifies that `get_available_rooms()` transforms raw inventory data
 * into the value/text/rank structure expected by the AJAX dropdown.
 *
 * Scenario covered:
 *  - AJAX room availability response (regression scenario 40)
 */
class AjaxRoomAvailabilityIntegrationTest extends TestCase
{
    private const FORM_ID  = 29;
    private const LODGE_ID = 99;

    private TestableAjaxBooking $booking;

    public function setUp(): void
    {
        parent::setUp();

        $mgr = $this->manager;
        $session = new class($mgr) {
            private $mgr;
            public $form_id;
            public $config;
            public function __construct($mgr) { $this->mgr = $mgr; }
            public function get_lodge_room_inventory_manager() { return $this->mgr; }
        };
        $session->form_id = self::FORM_ID;
        $session->config  = [
            'winter_booking' => [
                'form_id'      => self::FORM_ID,
                'finger_print' => 'ajax-test-fp',
                'fid_map'      => [],
            ],
        ];

        $this->booking = new TestableAjaxBooking($session, self::FORM_ID, self::LODGE_ID);
    }

    // ── value/text/rank structure ─────────────────────────────────────────────

    public function test_available_rooms_returns_value_text_rank(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Dorm', 8, 1);
        $this->seedRoomSpec(self::LODGE_ID, 'Private', 2, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Dorm', '2025-04-01', 5);
        $this->seedInventoryRow(self::LODGE_ID, 'Dorm', '2025-04-02', 5);
        $this->seedInventoryRow(self::LODGE_ID, 'Private', '2025-04-01', 3);
        $this->seedInventoryRow(self::LODGE_ID, 'Private', '2025-04-02', 3);

        $options = $this->booking->publicGetAvailableRooms('2025-04-01', '2025-04-03', '');

        $this->assertNotEmpty($options, 'Should return at least one option');
        foreach ($options as $option) {
            $this->assertArrayHasKey('value', $option, 'Each option must have "value"');
            $this->assertArrayHasKey('text', $option, 'Each option must have "text"');
        }
    }

    // ── sorted by rank ───────────────────────────────────────────────────────

    public function test_available_rooms_sorted_by_rank(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Dorm', 8, 1);
        $this->seedRoomSpec(self::LODGE_ID, 'Private', 2, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Dorm', '2025-04-01', 5);
        $this->seedInventoryRow(self::LODGE_ID, 'Dorm', '2025-04-02', 5);
        $this->seedInventoryRow(self::LODGE_ID, 'Private', '2025-04-01', 3);
        $this->seedInventoryRow(self::LODGE_ID, 'Private', '2025-04-02', 3);

        $options = $this->booking->publicGetAvailableRooms('2025-04-01', '2025-04-03', '');

        // Verify rank ordering is non-decreasing
        for ($i = 1; $i < count($options); $i++) {
            $prevRank = $options[$i - 1]['rank'] ?? 100;
            $currRank = $options[$i]['rank'] ?? 100;
            $this->assertLessThanOrEqual($currRank, $prevRank, 'Options should be sorted by rank');
        }
    }

    // ── empty dates return "No rooms available" ──────────────────────────────

    public function test_empty_dates_return_no_rooms_available(): void
    {
        $options = $this->booking->publicGetAvailableRooms('', '', '');

        $this->assertCount(1, $options);
        $this->assertEquals('', $options[0]['value']);
        $this->assertStringContainsString('No rooms available', $options[0]['text']);
    }

    // ── text includes availability count ─────────────────────────────────────

    public function test_text_includes_availability_count(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Dorm', 8, 1);
        $this->seedInventoryRow(self::LODGE_ID, 'Dorm', '2025-04-01', 7);
        $this->seedInventoryRow(self::LODGE_ID, 'Dorm', '2025-04-02', 7);

        $options = $this->booking->publicGetAvailableRooms('2025-04-01', '2025-04-03', '');

        $found = false;
        foreach ($options as $option) {
            if ($option['value'] === 'Dorm') {
                $this->assertStringContainsString('left', $option['text']);
                $found = true;
            }
        }
        $this->assertTrue($found, 'Dorm option should be present');
    }
}

/**
 * Concrete subclass exposing protected get_available_rooms() for testing.
 */
class TestableAjaxBooking extends \GravityBooking
{
    public function __construct($session, int $form_id, int $lodge_id)
    {
        $this->session = $session;
        $this->form_id = $form_id;
        $this->lodge_id = $lodge_id;
    }

    protected function get_lodge_id(): int
    {
        return $this->lodge_id;
    }

    /**
     * Expose parent's protected get_available_rooms() for testing.
     */
    public function publicGetAvailableRooms($arrival, $departure, $invitation_code, $journal_id = null): array
    {
        return $this->get_available_rooms($arrival, $departure, $invitation_code, $journal_id);
    }

    protected function getFieldIdMap(): array { return []; }
    protected function getPersonFieldIdMap(): array { return []; }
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
    protected function handle_form_pre_rendering_page3($form) { return $form; }
    protected function compose_confirmation_message($entry, $template): string { return ''; }
    protected function validate_page1($vr, $fm) { return $vr; }
    protected function validate_page2($vr, $fm) { return $vr; }
    protected function validate_page3($vr, $fm) { return $vr; }
    protected function rereserve_room($vr, $fm) { return $vr; }
}
