<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Testable subclass of GravityWinterBooking.
 * Bypasses GravityAbstract constructor (hook registration).
 */
class TestableGravityWinterBooking extends \GravityWinterBooking
{
    public function __construct()
    {
        // Skip parent constructors — set required properties directly
        $this->lodge_id = 99;
    }

    public function setSession($session): void
    {
        $this->session = $session;
    }

    public function setFormId(int $id): void
    {
        $this->form_id = $id;
    }

    public function exposeRoomChoices($form)
    {
        return $this->alter_dropdown_label($form);
    }

    /**
     * Expose validate_page1 for direct testing.
     */
    public function exposeValidatePage1($validation_result, $field_map)
    {
        return $this->validate_page1($validation_result, $field_map);
    }

    /**
     * Expose validate_page3 for direct testing.
     */
    public function exposeValidatePage3($validation_result, $field_map)
    {
        return $this->validate_page3($validation_result, $field_map);
    }

    /**
     * Expose validate_room_availability for testing.
     */
    public function exposeValidateRoomAvailability($validation_result, $field_map)
    {
        $ref = new \ReflectionMethod(\GravityWinterBooking::class, 'validate_room_availability');
        $ref->setAccessible(true);
        return $ref->invoke($this, $validation_result, $field_map);
    }
}

/**
 * Tests for GravityWinterBooking validation logic.
 *
 * Covers:
 *  - validate_page1: invitation code validation (required, valid event)
 *  - validate_page3: discount/adjustment field clearing
 *  - validate_room_availability: room availability check
 */
class GravityWinterBookingTest extends TestCase
{
    /** @var TestableGravityWinterBooking */
    private $sut;

    /** @var object Mockery mock for inventory manager */
    private $inventoryMgr;

    /** @var object Mockery mock for session */
    private $session;

    protected function setUp(): void
    {
        parent::setUp();

        // Stub WP functions used in validation
        Functions\stubs([
            'rgpost'             => function ($key) { return $_POST[$key] ?? ''; },
            'rgar'               => function ($arr, $key) { return $arr[$key] ?? ''; },
            'sanitize_text_field' => function ($v) { return trim(strip_tags($v)); },
            'current_user_can'   => function () { return false; },
            'current_time'       => function () { return time(); },
        ]);

        $this->inventoryMgr = Mockery::mock();
        $this->session = Mockery::mock();
        $this->session->shouldReceive('get_lodge_room_inventory_manager')
            ->andReturn($this->inventoryMgr);

        $this->sut = new TestableGravityWinterBooking();
        $this->sut->setSession($this->session);
        $this->sut->setFormId(1);
    }

    protected function tearDown(): void
    {
        $_POST = [];
        parent::tearDown();
    }

    /**
     * Build a field_map array of stdClass objects keyed by field ID.
     */
    private function makeFieldMap(array $fieldIds): array
    {
        $map = [];
        foreach ($fieldIds as $id) {
            $obj = new \stdClass();
            $obj->failed_validation  = false;
            $obj->validation_message = '';
            $map[$id] = $obj;
        }
        return $map;
    }

    /** @dataProvider paymentPages */
    public function test_room_selection_survives_final_page_render_and_validation(int $page): void
    {
        $_POST = [
            'input_4' => '01/15/2027',
            'input_5' => '01/17/2027',
            'input_6' => 'Hostel Bed (Male)',
            'gform_source_page_number_1' => (string) $page,
        ];
        $this->inventoryMgr->shouldReceive('get_available_rooms')
            ->with(99, '01/15/2027', '01/17/2027', '')
            ->twice()
            ->andReturn([
                ['type' => '4 Beds Room', 'available_rooms' => 2],
                ['type' => 'Hostel Bed (Male)', 'available_rooms' => 3],
            ]);
        $room = (object) ['id' => 6, 'choices' => []];
        $form = ['id' => 1, 'fields' => [$room]];

        $rendered = $this->sut->exposeRoomChoices($form);
        $this->assertFalse($rendered['fields'][0]->choices[0]['isSelected']);
        $this->assertTrue($rendered['fields'][0]->choices[1]['isSelected']);

        $room->choices = [];
        $validated = $this->sut->handle_pre_validation($form);
        $this->assertTrue($validated['fields'][0]->choices[1]['isSelected']);
    }

    public function test_unavailable_room_is_not_restored_as_a_choice(): void
    {
        $_POST = [
            'input_4' => '01/15/2027',
            'input_5' => '01/17/2027',
            'input_6' => 'Sold Out Room',
        ];
        $this->inventoryMgr->shouldReceive('get_available_rooms')
            ->once()->andReturn([]);
        $form = ['id' => 1, 'fields' => [(object) ['id' => 6]]];

        $rendered = $this->sut->exposeRoomChoices($form);

        $this->assertSame('', $rendered['fields'][0]->choices[0]['value']);
        $this->assertFalse($rendered['fields'][0]->choices[0]['isSelected']);
    }

    // ------------------------------------------------------------------
    // validate_page1 — invitation code validation
    // ------------------------------------------------------------------

    public function test_page1_no_invitation_code_passes(): void
    {
        $_POST['input_73'] = 'No';
        $field_map = $this->makeFieldMap([73, 1]);
        $result = ['is_valid' => true];

        $out = $this->sut->exposeValidatePage1($result, $field_map);

        $this->assertFalse($field_map[1]->failed_validation);
    }

    public function test_page1_yes_but_empty_code_fails(): void
    {
        $_POST['input_73'] = 'Yes';
        $_POST['input_1']  = '';
        $field_map = $this->makeFieldMap([73, 1]);

        $this->sut->exposeValidatePage1(['is_valid' => true], $field_map);

        $this->assertTrue($field_map[1]->failed_validation);
        $this->assertStringContainsString('required', $field_map[1]->validation_message);
    }

    public function test_page1_invalid_invitation_code_fails(): void
    {
        $_POST['input_73'] = 'Yes';
        $_POST['input_1']  = 'BADCODE';
        $field_map = $this->makeFieldMap([73, 1]);

        $this->inventoryMgr->shouldReceive('get_event_info')
            ->with('BADCODE')
            ->andReturn(null);

        $this->sut->exposeValidatePage1(['is_valid' => true], $field_map);

        $this->assertTrue($field_map[1]->failed_validation);
        $this->assertStringContainsString('Invalid', $field_map[1]->validation_message);
    }

    public function test_page1_valid_invitation_code_passes(): void
    {
        $_POST['input_73'] = 'Yes';
        $_POST['input_1']  = 'GOOD123';
        $field_map = $this->makeFieldMap([73, 1]);

        $eventInfo = (object) [
            'blocking_start_date' => '2026-01-01',
            'blocking_end_date'   => '2026-01-31',
        ];
        $this->inventoryMgr->shouldReceive('get_event_info')
            ->with('GOOD123')
            ->andReturn($eventInfo);

        $this->sut->exposeValidatePage1(['is_valid' => true], $field_map);

        $this->assertFalse($field_map[1]->failed_validation);
    }

    // ------------------------------------------------------------------
    // validate_page3 — discount/adjustment clearing
    // ------------------------------------------------------------------

    public function test_page3_clears_discount_and_adjustment(): void
    {
        $field_map = $this->makeFieldMap([81, 86]);
        // Simulate prior validation failures
        $field_map[81]->failed_validation = true;
        $field_map[86]->failed_validation = true;

        $result = $this->sut->exposeValidatePage3(['is_valid' => true], $field_map);

        $this->assertFalse($field_map[81]->failed_validation, 'Discount should be cleared');
        $this->assertFalse($field_map[86]->failed_validation, 'Adjustment should be cleared');
    }

    public static function paymentPages(): array
    {
        return [[3], [4]];
    }

    /** @dataProvider paymentPages */
    public function test_payment_validation_uses_adjustment_field_page(int $page): void
    {
        $_POST['gform_source_page_number_1'] = (string) $page;
        $discount = (object) ['id' => 81, 'failed_validation' => false];
        $adjustment = (object) ['id' => 86, 'pageNumber' => $page, 'failed_validation' => true];
        $form = ['id' => 1, 'fields' => [$discount, $adjustment]];

        $result = $this->sut->handle_validation(['form' => $form, 'is_valid' => false]);

        $this->assertFalse($adjustment->failed_validation);
        $this->assertTrue($result['is_valid']);
    }

    public function test_other_page_does_not_clear_adjustment_validation(): void
    {
        $_POST['gform_source_page_number_1'] = '5';
        $discount = (object) ['id' => 81, 'failed_validation' => false];
        $adjustment = (object) ['id' => 86, 'pageNumber' => 4, 'failed_validation' => true];
        $form = ['id' => 1, 'fields' => [$discount, $adjustment]];

        $result = $this->sut->handle_validation(['form' => $form, 'is_valid' => false]);

        $this->assertTrue($adjustment->failed_validation);
        $this->assertFalse($result['is_valid']);
    }

    // ------------------------------------------------------------------
    // validate_room_availability
    // ------------------------------------------------------------------

    public function test_room_available_passes(): void
    {
        $_POST['input_4']  = '2026-03-01';  // arrival
        $_POST['input_5']  = '2026-03-05';  // departure
        $_POST['input_6']  = 'Double Room';  // room_type
        $_POST['input_1']  = '';             // invitation_code

        $field_map = $this->makeFieldMap([4, 5, 6, 1]);

        $this->inventoryMgr->shouldReceive('get_available_room')
            ->once()
            ->andReturn(['room1']);  // non-empty = available

        $result = $this->sut->exposeValidateRoomAvailability(['is_valid' => true], $field_map);

        $this->assertFalse($field_map[6]->failed_validation);
    }

    public function test_room_not_available_fails(): void
    {
        $_POST['input_4']  = '2026-03-01';
        $_POST['input_5']  = '2026-03-05';
        $_POST['input_6']  = 'Double Room';
        $_POST['input_1']  = '';

        $field_map = $this->makeFieldMap([4, 5, 6, 1]);

        $this->inventoryMgr->shouldReceive('get_available_room')
            ->once()
            ->andReturn([]);  // empty = not available

        $this->sut->exposeValidateRoomAvailability(['is_valid' => true], $field_map);

        $this->assertTrue($field_map[6]->failed_validation);
        $this->assertStringContainsString('not available', $field_map[6]->validation_message);
    }
}
