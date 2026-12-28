<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

trait SecurityBookingSetup
{
    public function __construct(int $formId, $session)
    {
        $this->form_id = $formId;
        $this->session = $session;
        $this->lodge_id = 99;
        $prop = new \ReflectionProperty(\GravityBooking::class, 'pricing');
        $prop->setAccessible(true);
        $prop->setValue($this, [
            'member'     => ['adult' => 30, 'child' => 15],
            'non_member' => ['adult' => 50, 'child' => 25],
        ]);
    }

    protected function register_hooks(): void {}

    public function fields(): array { return $this->getFieldIdMap(); }

    public function rereserve($result, array $map) { return $this->rereserve_room($result, $map); }

    /** Entry editing itself belongs to GravityView; only the entry matters here. */
    protected function get_entry_id() { return 7; }
}

class SecurityWinterBooking extends \GravityWinterBooking { use SecurityBookingSetup; }
class SecuritySummerBooking extends \GravitySummerBooking { use SecurityBookingSetup; }

/**
 * A visitor controls every value of the request. These tests send values that
 * the form page would never send.
 */
class SubmissionSecurityTest extends TestCase
{
    private const FORM_ID = 5;

    private $inventory;
    private bool $isAdmin = false;

    protected function setUp(): void
    {
        parent::setUp();
        Functions\stubs([
            'rgpost'              => function ($key) { return $_POST[$key] ?? ''; },
            'rgar'                => function ($arr, $key) { return $arr[$key] ?? ''; },
            'sanitize_text_field' => function ($v) { return trim(strip_tags((string) $v)); },
            'current_user_can'    => function () { return $this->isAdmin; },
            'current_time'        => function () { return time(); },
            'is_wp_error'         => function ($v) { return $v instanceof \WP_Error; },
            'wp_get_current_user' => function () { return (object) ['user_login' => 'guest', 'display_name' => 'Guest']; },
        ]);
        $this->inventory = Mockery::mock();
        $this->inventory->shouldReceive('get_room_types')->andReturn([
            ['type' => '4 Beds Room', 'room_capacity' => 4],
            ['type' => 'Hostel Bed (Male)', 'room_capacity' => 1],
        ]);
        $this->inventory->shouldReceive('get_event_info')->andReturn(null);
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = [];
        \GFAPI::reset();
        parent::tearDown();
    }

    private function make(string $class)
    {
        $session = Mockery::mock();
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($this->inventory);
        return new $class(self::FORM_ID, $session);
    }

    private function form($booking): array
    {
        $ids = array_merge(range(1, 110), array_values(array_filter($booking->fields(), 'is_int')));
        $fields = array_map(static fn($id) => (object) [
            'id' => $id, 'pageNumber' => 2, 'type' => 'text', 'choices' => [],
            'failed_validation' => false, 'validation_message' => '',
        ], array_values(array_unique($ids)));
        return ['id' => self::FORM_ID, 'fields' => $fields];
    }

    /** Two members, two nights, room for four: 2 x 30 x 2 = 120. */
    private function submitBooking(array $overrides = [], int $sourcePage = 3): void
    {
        $arrival = strtotime('+30 days');
        $_POST = $overrides + [
            'gform_source_page_number_5' => (string) $sourcePage,
            'gform_target_page_number_5' => '0',
            'input_4'  => date('m/d/Y', $arrival),
            'input_5'  => date('m/d/Y', strtotime('+2 days', $arrival)),
            'input_6'  => '4 Beds Room',
            'input_71' => '4',
            'input_9'  => '2',
            'input_10' => 'Ann Example', 'input_11' => 'Adult', 'input_12' => 'Member',
            'input_13' => 'Bob Example', 'input_14' => 'Adult', 'input_15' => 'Member',
            'input_66' => '$120.00',
            'input_81' => '',
            'input_86' => '',
        ];
    }

    private function process($booking): void
    {
        $form = $this->form($booking);
        $booking->handle_pre_process($form);
        $method = new \ReflectionMethod(\GravityBooking::class, 'handle_pre_validation');
        $method->invoke($booking, $form);
    }

    public function test_winter_subtotal_is_recalculated(): void
    {
        $this->submitBooking(['input_66' => '$1.00']);
        $this->process($this->make(SecurityWinterBooking::class));
        $this->assertSame('$120.00', $_POST['input_66']);
    }

    public function test_honest_winter_booking_is_unchanged(): void
    {
        $this->submitBooking();
        $before = $_POST;
        $this->process($this->make(SecurityWinterBooking::class));
        $this->assertEquals($before, array_intersect_key($_POST, $before));
    }

    public function test_room_capacity_from_the_browser_does_not_lower_the_minimum_charge(): void
    {
        // One person in a room for four pays for two.
        $this->submitBooking(['input_9' => '1', 'input_71' => '1', 'input_66' => '$60.00']);
        $this->process($this->make(SecurityWinterBooking::class));
        $this->assertSame('4', $_POST['input_71']);
        $this->assertSame('$120.00', $_POST['input_66']);
    }

    public function test_guests_beyond_the_stated_number_are_removed(): void
    {
        $this->submitBooking([
            'input_17' => 'Hostel Guest', 'input_19' => 'Adult', 'input_20' => 'Member',
            'input_27' => 'Extra Guest', 'input_28' => 'Adult', 'input_29' => 'Member',
        ]);
        $this->process($this->make(SecurityWinterBooking::class));
        foreach ([17, 19, 20, 27, 28, 29] as $id) {
            $this->assertArrayNotHasKey("input_$id", $_POST);
        }
        $this->assertSame('Ann Example', $_POST['input_10']);
        $this->assertSame('Bob Example', $_POST['input_13']);
        $this->assertSame('$120.00', $_POST['input_66']);
    }

    public function test_hostel_booking_keeps_only_the_hostel_guest(): void
    {
        $this->submitBooking([
            'input_6' => 'Hostel Bed (Male)', 'input_9' => '',
            'input_17' => 'Hostel Guest', 'input_19' => 'Adult', 'input_20' => 'Member',
        ]);
        $this->process($this->make(SecurityWinterBooking::class));
        $this->assertSame('Hostel Guest', $_POST['input_17']);
        $this->assertArrayNotHasKey('input_10', $_POST);
        $this->assertArrayNotHasKey('input_13', $_POST);
        $this->assertSame('$60.00', $_POST['input_66']);
    }

    /** @dataProvider bookingClasses */
    public function test_booking_without_login_is_refused(string $class): void
    {
        Functions\when('is_user_logged_in')->justReturn(false);
        $this->inventory->shouldNotReceive('get_available_room');
        $this->submitBooking();
        $booking = $this->make($class);
        $form = $this->form($booking);
        $booking->handle_pre_process($form);
        $result = $booking->handle_validation(['is_valid' => true, 'form' => $form]);
        $this->assertFalse($result['is_valid']);
    }

    /** @dataProvider bookingClasses */
    public function test_form_is_shown_only_after_login(string $class): void
    {
        Functions\stubs([
            'esc_html' => null, 'esc_url' => null,
            'get_permalink' => fn() => 'https://example.com/booking/',
            'wp_login_url' => fn($to) => 'https://example.com/login?to=' . $to,
        ]);
        $booking = $this->make($class);
        $this->assertSame('<form></form>', $booking->handle_form_html('<form></form>'));
        Functions\when('is_user_logged_in')->justReturn(false);
        $html = $booking->handle_form_html('<form></form>');
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringContainsString('login?to=https://example.com/booking/', $html);
    }

    /** @dataProvider bookingClasses */
    public function test_visitor_cannot_send_discount_adjustment_or_offline_payment(string $class): void
    {
        $this->submitBooking([
            'input_81' => '-50', 'input_86' => '-$120.00',
            'input_83_1' => 'offline payment', 'input_83' => 'offline payment',
        ]);
        $this->process($this->make($class));
        $this->assertSame('$0.00', $_POST['input_81']);
        $this->assertSame('$0.00', $_POST['input_86']);
        $this->assertArrayNotHasKey('input_83', $_POST);
        $this->assertArrayNotHasKey('input_83_1', $_POST);
    }

    /** @dataProvider bookingClasses */
    public function test_administrator_keeps_adjustment_and_offline_payment(string $class): void
    {
        $this->isAdmin = true;
        $this->submitBooking(['input_86' => '-120.00', 'input_83_1' => 'offline payment']);
        $this->process($this->make($class));
        $this->assertSame('-120.00', $_POST['input_86']);
        $this->assertSame('offline payment', $_POST['input_83_1']);
    }

    /** @dataProvider bookingClasses */
    public function test_values_are_not_replaced_between_pages(string $class): void
    {
        $this->submitBooking(['gform_target_page_number_5' => '3', 'input_66' => 'x']);
        $this->process($this->make($class));
        $this->assertSame('x', $_POST['input_66']);
    }

    public function bookingClasses(): array
    {
        return ['winter' => [SecurityWinterBooking::class], 'summer' => [SecuritySummerBooking::class]];
    }

    public function test_summer_subtotal_is_recalculated(): void
    {
        $booking = $this->make(SecuritySummerBooking::class);
        $method = new \ReflectionMethod(\GravitySummerBooking::class, 'getPersonFieldIdMap');
        $method->setAccessible(true);
        [$name, $age, $membership] = $method->invoke($booking)[0];
        $this->submitBooking([
            'input_9' => '1', "input_$name" => 'Ann Example', "input_$age" => 'Adult',
            "input_$membership" => 'Member', 'input_66' => '$0.01',
        ]);
        foreach ($method->invoke($booking) as $i => $ids) {
            foreach ($i ? $ids : [] as $id) {
                unset($_POST["input_$id"]);
            }
        }
        $this->process($booking);
        $this->assertSame('$60.00', $_POST['input_66']);
    }

    /** @dataProvider pages */
    public function test_final_submission_checks_every_page(int $sourcePage): void
    {
        $this->inventory->shouldReceive('get_available_room')->andReturn([]);
        $this->submitBooking(['input_10' => ''], $sourcePage);
        $booking = $this->make(SecurityWinterBooking::class);
        $form = $this->form($booking);
        $booking->handle_pre_process($form);
        $result = $booking->handle_validation(['is_valid' => true, 'form' => $form, 'failed_validation_page' => $sourcePage]);

        $byId = array_column($result['form']['fields'], null, 'id');
        $this->assertFalse($result['is_valid']);
        $this->assertTrue($byId[10]->failed_validation, 'The name is required.');
        $this->assertTrue($byId[6]->failed_validation, 'The room is taken.');
        $this->assertSame(2, $result['failed_validation_page']);
    }

    public function pages(): array
    {
        return ['page 1' => [1], 'page 3' => [3], 'page that does not exist' => [99]];
    }

    /** @dataProvider reservationClasses */
    public function test_editing_cancels_only_the_reservation_of_the_entry(string $class, string $stored, array $expected): void
    {
        $this->submitBooking(['input_38' => '999', 'new_journal_id' => '999']);
        \GFAPI::$next_entry = ['id' => 7, 'form_id' => self::FORM_ID, 38 => $stored];
        $this->inventory->shouldReceive('get_available_rooms')->andReturn([]);
        $this->inventory->shouldReceive('get_available_rooms_with_cancellation')->andReturn([]);
        $this->inventory->shouldReceive('batch_reserve')->once()
            ->with(Mockery::any(), Mockery::any(), $expected)
            ->andReturn(new \LBRetVal(true, [124]));

        $booking = $this->make($class);
        $map = array_column($this->form($booking)['fields'], null, 'id');
        $booking->rereserve(['is_valid' => true], $map);
        $entry = $booking->handle_pre_update(['id' => 7, 'form_id' => self::FORM_ID, 38 => $stored], []);
        $this->assertNotSame('999', $entry[38]);
    }

    public function reservationClasses(): array
    {
        return [
            'winter' => [SecurityWinterBooking::class, '123', ['123']],
            'summer' => [SecuritySummerBooking::class, '[121,122]', [121, 122]],
        ];
    }
}
