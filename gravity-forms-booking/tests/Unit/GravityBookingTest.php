<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Minimal concrete subclass of GravityBooking for testing pure-logic methods.
 *
 * The parent GravityAbstract constructor requires a session and config.
 * We bypass it by providing a mock session with the minimum needed config,
 * and stub all WP functions the constructor calls (add_filter, add_action).
 */
class TestableGravityBooking extends \GravityBooking
{
    public function __construct($session, $lodge_id = 99)
    {
        $this->lodge_id = $lodge_id;
        // Skip GravityAbstract constructor entirely — we set required props directly
    }

    // ---- Expose protected methods for testing ----
    public function exposeGetPersonType(string $childOrAdult): string
    {
        return parent::getPersonType($childOrAdult);
    }

    public function exposeGetToday(): string
    {
        return parent::getToday();
    }

    public function exposeCalculateDiscountValue($total, $subtotal, $adjustment)
    {
        return $this->_calculate_disacount_value($total, $subtotal, $adjustment);
    }

    public function exposeGetAvailableRooms(string $arrival, string $departure, string $invitationCode, $journalId = null): array
    {
        return parent::get_available_rooms($arrival, $departure, $invitationCode, $journalId);
    }

    public function exposeGetRoomInventory(string $arrival, string $departure, string $invitationCode, $journalId = null): array
    {
        return parent::get_room_inventory($arrival, $departure, $invitationCode, $journalId);
    }

    public function exposeGetLodgeId(): int
    {
        return parent::get_lodge_id();
    }

    // Set session for tests that need inventory manager access
    public function setSession($session): void
    {
        $this->session = $session;
    }

    // ---- Expose GravityAbstract protected methods for testing ----
    public function exposeUpdateIsValid(array $validationResult): array
    {
        return $this->update_is_valid($validationResult);
    }

    public function exposeLogFailedFields(array $fieldMap): void
    {
        $this->log_failed_fields($fieldMap);
    }

    public function exposeGetFieldMap(array $form): array
    {
        return $this->get_field_map($form);
    }

    public function exposeGetFidMap(): array
    {
        return $this->get_fid_map();
    }

    public function exposeGetConfig(): array
    {
        return $this->get_config();
    }

    public function setConfig(array $config): void
    {
        // Access private property via reflection
        $ref = new \ReflectionClass(\skibacs\lodge\core\GravityAbstract::class);
        $prop = $ref->getProperty('config');
        $prop->setAccessible(true);
        $prop->setValue($this, $config);
    }

    public function setFormId(int $formId): void
    {
        $this->form_id = $formId;
    }

    public function setUrlFingerprint(string $fp): void
    {
        $ref = new \ReflectionClass(\skibacs\lodge\core\GravityAbstract::class);
        $prop = $ref->getProperty('url_fingerprint');
        $prop->setAccessible(true);
        $prop->setValue($this, $fp);
    }

    public function exposeIsGravityRequest(): bool
    {
        return $this->is_gravity_request();
    }

    // ---- Satisfy abstract methods ----
    private $fieldIdMap = [];
    protected function getFieldIdMap(): array { return $this->fieldIdMap; }
    public function setFieldIdMap(array $map): void { $this->fieldIdMap = $map; }
    private $personFieldIdMap = [];
    protected function getPersonFieldIdMap(): array { return $this->personFieldIdMap; }
    public function setPersonFieldIdMap(array $map): void { $this->personFieldIdMap = $map; }
    protected function handle_form_pre_rendering_page3($form) { $form['payment_rendered'] = true; return $form; }
    protected function compose_confirmation_message($entry, $template): string { return $template; }
    protected function validate_page1($validation_result, $field_map) { return $validation_result; }
    protected function validate_page2($validation_result, $field_map) { return $validation_result; }
    protected function validate_page3($validation_result, $field_map) { return $validation_result; }
    protected function rereserve_room($validation_result, $field_map) { return $validation_result; }

    public function exposeComposeNote(): string { return $this->compose_note(); }

    public function exposeMaybeCancelReservationOnTrash(int $entryId, string $source): void
    {
        $this->maybe_cancel_reservation_on_trash($entryId, $source);
    }

    public function exposeHandleEntriesDeletedOrTrashed(array $ids, string $status): void
    {
        $this->handle_entries_deleted_or_trashed($ids, $status);
    }

    public function exposeHandleEntryPropertyUpdated($entryId, $propName, $value): void
    {
        $this->handle_entry_property_updated($entryId, $propName, $value);
    }

    public function exposeHandlePreUpdate(array $entry, array $original): array
    {
        return $this->handle_pre_update($entry, $original);
    }

    public function exposeGetRoomSpecifications(): array
    {
        return $this->getRoomSpecifications();
    }

    public function exposeGetPartyMembers($entry = null): array
    {
        // Reset cached partyMembers
        $ref = new \ReflectionClass(\GravityBooking::class);
        $prop = $ref->getProperty('partyMembers');
        $prop->setAccessible(true);
        $prop->setValue($this, null);
        return $this->get_party_members($entry);
    }
}

/**
 * Unit tests for pure-logic methods in GravityBooking.
 *
 * These methods are independent of WordPress/GravityForms and can be
 * tested in isolation:
 *  - getPersonType()            — adult/child classification
 *  - _calculate_disacount_value — discount math using to_float
 *  - get_available_rooms()      — room option mapping and sorting
 *  - get_room_inventory()       — room summary aggregation
 *  - getToday()                 — timezone-aware date
 *
 * @see include/gf-booking.php
 */
class GravityBookingTest extends TestCase
{
    private function makeBooking(int $lodgeId = 99): TestableGravityBooking
    {
        return new TestableGravityBooking(null, $lodgeId);
    }

    public function test_payment_rendering_follows_adjustment_page(): void
    {
        $booking = $this->makeBooking();
        $booking->setFieldIdMap(['adjustment' => 86]);
        $form = ['id' => 42, 'fields' => [(object) ['id' => 86, 'pageNumber' => 4]]];

        \GFFormDisplay::$submission[42] = ['page_number' => 3];
        $this->assertArrayNotHasKey('payment_rendered', $booking->handle_pre_rendering($form));

        \GFFormDisplay::$submission[42] = ['page_number' => 4];
        $this->assertTrue($booking->handle_pre_rendering($form)['payment_rendered']);
    }

    // ------------------------------------------------------------------
    // getPersonType()
    // ------------------------------------------------------------------

    /** @dataProvider personTypeProvider */
    public function test_getPersonType(string $input, string $expected): void
    {
        $booking = $this->makeBooking();
        $this->assertSame($expected, $booking->exposeGetPersonType($input));
    }

    public function personTypeProvider(): array
    {
        return [
            'adult lowercase'      => ['adult', 'adult'],
            'adult uppercase'      => ['Adult', 'adult'],
            'adult mixed'          => ['ADULT', 'adult'],
            '18+'                  => ['18+', 'adult'],
            'child'                => ['child', 'child'],
            'Child uppercase'      => ['Child', 'child'],
            'minor'                => ['minor', 'child'],
            'empty'                => ['', 'child'],
            'teen'                 => ['teen', 'child'],
            '17'                   => ['17', 'child'],
        ];
    }

    // ------------------------------------------------------------------
    // _calculate_disacount_value()
    // ------------------------------------------------------------------

    public function test_discount_value_positive_when_total_more_than_subtotal(): void
    {
        $booking = $this->makeBooking();
        // total=150, subtotal=100, adjustment=10 => 150-100+10 = 60
        $this->assertEqualsWithDelta(60.0, $booking->exposeCalculateDiscountValue(150, 100, 10), 0.01);
    }

    public function test_discount_value_negative_when_total_less_than_subtotal(): void
    {
        $booking = $this->makeBooking();
        // total=80, subtotal=100, adjustment=0 => 80-100+0 = -20
        $this->assertEqualsWithDelta(-20.0, $booking->exposeCalculateDiscountValue(80, 100, 0), 0.01);
    }

    public function test_discount_value_with_currency_strings(): void
    {
        $booking = $this->makeBooking();
        // format_currency returns strings like "$1,234.56" or "($42.50)"
        $result = $booking->exposeCalculateDiscountValue('$150.00', '$100.00', '$10.00');
        $this->assertEqualsWithDelta(60.0, $result, 0.01);
    }

    public function test_discount_value_zero(): void
    {
        $booking = $this->makeBooking();
        $this->assertEqualsWithDelta(0.0, $booking->exposeCalculateDiscountValue(100, 100, 0), 0.01);
    }

    // ------------------------------------------------------------------
    // get_lodge_id()
    // ------------------------------------------------------------------

    public function test_get_lodge_id_returns_constructor_value(): void
    {
        $booking = $this->makeBooking(42);
        $this->assertSame(42, $booking->exposeGetLodgeId());
    }

    // ------------------------------------------------------------------
    // getToday()
    // ------------------------------------------------------------------

    public function test_getToday_returns_valid_date_format(): void
    {
        $booking = $this->makeBooking();
        $today = $booking->exposeGetToday();
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $today);
    }

    // ------------------------------------------------------------------
    // get_available_rooms() — mapping and sorting logic
    // ------------------------------------------------------------------

    public function test_get_available_rooms_returns_no_rooms_available_when_dates_empty(): void
    {
        $booking = $this->makeBooking();
        $result = $booking->exposeGetAvailableRooms('', '', '');
        $this->assertCount(1, $result);
        $this->assertSame('', $result[0]['value']);
        $this->assertSame('No rooms available', $result[0]['text']);
    }

    public function test_get_available_rooms_maps_and_sorts_by_rank(): void
    {
        $inventoryMgr = Mockery::mock(\LodgeRoomInventoryManagerShimLayer::class);
        $inventoryMgr->shouldReceive('get_available_rooms')
            ->once()
            ->andReturn([
                (object) ['type' => 'Deluxe',   'available_rooms' => 2, 'extra' => ['rank' => 50, 'alias' => 'Deluxe Suite']],
                (object) ['type' => 'Standard', 'available_rooms' => 5, 'extra' => ['rank' => 10]],
                (object) ['type' => 'Hostel',   'available_rooms' => 8, 'extra' => []],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $result = $booking->exposeGetAvailableRooms('2025-11-01', '2025-11-03', 'INV123');

        // Sorted by rank: Standard(10), Deluxe(50), Hostel(100-default)
        $this->assertCount(3, $result);
        $this->assertSame('Standard', $result[0]['value']);
        $this->assertSame('Standard (5 left)', $result[0]['text']);

        $this->assertSame('Deluxe', $result[1]['value']);
        $this->assertSame('Deluxe Suite (2 left)', $result[1]['text']);

        $this->assertSame('Hostel', $result[2]['value']);
        $this->assertSame('Hostel (8 left)', $result[2]['text']);
        $this->assertSame(100, $result[2]['rank']); // default rank
    }

    public function test_get_available_rooms_uses_cancellation_when_journal_id_given(): void
    {
        $inventoryMgr = Mockery::mock(\LodgeRoomInventoryManagerShimLayer::class);
        $inventoryMgr->shouldReceive('get_available_rooms_with_cancellation')
            ->once()
            ->with(99, '2025-11-01', '2025-11-03', 42, 'INV')
            ->andReturn([
                (object) ['type' => 'Standard', 'available_rooms' => 3, 'extra' => []],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $result = $booking->exposeGetAvailableRooms('2025-11-01', '2025-11-03', 'INV', 42);
        $this->assertCount(1, $result);
        $this->assertSame('Standard', $result[0]['value']);
    }

    public function test_get_available_rooms_handles_array_rooms(): void
    {
        $inventoryMgr = Mockery::mock(\LodgeRoomInventoryManagerShimLayer::class);
        $inventoryMgr->shouldReceive('get_available_rooms')
            ->once()
            ->andReturn([
                ['type' => 'Cabin', 'available_rooms' => 1, 'extra' => ['alias' => 'Log Cabin']],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $result = $booking->exposeGetAvailableRooms('2025-11-01', '2025-11-02', '');
        $this->assertSame('Log Cabin (1 left)', $result[0]['text']);
    }

    // ------------------------------------------------------------------
    // get_room_inventory() — summarization logic
    // ------------------------------------------------------------------

    public function test_get_room_inventory_returns_empty_when_dates_missing(): void
    {
        $booking = $this->makeBooking();
        $this->assertSame([], $booking->exposeGetRoomInventory('', '2025-11-03', ''));
        $this->assertSame([], $booking->exposeGetRoomInventory('2025-11-01', '', ''));
    }

    public function test_get_room_inventory_summarizes_by_type(): void
    {
        $inventoryMgr = Mockery::mock(\LodgeRoomInventoryManagerShimLayer::class);
        $inventoryMgr->shouldReceive('get_available_rooms')
            ->once()
            ->andReturn([
                (object) ['type' => 'Standard', 'available_rooms' => 3, 'extra' => []],
                (object) ['type' => 'Standard', 'available_rooms' => 2, 'extra' => []],
                (object) ['type' => 'Deluxe',   'available_rooms' => 1, 'extra' => []],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $result = $booking->exposeGetRoomInventory('2025-11-01', '2025-11-03', '');

        $this->assertCount(2, $result);

        // Standard should be summed: 3 + 2 = 5
        $standard = array_filter($result, fn($r) => $r['type'] === 'Standard');
        $this->assertSame(5, array_values($standard)[0]['available_rooms']);

        // Deluxe stays at 1
        $deluxe = array_filter($result, fn($r) => $r['type'] === 'Deluxe');
        $this->assertSame(1, array_values($deluxe)[0]['available_rooms']);
    }

    public function test_get_room_inventory_handles_array_rooms(): void
    {
        $inventoryMgr = Mockery::mock(\LodgeRoomInventoryManagerShimLayer::class);
        $inventoryMgr->shouldReceive('get_available_rooms')
            ->once()
            ->andReturn([
                ['type' => 'Cabin', 'available_rooms' => 4],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $result = $booking->exposeGetRoomInventory('2025-11-01', '2025-11-03', '');
        $this->assertCount(1, $result);
        $this->assertSame('Cabin', $result[0]['type']);
        $this->assertSame(4, $result[0]['available_rooms']);
    }

    // ------------------------------------------------------------------
    // handle_confirmation() — string vs non-string
    // ------------------------------------------------------------------

    public function test_handle_confirmation_passes_through_non_string(): void
    {
        $booking = $this->makeBooking();
        $confirmation = ['redirect' => 'https://example.com'];
        $result = $booking->handle_confirmation($confirmation, [], [], false);
        $this->assertSame($confirmation, $result);
    }

    // ------------------------------------------------------------------
    // handle_pre_submission_filter() — returns form with dropdown labels
    // ------------------------------------------------------------------

    public function test_handle_pre_submission_filter_returns_form(): void
    {
        $booking = $this->makeBooking();
        $form = ['id' => 1, 'fields' => []];
        $result = $booking->handle_pre_submission_filter($form);
        $this->assertSame($form, $result);
    }

    // ------------------------------------------------------------------
    // handle_entries_deleted_or_trashed() — branching
    // ------------------------------------------------------------------

    public function test_handle_entries_deleted_or_trashed_ignores_non_trash(): void
    {
        $booking = $this->makeBooking();
        // Should not throw or call anything for 'active' status
        $booking->handle_entries_deleted_or_trashed([1, 2], 'active');
        $this->assertTrue(true);
    }

    public function test_handle_entries_deleted_or_trashed_ignores_empty_entries(): void
    {
        $booking = $this->makeBooking();
        $booking->handle_entries_deleted_or_trashed([], 'trash');
        $this->assertTrue(true);
    }

    public function test_handle_entries_deleted_or_trashed_ignores_non_array(): void
    {
        $booking = $this->makeBooking();
        $booking->handle_entries_deleted_or_trashed(null, 'trash');
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // handle_entry_property_updated() — branching
    // ------------------------------------------------------------------

    public function test_handle_entry_property_updated_ignores_non_status_property(): void
    {
        $booking = $this->makeBooking();
        $booking->handle_entry_property_updated(1, 'is_starred', '1');
        $this->assertTrue(true);
    }

    public function test_handle_entry_property_updated_ignores_non_trash_value(): void
    {
        $booking = $this->makeBooking();
        $booking->handle_entry_property_updated(1, 'status', 'active');
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // get_available_rooms() — same-rank sorting (alphabetical tiebreak)
    // ------------------------------------------------------------------

    public function test_get_available_rooms_sorts_alphabetically_on_rank_tie(): void
    {
        $inventoryMgr = Mockery::mock(\LodgeRoomInventoryManagerShimLayer::class);
        $inventoryMgr->shouldReceive('get_available_rooms')
            ->once()
            ->andReturn([
                (object) ['type' => 'Zebra',   'available_rooms' => 1, 'extra' => ['rank' => 10]],
                (object) ['type' => 'Alpha',   'available_rooms' => 2, 'extra' => ['rank' => 10]],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $result = $booking->exposeGetAvailableRooms('2025-11-01', '2025-11-03', '');

        // Same rank → alphabetical by text
        $this->assertSame('Alpha', $result[0]['value']);
        $this->assertSame('Zebra', $result[1]['value']);
    }

    // ------------------------------------------------------------------
    // GravityAbstract: update_is_valid()
    // ------------------------------------------------------------------

    public function test_update_is_valid_all_fields_valid(): void
    {
        $booking = $this->makeBooking();
        $field1 = (object) ['id' => 1, 'failed_validation' => false];
        $field2 = (object) ['id' => 2, 'failed_validation' => false];
        $result = $booking->exposeUpdateIsValid([
            'is_valid' => false,
            'form' => ['fields' => [$field1, $field2]],
        ]);
        $this->assertTrue($result['is_valid']);
    }

    public function test_update_is_valid_one_field_failed(): void
    {
        $booking = $this->makeBooking();
        $field1 = (object) ['id' => 1, 'failed_validation' => false];
        $field2 = (object) ['id' => 2, 'failed_validation' => true];
        $result = $booking->exposeUpdateIsValid([
            'is_valid' => true,
            'form' => ['fields' => [$field1, $field2]],
        ]);
        $this->assertFalse($result['is_valid']);
    }

    public function test_update_is_valid_empty_fields(): void
    {
        $booking = $this->makeBooking();
        $result = $booking->exposeUpdateIsValid([
            'is_valid' => false,
            'form' => ['fields' => []],
        ]);
        $this->assertTrue($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // GravityAbstract: log_failed_fields()
    // ------------------------------------------------------------------

    public function test_log_failed_fields_with_failures(): void
    {
        $booking = $this->makeBooking();
        $field1 = (object) ['id' => 1, 'failed_validation' => true, 'validation_message' => 'Required'];
        $field2 = (object) ['id' => 2, 'failed_validation' => false, 'validation_message' => ''];
        $field3 = (object) ['id' => 3, 'failed_validation' => true, 'validation_message' => 'Invalid'];

        // Just verify it doesn't throw
        $booking->exposeLogFailedFields([$field1, $field2, $field3]);
        $this->assertTrue(true);
    }

    public function test_log_failed_fields_no_failures(): void
    {
        $booking = $this->makeBooking();
        $field1 = (object) ['id' => 1, 'failed_validation' => false, 'validation_message' => ''];
        $booking->exposeLogFailedFields([$field1]);
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // GravityAbstract: get_field_map() and caching
    // ------------------------------------------------------------------

    public function test_get_field_map_creates_id_keyed_map(): void
    {
        $booking = $this->makeBooking();
        $field1 = (object) ['id' => 5];
        $field2 = (object) ['id' => 10];
        $form = ['fields' => [$field1, $field2]];

        $map = $booking->exposeGetFieldMap($form);
        $this->assertCount(2, $map);
        $this->assertSame($field1, $map[5]);
        $this->assertSame($field2, $map[10]);
    }

    public function test_get_field_map_uses_cache_for_same_form(): void
    {
        $booking = $this->makeBooking();
        $field1 = (object) ['id' => 1];
        $form = ['fields' => [$field1]];

        $map1 = $booking->exposeGetFieldMap($form);
        $map2 = $booking->exposeGetFieldMap($form);
        $this->assertSame($map1, $map2);
    }

    public function test_get_field_map_invalidates_cache_for_different_form(): void
    {
        $booking = $this->makeBooking();
        $form1 = ['fields' => [(object) ['id' => 1]]];
        $form2 = ['fields' => [(object) ['id' => 2]]];

        $map1 = $booking->exposeGetFieldMap($form1);
        $map2 = $booking->exposeGetFieldMap($form2);
        $this->assertArrayHasKey(1, $map1);
        $this->assertArrayNotHasKey(1, $map2);
        $this->assertArrayHasKey(2, $map2);
    }

    // ------------------------------------------------------------------
    // GravityAbstract: get_config() / get_fid_map()
    // ------------------------------------------------------------------

    public function test_get_config_returns_stored_config(): void
    {
        $booking = $this->makeBooking();
        $config = ['form_id' => 42, 'fid_map' => ['name' => 1]];
        $booking->setConfig($config);
        $this->assertSame($config, $booking->exposeGetConfig());
    }

    public function test_get_fid_map_returns_fid_map_from_config(): void
    {
        $booking = $this->makeBooking();
        $fidMap = ['name' => 1, 'email' => 2, 'phone' => 3];
        $booking->setConfig(['fid_map' => $fidMap]);
        $this->assertSame($fidMap, $booking->exposeGetFidMap());
    }

    public function test_get_fid_map_caches_result(): void
    {
        $booking = $this->makeBooking();
        $fidMap = ['name' => 1];
        $booking->setConfig(['fid_map' => $fidMap]);
        $first = $booking->exposeGetFidMap();
        $second = $booking->exposeGetFidMap();
        $this->assertSame($first, $second);
    }

    // ------------------------------------------------------------------
    // GravityAbstract: base method pass-throughs (subset that don't
    // trigger deep WP/GF coupling via GravityBooking overrides)
    // ------------------------------------------------------------------

    public function test_handle_admin_pre_rendering_returns_form(): void
    {
        $booking = $this->makeBooking();
        $form = ['id' => 1];
        $this->assertSame($form, $booking->handle_admin_pre_rendering($form));
    }

    // ------------------------------------------------------------------
    // GravityBooking: maybe_cancel_reservation_on_trash() via entry property
    // ------------------------------------------------------------------

    public function test_handle_entry_property_updated_trash_calls_maybe_cancel(): void
    {
        Functions\stubs([
            'rgar' => function ($entry, $key) {
                return $entry[$key] ?? '';
            },
            'is_wp_error' => function ($thing) { return false; },
        ]);

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 'jid', 'status' => 'status']);

        // GFAPI::get_entry returns entry with different form_id → early return
        \GFAPI::$next_entry = ['form_id' => 999, 'jid' => '123', 'status' => 'active'];
        $booking->handle_entry_property_updated(1, 'status', 'trash');
        $this->assertTrue(true); // no exception = good
    }

    public function test_handle_entries_deleted_trash_with_invalid_entry_id(): void
    {
        Functions\stubs([
            'rgar' => function ($entry, $key) {
                return $entry[$key] ?? '';
            },
            'is_wp_error' => function ($thing) { return false; },
        ]);

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 'jid', 'status' => 'status']);

        // Entry ID <= 0 → early return in maybe_cancel_reservation_on_trash
        $booking->handle_entries_deleted_or_trashed([0], 'trash');
        $this->assertTrue(true);
    }

    public function test_handle_entries_deleted_trash_with_wp_error(): void
    {
        Functions\stubs([
            'is_wp_error' => function ($thing) { return true; },
        ]);

        $booking = $this->makeBooking();
        $booking->setFormId(42);

        // GFAPI::get_entry returns something that is_wp_error detects
        \GFAPI::$next_entry = null;
        $booking->handle_entries_deleted_or_trashed([1], 'trash');
        $this->assertTrue(true);
    }

    public function test_handle_entries_deleted_trash_entry_already_cancelled(): void
    {
        Functions\stubs([
            'rgar' => function ($entry, $key) {
                return $entry[$key] ?? '';
            },
            'is_wp_error' => function ($thing) { return false; },
        ]);

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 'jid', 'status' => 'status_field']);

        // Entry matches form, has journal_id, but status is already 'cancelled'
        \GFAPI::$next_entry = ['form_id' => 42, 'jid' => '123', 'status_field' => 'Cancelled'];
        $booking->handle_entries_deleted_or_trashed([5], 'trash');
        $this->assertTrue(true);
    }

    public function test_handle_entries_deleted_trash_no_journal_id(): void
    {
        Functions\stubs([
            'rgar' => function ($entry, $key) {
                return $entry[$key] ?? '';
            },
            'is_wp_error' => function ($thing) { return false; },
        ]);

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 'jid', 'status' => 'status_field']);

        // Entry matches form but has no journal_id → early return
        \GFAPI::$next_entry = ['form_id' => 42, 'jid' => '', 'status_field' => 'active'];
        $booking->handle_entries_deleted_or_trashed([5], 'trash');
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // GravityBooking: getRoomSpecifications()
    // ------------------------------------------------------------------

    public function test_getRoomSpecifications(): void
    {
        $inventoryMgr = Mockery::mock(\LodgeRoomInventoryManagerShimLayer::class);
        $inventoryMgr->shouldReceive('get_room_types')
            ->with(99)
            ->once()
            ->andReturn([
                ['type' => 'Standard', 'room_capacity' => 2],
                ['type' => 'Suite', 'room_capacity' => 4],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $ref = new \ReflectionMethod($booking, 'getRoomSpecifications');
        $ref->setAccessible(true);
        $result = $ref->invoke($booking);

        $this->assertSame(['Standard' => 2, 'Suite' => 4], $result);
    }

    // ------------------------------------------------------------------
    // GravityAbstract: is_gravity_request()
    // ------------------------------------------------------------------

    /** @dataProvider ajaxSubmissionProvider */
    public function test_is_gravity_request_ajax_submission(int $formId, array $post, bool $ajax, bool $expected): void
    {
        Functions\when('is_admin')->justReturn(true);
        Functions\when('wp_doing_ajax')->justReturn($ajax);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('summer-lodge-booking');
        $booking->setFormId($formId);
        $booking->setConfig([]);
        $_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php';
        $_GET = [];
        $_POST = $post;

        $this->assertSame($expected, $booking->exposeIsGravityRequest());
    }

    public function ajaxSubmissionProvider(): array
    {
        return [
            'summer' => [146, ['action' => 'gform_submit_form', 'form_id' => '146'], true, true],
            'winter' => [118, ['action' => 'gform_submit_form', 'form_id' => '118'], true, true],
            'integer form ID' => [146, ['action' => 'gform_submit_form', 'form_id' => 146], true, true],
            'other booking form' => [146, ['action' => 'gform_submit_form', 'form_id' => '118'], true, false],
            'unrelated form' => [146, ['action' => 'gform_submit_form', 'form_id' => '99'], true, false],
            'other AJAX action' => [146, ['action' => 'get_available_rooms_for_dropdown', 'form_id' => '146'], true, false],
            'not AJAX' => [146, ['action' => 'gform_submit_form', 'form_id' => '146'], false, false],
            'missing form ID' => [146, ['action' => 'gform_submit_form'], true, false],
            'missing action' => [146, ['form_id' => '146'], true, false],
            'array form ID' => [146, ['action' => 'gform_submit_form', 'form_id' => ['146']], true, false],
            'malformed form ID' => [146, ['action' => 'gform_submit_form', 'form_id' => '146invalid'], true, false],
            'unconfigured form' => [0, ['action' => 'gform_submit_form', 'form_id' => '0'], true, false],
        ];
    }

    /** @dataProvider ajaxBookingProvider */
    public function test_ajax_submission_registers_matching_booking_reservation_hook(int $formId, int $otherFormId): void
    {
        Functions\when('is_admin')->justReturn(true);
        Functions\when('wp_doing_ajax')->justReturn(true);
        Functions\when('get_option')->justReturn(['summer_booking' => [], 'winter_booking' => []]);
        $_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php';
        $_GET = [];
        $_POST = ['action' => 'gform_submit_form', 'form_id' => (string) $formId];
        $session = (object) ['config' => [
            'summer_booking' => ['form_id' => 146, 'finger_print' => 'summer-lodge-booking'],
            'winter_booking' => ['form_id' => 118, 'finger_print' => 'winter-lodge-booking'],
        ]];

        \Brain\Monkey\Actions\expectAdded("gform_pre_submission_{$formId}")->once();
        \Brain\Monkey\Actions\expectAdded("gform_pre_submission_{$otherFormId}")->never();

        new \GravitySummerBooking($session);
        new \GravityWinterBooking($session);
    }

    public function ajaxBookingProvider(): array
    {
        return [
            'summer' => [146, 118],
            'winter' => [118, 146],
        ];
    }

    /** Gravity Forms accepts a submission at any address of the site. */
    public function test_submission_at_another_address_is_checked(): void
    {
        Functions\when('is_admin')->justReturn(false);
        Functions\when('get_option')->justReturn(['summer_booking' => [], 'winter_booking' => []]);
        $_SERVER['REQUEST_URI'] = '/';
        $_GET = [];
        $_POST = ['gform_submit' => '118'];
        $session = (object) ['config' => ['winter_booking' => ['form_id' => 118, 'finger_print' => 'winter-lodge-booking']]];
        $booking = new \GravityWinterBooking($session);
        $this->assertFalse(has_filter('gform_validation_118'));
        $this->assertNotFalse(has_filter('gform_pre_process_118'));

        $form = ['id' => 118, 'fields' => []];
        $this->assertSame($form, $booking->handle_pre_process($form));
        $this->assertNotFalse(has_filter('gform_pre_validation_118'));
        $this->assertNotFalse(has_filter('gform_validation_118'));
        $this->assertNotFalse(has_action('gform_pre_submission_118'));
    }

    public function test_is_gravity_request_url_fingerprint_match(): void
    {
        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('/booking-page/');
        $booking->setFormId(42);

        $_SERVER['REQUEST_URI'] = '/some/path/booking-page/here';
        $this->assertTrue($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_no_fingerprint(): void
    {
        Functions\when('is_admin')->justReturn(false);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        $booking->setConfig(['gv_id' => null, 'page_ids' => []]);
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid']);
        unset($_GET['page']);
        unset($_GET['post_type']);
        unset($_GET['gvid']);
        unset($_GET['page_id']);

        $this->assertFalse($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_gfid_match(): void
    {
        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        unset($_SERVER['REQUEST_URI']);
        $_GET['gfid'] = '42';

        $this->assertTrue($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_gfid_no_match(): void
    {
        Functions\when('is_admin')->justReturn(false);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        $booking->setConfig(['gv_id' => null, 'page_ids' => []]);
        unset($_SERVER['REQUEST_URI']);
        $_GET['gfid'] = '99';
        unset($_GET['page']);
        unset($_GET['post_type']);
        unset($_GET['gvid']);
        unset($_GET['page_id']);

        $this->assertFalse($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_admin_entries_page(): void
    {
        Functions\when('is_admin')->justReturn(true);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid']);
        $_GET['page'] = 'gf_entries';
        $_GET['id'] = '42';

        $this->assertTrue($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_admin_wrong_form(): void
    {
        Functions\when('is_admin')->justReturn(true);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        $booking->setConfig(['gv_id' => null, 'page_ids' => []]);
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid']);
        $_GET['page'] = 'gf_entries';
        $_GET['id'] = '99';
        unset($_GET['post_type']);
        unset($_GET['gvid']);
        unset($_GET['page_id']);

        $this->assertFalse($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_gravityview_gvid(): void
    {
        Functions\when('is_admin')->justReturn(false);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        $booking->setConfig(['gv_id' => 55, 'page_ids' => []]);
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid']);
        $_GET['gvid'] = '55';

        $this->assertTrue($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_page_id_match(): void
    {
        Functions\when('is_admin')->justReturn(false);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        $booking->setConfig(['gv_id' => null, 'page_ids' => [100, 200]]);
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid']);
        unset($_GET['gvid']);
        unset($_GET['post_type']);
        $_GET['page_id'] = 200;

        $this->assertTrue($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_gravityview_post_type_gvid(): void
    {
        Functions\when('is_admin')->justReturn(false);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        $booking->setConfig(['gv_id' => 55, 'page_ids' => []]);
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid']);
        $_GET['post_type'] = 'gravityview';
        $_GET['gvid'] = '55';

        $this->assertTrue($booking->exposeIsGravityRequest());
    }

    public function test_is_gravity_request_gravityview_post_type_p(): void
    {
        Functions\when('is_admin')->justReturn(false);

        $booking = $this->makeBooking();
        $booking->setUrlFingerprint('');
        $booking->setFormId(42);
        $booking->setConfig(['gv_id' => 55, 'page_ids' => []]);
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid']);
        $_GET['post_type'] = 'gravityview';
        $_GET['p'] = '55';

        $this->assertTrue($booking->exposeIsGravityRequest());
    }

    // ------------------------------------------------------------------
    // compose_note()
    // ------------------------------------------------------------------

    public function test_compose_note_returns_json_with_party(): void
    {
        Functions\stubs([
            'rgpost'             => function ($key) { return $_POST[$key] ?? ''; },
            'sanitize_text_field' => function ($v) { return trim(strip_tags($v)); },
        ]);

        $booking = $this->makeBooking();
        $booking->setFieldIdMap([
            'phone' => 77, 'email' => 76, 'license_plate' => 90,
            'sponsor' => 91, 'coupon_code' => 89, 'note' => 39,
            'offline_payment' => 83,
        ]);
        $booking->setPersonFieldIdMap([
            [10, 11, 12],
        ]);

        $_POST['input_77']  = '555-1234';
        $_POST['input_76']  = 'test@example.com';
        $_POST['input_90']  = 'abc123';
        $_POST['input_91']  = '';
        $_POST['input_89']  = '';
        $_POST['input_39']  = 'Please extra towels';
        $_POST['input_83']  = '';
        $_POST['input_10']  = 'John Doe';
        $_POST['input_11']  = 'adult';
        $_POST['input_12']  = 'Member';

        $json = $booking->exposeComposeNote();
        $data = json_decode($json, true);

        $this->assertSame('555-1234', $data['phone']);
        $this->assertSame('test@example.com', $data['email']);
        $this->assertSame('ABC123', $data['license_plate']);
        $this->assertStringContainsString('John Doe', $data['party']);
        $this->assertFalse($data['offline_payment']);
    }

    public function test_compose_note_offline_payment_flag(): void
    {
        Functions\stubs([
            'rgpost'             => function ($key) { return $_POST[$key] ?? ''; },
            'sanitize_text_field' => function ($v) { return trim(strip_tags($v)); },
        ]);

        $booking = $this->makeBooking();
        $booking->setFieldIdMap([
            'phone' => 77, 'email' => 76, 'license_plate' => 90,
            'sponsor' => 91, 'coupon_code' => 89, 'note' => 39,
            'offline_payment' => 83,
        ]);
        $booking->setPersonFieldIdMap([]);

        $_POST['input_83'] = ['offline payment'];

        $json = $booking->exposeComposeNote();
        $data = json_decode($json, true);

        $this->assertTrue($data['offline_payment']);
    }

    public function test_compose_note_offline_payment_checkbox_input(): void
    {
        Functions\stubs([
            'rgpost' => function ($key) { return $_POST[$key] ?? ''; },
            'sanitize_text_field' => function ($v) { return trim(strip_tags($v)); },
        ]);

        $booking = $this->makeBooking();
        $booking->setFieldIdMap([
            'phone' => 77, 'email' => 76, 'license_plate' => 90,
            'sponsor' => 91, 'coupon_code' => 89, 'note' => 39,
            'offline_payment' => 83,
        ]);
        $booking->setPersonFieldIdMap([]);
        $_POST['input_83_1'] = 'offline payment';

        $this->assertTrue(json_decode($booking->exposeComposeNote(), true)['offline_payment']);
    }

    // ------------------------------------------------------------------
    // get_party_members()
    // ------------------------------------------------------------------

    public function test_get_party_members_collects_filled_members(): void
    {
        Functions\stubs([
            'rgpost' => function ($key) { return $_POST[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setPersonFieldIdMap([
            [10, 11, 12],
            [13, 14, 15],
            [27, 28, 29],
        ]);

        $_POST['input_10'] = 'Alice';
        $_POST['input_11'] = 'adult';
        $_POST['input_12'] = 'Member';
        $_POST['input_13'] = 'Bob';
        $_POST['input_14'] = '12 & under';
        $_POST['input_15'] = 'Non-Member';

        $members = $booking->exposeGetPartyMembers();

        $this->assertCount(2, $members);
        $this->assertSame('Alice', $members[0]['name']);
        $this->assertSame('adult', $members[0]['child_or_adult']);
        $this->assertSame('Bob', $members[1]['name']);
        $this->assertSame('child', $members[1]['child_or_adult']);
    }

    public function test_get_party_members_skips_empty_entries(): void
    {
        Functions\stubs([
            'rgpost' => function ($key) { return $_POST[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setPersonFieldIdMap([[10, 11, 12]]);

        $members = $booking->exposeGetPartyMembers();
        $this->assertEmpty($members);
    }

    public function test_get_party_members_includes_gender_when_present(): void
    {
        Functions\stubs([
            'rgpost' => function ($key) { return $_POST[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setPersonFieldIdMap([
            [10, 11, 12, 99],
        ]);

        $_POST['input_10'] = 'Carol';
        $_POST['input_11'] = 'adult';
        $_POST['input_12'] = 'Member';
        $_POST['input_99'] = 'Female';

        $members = $booking->exposeGetPartyMembers();

        $this->assertCount(1, $members);
        $this->assertSame('Female', $members[0]['gender']);
    }

    public function test_get_party_members_from_entry_reads_entry_fields(): void
    {
        Functions\stubs([
            'rgar' => function ($arr, $key) { return $arr[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setPersonFieldIdMap([
            [10, 11, 12],
            [13, 14, 15],
        ]);

        $entry = [
            10 => 'Alice', 11 => 'adult', 12 => 'Member',
            13 => 'Bob',   14 => '12 & under', 15 => 'Non-Member',
        ];

        $members = $booking->exposeGetPartyMembers($entry);

        $this->assertCount(2, $members);
        $this->assertSame('Alice', $members[0]['name']);
        $this->assertSame('adult', $members[0]['child_or_adult']);
        $this->assertSame('Member', $members[0]['membership']);
        $this->assertSame('Bob', $members[1]['name']);
        $this->assertSame('child', $members[1]['child_or_adult']);
    }

    public function test_get_party_members_from_entry_skips_empty(): void
    {
        Functions\stubs([
            'rgar' => function ($arr, $key) { return $arr[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setPersonFieldIdMap([[10, 11, 12]]);

        // Entry with no person fields filled
        $entry = ['id' => 1];
        $members = $booking->exposeGetPartyMembers($entry);
        $this->assertEmpty($members);
    }

    public function test_get_party_members_from_entry_includes_gender(): void
    {
        Functions\stubs([
            'rgar' => function ($arr, $key) { return $arr[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setPersonFieldIdMap([
            [10, 11, 12, 99],
        ]);

        $entry = [
            10 => 'Carol', 11 => 'adult', 12 => 'Member', 99 => 'Female',
        ];

        $members = $booking->exposeGetPartyMembers($entry);
        $this->assertCount(1, $members);
        $this->assertSame('Female', $members[0]['gender']);
    }

    public function test_get_party_members_entry_does_not_pollute_post_cache(): void
    {
        Functions\stubs([
            'rgar'   => function ($arr, $key) { return $arr[$key] ?? ''; },
            'rgpost' => function ($key) { return $_POST[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setPersonFieldIdMap([[10, 11, 12]]);

        // First call with entry
        $entry = [10 => 'Entry-Alice', 11 => 'adult', 12 => 'Member'];
        $fromEntry = $booking->exposeGetPartyMembers($entry);
        $this->assertSame('Entry-Alice', $fromEntry[0]['name']);

        // Second call without entry — should read from POST, not cached entry result
        $_POST['input_10'] = 'Post-Bob';
        $_POST['input_11'] = 'adult';
        $_POST['input_12'] = 'Member';
        $fromPost = $booking->exposeGetPartyMembers();
        $this->assertSame('Post-Bob', $fromPost[0]['name']);
    }

    // ------------------------------------------------------------------
    // handle_pre_update()
    // ------------------------------------------------------------------

    public function test_handle_pre_update_skips_wrong_form(): void
    {
        Functions\stubs([
            'rgar' => function ($arr, $key) { return $arr[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 38, 'status' => 24]);

        $entry = ['id' => 1, 'form_id' => 999];
        $result = $booking->exposeHandlePreUpdate($entry, []);

        $this->assertSame($entry, $result);
    }

    public function test_handle_pre_update_applies_new_journal_id(): void
    {
        Functions\stubs([
            'rgar'  => function ($arr, $key) { return $arr[$key] ?? ''; },
            'rgpost' => function ($key) { return $_POST[$key] ?? ''; },
        ]);

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 38, 'status' => 24]);

        $entry = ['id' => 1, 'form_id' => 42, 38 => 'J-1'];

        // A value from the request is ignored.
        $_POST['new_journal_id'] = 'J-99999';
        $this->assertSame('J-1', $booking->exposeHandlePreUpdate($entry, [])[38]);

        $prop = new \ReflectionProperty(\GravityBooking::class, 'new_journal_id');
        $prop->setAccessible(true);
        $prop->setValue($booking, 'J-12345');
        $this->assertSame('J-12345', $booking->exposeHandlePreUpdate($entry, [])[38]);
    }

    // ------------------------------------------------------------------
    // handle_entries_deleted_or_trashed()
    // ------------------------------------------------------------------

    public function test_entries_deleted_ignores_non_trash_status(): void
    {
        $booking = $this->makeBooking();
        $booking->exposeHandleEntriesDeletedOrTrashed([1, 2], 'active');
        $this->assertTrue(true);
    }

    public function test_entries_deleted_ignores_empty_ids(): void
    {
        $booking = $this->makeBooking();
        $booking->exposeHandleEntriesDeletedOrTrashed([], 'trash');
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // handle_entry_property_updated()
    // ------------------------------------------------------------------

    public function test_entry_property_updated_ignores_non_status(): void
    {
        $booking = $this->makeBooking();
        $booking->exposeHandleEntryPropertyUpdated(1, 'payment_status', 'paid');
        $this->assertTrue(true);
    }

    public function test_entry_property_updated_ignores_non_trash_value(): void
    {
        $booking = $this->makeBooking();
        $booking->exposeHandleEntryPropertyUpdated(1, 'status', 'active');
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // maybe_cancel_reservation_on_trash()
    // ------------------------------------------------------------------

    public function test_maybe_cancel_skips_zero_entry_id(): void
    {
        $booking = $this->makeBooking();
        $booking->exposeMaybeCancelReservationOnTrash(0, 'test');
        $this->assertTrue(true);
    }

    public function test_maybe_cancel_skips_wrong_form(): void
    {
        Functions\stubs([
            'rgar'        => function ($arr, $key) { return $arr[$key] ?? ''; },
            'is_wp_error' => function () { return false; },
        ]);

        \GFAPI::$next_entry = ['form_id' => 999, 'id' => 5];

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 38, 'status' => 24]);
        $booking->exposeMaybeCancelReservationOnTrash(5, 'test');
        $this->assertTrue(true);
    }

    public function test_maybe_cancel_skips_empty_journal(): void
    {
        Functions\stubs([
            'rgar'        => function ($arr, $key) { return $arr[$key] ?? ''; },
            'is_wp_error' => function () { return false; },
        ]);

        \GFAPI::$next_entry = ['form_id' => 42, 'id' => 5];

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 38, 'status' => 24]);
        $booking->exposeMaybeCancelReservationOnTrash(5, 'test');
        $this->assertTrue(true);
    }

    public function test_maybe_cancel_skips_already_cancelled(): void
    {
        Functions\stubs([
            'rgar'        => function ($arr, $key) { return $arr[$key] ?? ''; },
            'is_wp_error' => function () { return false; },
        ]);

        \GFAPI::$next_entry = [
            'form_id'  => 42,
            'id'       => 5,
            38         => 'J-001',
            24         => 'cancelled',
        ];

        $booking = $this->makeBooking();
        $booking->setFormId(42);
        $booking->setFieldIdMap(['journal_id' => 38, 'status' => 24]);
        $booking->exposeMaybeCancelReservationOnTrash(5, 'test');
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------
    // getRoomSpecifications()
    // ------------------------------------------------------------------

    public function test_get_room_specifications(): void
    {
        $inventoryMgr = Mockery::mock();
        $inventoryMgr->shouldReceive('get_room_types')
            ->with(99)
            ->andReturn([
                ['type' => 'Double Room', 'room_capacity' => 2],
                ['type' => 'Hostel Male', 'room_capacity' => 1],
            ]);

        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')
            ->andReturn($inventoryMgr);

        $booking = $this->makeBooking();
        $booking->setSession($session);

        $specs = $booking->exposeGetRoomSpecifications();

        $this->assertSame(['Double Room' => 2, 'Hostel Male' => 1], $specs);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $_POST = [];
        \GFFormDisplay::$submission = [];
        unset($_SERVER['REQUEST_URI']);
        unset($_GET['gfid'], $_GET['page'], $_GET['id'], $_GET['post_type'], $_GET['gvid'], $_GET['p'], $_GET['page_id']);
    }
}
