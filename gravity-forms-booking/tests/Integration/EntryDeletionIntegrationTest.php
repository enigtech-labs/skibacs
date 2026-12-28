<?php

namespace Tests\Integration;

/**
 * Layer 3 integration test for entry deletion cascade.
 *
 * Verifies that trashing a GF entry triggers the reservation cancellation
 * flow: form_id filtering, journal_id lookup, already-cancelled guard,
 * and final unreservation via the inventory manager.
 *
 * Scenarios covered:
 *  - Entry deletion cascade (regression scenario 39)
 */
class EntryDeletionIntegrationTest extends TestCase
{
    private const FORM_ID   = 29;
    private const LODGE_ID  = 99;
    private const JOURNAL_ID_FIELD = '38';
    private const STATUS_FIELD     = '24';

    private TestableEntryDeletionBooking $booking;

    public function setUp(): void
    {
        parent::setUp();

        \GFAPI::reset();

        $session = new \stdClass();
        $session->form_id = self::FORM_ID;
        $session->config  = [
            'winter_booking' => [
                'form_id'      => self::FORM_ID,
                'finger_print' => 'entry-del-fp',
                'fid_map'      => [],
            ],
        ];
        $session->lodge_room_inventory_manager = $this->manager;

        // Add helper for session->get_lodge_room_inventory_manager()
        $this->booking = new TestableEntryDeletionBooking($session, self::FORM_ID, self::LODGE_ID);
    }

    public function tearDown(): void
    {
        \GFAPI::reset();
        parent::tearDown();
    }

    // ── Scenario 39a: successful unreservation on trash ──────────────────────

    public function test_trash_entry_triggers_unreservation(): void
    {
        // Seed inventory and reserve
        $this->seedRoomSpec(self::LODGE_ID, 'Standard', 4, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-01', 10);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-02', 10);

        $admin = wp_get_current_user();
        $journal_id = $this->manager->reserve(
            self::LODGE_ID, 'Standard',
            '2025-03-01', '2025-03-03', 1, $admin->user_login, 101, 'test'
        );

        // Verify inventory decremented
        $this->assertEquals(9, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-01'));
        $this->assertEquals(9, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-02'));

        // Stub GFAPI to return the entry with journal_id
        \GFAPI::$next_entry = [
            'id'                    => 101,
            'form_id'               => (string) self::FORM_ID,
            self::JOURNAL_ID_FIELD  => $journal_id,
            self::STATUS_FIELD      => 'active',
        ];

        // Trigger cascade via handle_entries_deleted_or_trashed (bulk trash)
        $this->booking->handle_entries_deleted_or_trashed([101], 'trash');

        // Verify unreservation restored inventory
        $this->assertEquals(10, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-01'));
        $this->assertEquals(10, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-02'));

        // Verify cancellation journal entry
        $this->assertEquals(1, $this->countReservationJournalRows(self::LODGE_ID, 'cancel'));
    }

    // ── Scenario 39b: wrong form_id skips unreservation ──────────────────────

    public function test_trash_entry_with_wrong_form_id_is_ignored(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Standard', 4, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-01', 10);

        $admin = wp_get_current_user();
        $journal_id = $this->manager->reserve(
            self::LODGE_ID, 'Standard',
            '2025-03-01', '2025-03-02', 1, $admin->user_login, 201, 'test'
        );

        // Entry belongs to a different form
        \GFAPI::$next_entry = [
            'id'                    => 201,
            'form_id'               => '999',
            self::JOURNAL_ID_FIELD  => $journal_id,
            self::STATUS_FIELD      => 'active',
        ];

        $this->booking->handle_entries_deleted_or_trashed([201], 'trash');

        // Inventory should NOT be restored (form_id doesn't match)
        $this->assertEquals(9, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-01'));
    }

    // ── Scenario 39c: already-cancelled entry is skipped ─────────────────────

    public function test_trash_already_cancelled_entry_is_skipped(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Standard', 4, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-01', 10);

        $admin = wp_get_current_user();
        $journal_id = $this->manager->reserve(
            self::LODGE_ID, 'Standard',
            '2025-03-01', '2025-03-02', 1, $admin->user_login, 301, 'test'
        );

        // Entry is already cancelled
        \GFAPI::$next_entry = [
            'id'                    => 301,
            'form_id'               => (string) self::FORM_ID,
            self::JOURNAL_ID_FIELD  => $journal_id,
            self::STATUS_FIELD      => 'cancelled',
        ];

        $this->booking->handle_entries_deleted_or_trashed([301], 'trash');

        // Inventory should stay decremented (double-cancel blocked)
        $this->assertEquals(9, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-01'));
    }

    // ── Scenario 39d: non-trash status is ignored ────────────────────────────

    public function test_non_trash_status_is_ignored(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Standard', 4, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-01', 10);

        $admin = wp_get_current_user();
        $journal_id = $this->manager->reserve(
            self::LODGE_ID, 'Standard',
            '2025-03-01', '2025-03-02', 1, $admin->user_login, 401, 'test'
        );

        \GFAPI::$next_entry = [
            'id'                    => 401,
            'form_id'               => (string) self::FORM_ID,
            self::JOURNAL_ID_FIELD  => $journal_id,
            self::STATUS_FIELD      => 'active',
        ];

        // Pass 'active' instead of 'trash' — should be ignored
        $this->booking->handle_entries_deleted_or_trashed([401], 'active');

        // Inventory should stay decremented
        $this->assertEquals(9, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-01'));
    }

    // ── Scenario 39e: property update to trash triggers cascade ──────────────

    public function test_property_update_to_trash_triggers_unreservation(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Standard', 4, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-01', 10);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-02', 10);

        $admin = wp_get_current_user();
        $journal_id = $this->manager->reserve(
            self::LODGE_ID, 'Standard',
            '2025-03-01', '2025-03-03', 1, $admin->user_login, 501, 'test'
        );

        \GFAPI::$next_entry = [
            'id'                    => 501,
            'form_id'               => (string) self::FORM_ID,
            self::JOURNAL_ID_FIELD  => $journal_id,
            self::STATUS_FIELD      => 'active',
        ];

        // Trigger via property update (status → trash)
        $this->booking->handle_entry_property_updated(501, 'status', 'trash');

        // Verify unreservation restored inventory
        $this->assertEquals(10, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-01'));
        $this->assertEquals(10, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-02'));
    }

    // ── Scenario 39f: missing journal_id skips cascade ───────────────────────

    public function test_entry_without_journal_id_is_skipped(): void
    {
        $this->seedRoomSpec(self::LODGE_ID, 'Standard', 4, 2);
        $this->seedInventoryRow(self::LODGE_ID, 'Standard', '2025-03-01', 10);

        $admin = wp_get_current_user();
        $journal_id = $this->manager->reserve(
            self::LODGE_ID, 'Standard',
            '2025-03-01', '2025-03-02', 1, $admin->user_login, 601, 'test'
        );

        // Entry has no journal_id
        \GFAPI::$next_entry = [
            'id'                    => 601,
            'form_id'               => (string) self::FORM_ID,
            self::JOURNAL_ID_FIELD  => '',
            self::STATUS_FIELD      => 'active',
        ];

        $this->booking->handle_entries_deleted_or_trashed([601], 'trash');

        // Inventory should stay decremented (no journal_id → skip)
        $this->assertEquals(9, $this->getAvailableRooms(self::LODGE_ID, 'Standard', '2025-03-01'));
    }
}

/**
 * Concrete subclass of GravityBooking for testing entry deletion cascade.
 *
 * Bypasses the full constructor chain to avoid PricingStructure → BookingSession
 * dependency. Directly sets the fields needed for maybe_cancel_reservation_on_trash().
 */
class TestableEntryDeletionBooking extends \GravityBooking
{
    public function __construct($session, int $form_id, int $lodge_id)
    {
        // Skip parent constructor entirely — avoid pricing/session dependencies
        $this->session = $session;
        $this->form_id = $form_id;
        $this->lodge_id = $lodge_id;
    }

    protected function get_lodge_id(): int
    {
        return $this->lodge_id;
    }

    protected function getFieldIdMap(): array
    {
        return [
            'journal_id' => '38',
            'status'     => '24',
            'email'      => '76',
            'total'      => '64',
        ];
    }

    protected function getPersonFieldIdMap(): array
    {
        return [];
    }

    public function handle_entry_deletion($entry_id)
    {
        $field_ids = $this->getFieldIdMap();
        $entry = \GFAPI::get_entry($entry_id);
        $journal_id = rgar($entry, $field_ids['journal_id']);
        $inventory_manager = $this->session->lodge_room_inventory_manager;
        $requester_id = wp_get_current_user()->user_login;
        return $inventory_manager->unreserve($requester_id, $journal_id);
    }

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
    public function enqueue_scripts(): void {}

    // GravityBooking abstract methods
    protected function handle_form_pre_rendering_page3($form) { return $form; }
    protected function compose_confirmation_message($entry, $template): string { return ''; }
    protected function validate_page1($vr, $fm) { return $vr; }
    protected function validate_page2($vr, $fm) { return $vr; }
    protected function validate_page3($vr, $fm) { return $vr; }
    protected function rereserve_room($vr, $fm) { return $vr; }
}
