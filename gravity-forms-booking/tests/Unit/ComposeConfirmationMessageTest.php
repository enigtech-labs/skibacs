<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Testable summer booking that bypasses constructors and exposes compose_confirmation_message.
 */
class ConfirmationTestableSummerBooking extends \GravitySummerBooking
{
    public function __construct()
    {
        $this->lodge_id = 100;
    }

    public function setPricing(array $pricing): void
    {
        $ref = new \ReflectionClass(\GravityBooking::class);
        $prop = $ref->getProperty('pricing');
        $prop->setAccessible(true);
        $prop->setValue($this, $pricing);
    }

    public function exposeComposeConfirmationMessage(array $entry, string $template): string
    {
        return $this->compose_confirmation_message($entry, $template);
    }
}

/**
 * Testable winter booking that bypasses constructors and exposes compose_confirmation_message.
 */
class ConfirmationTestableWinterBooking extends \GravityWinterBooking
{
    public function __construct()
    {
        $this->lodge_id = 99;
    }

    public function setPricing(array $pricing): void
    {
        $ref = new \ReflectionClass(\GravityBooking::class);
        $prop = $ref->getProperty('pricing');
        $prop->setAccessible(true);
        $prop->setValue($this, $pricing);
    }

    public function exposeComposeConfirmationMessage(array $entry, string $template): string
    {
        return $this->compose_confirmation_message($entry, $template);
    }
}

/**
 * Tests that compose_confirmation_message correctly replaces [[Placeholder]] tags
 * when reading from an $entry array (no $_POST / wp_get_current_user dependency).
 *
 * This covers the Stripe-webhook scenario where notifications fire without
 * form-submission context.
 */
class ComposeConfirmationMessageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Functions\stubs([
            'rgar' => function ($arr, $key) { return $arr[$key] ?? ''; },
            'rgpost' => function ($key) { return $_POST[$key] ?? ''; },
        ]);
    }

    // ------------------------------------------------------------------
    // Summer booking
    // ------------------------------------------------------------------

    private function makeSummerBooking(): ConfirmationTestableSummerBooking
    {
        $pricing = [
            'member'     => ['adult' => 30, 'child' => 15],
            'non_member' => ['adult' => 50, 'child' => 25],
        ];

        $user = Mockery::mock(\WP_User::class);
        $user->first_name = 'John';
        $user->last_name = 'Doe';

        Functions\expect('get_userdata')->andReturn($user);

        $booking = new ConfirmationTestableSummerBooking();
        $booking->setPricing($pricing);
        return $booking;
    }

    private function makeSummerEntry(): array
    {
        return [
            'id'           => 42,
            'created_by'   => 1,
            'date_created' => '2026-07-01 10:00:00',
            4              => '2026-07-15',   // arrival_date
            5              => '2026-07-18',   // departure_date
            66             => '90.00',        // subtotal
            86             => '0.00',         // adjustment
            64             => '90.00',        // total
            77             => '555-1234',     // phone
            76             => 'john@test.com',// email
            // address subfields
            '67.1'         => '123 Main St',
            '67.2'         => '',
            '67.3'         => 'Denver',
            '67.4'         => 'CO',
            '67.5'         => '80202',
            '67.6'         => 'US',
            // person 1 (field IDs from summer getPersonFieldIdMap)
            10             => 'Alice Smith',
            11             => 'adult',
            12             => 'Member',
            93             => 'Female',
        ];
    }

    public function test_summer_replaces_all_placeholders_from_entry(): void
    {
        Functions\expect('format_currency')
            ->andReturnUsing(function ($v) { return '$' . number_format((float)$v, 2); });

        $booking = $this->makeSummerBooking();
        $entry = $this->makeSummerEntry();

        $template = 'Hi [[FirstName]], order #[[EntryID]], conf [[ConfirmationNumber]], '
            . 'created [[CreatedAt]], arrive [[ArrivalDate]], depart [[DepartureDate]], '
            . 'guests [[Guests]], product [[Product]], qty [[Quantity]], price [[Price]], '
            . 'sub [[SubTotal]], disc [[Discount]], adj [[Adjustment]], total [[Total]], '
            . 'addr [[Address]], phone [[Phone]]';

        $result = $booking->exposeComposeConfirmationMessage($entry, $template);

        // No unreplaced placeholders should remain
        $this->assertStringNotContainsString('[[', $result);
        $this->assertStringNotContainsString(']]', $result);

        // Check key values
        $this->assertStringContainsString('Hi John', $result);
        $this->assertStringContainsString('order #42', $result);
        $this->assertStringContainsString('42-doe', $result);
        $this->assertStringContainsString('2026-07-15', $result);
        $this->assertStringContainsString('2026-07-18', $result);
        $this->assertStringContainsString('Alice Smith', $result);
        $this->assertStringContainsString('555-1234', $result);
        $this->assertStringContainsString('Denver', $result);
    }

    public function test_summer_does_not_crash_when_no_post_data(): void
    {
        Functions\expect('format_currency')
            ->andReturnUsing(function ($v) { return '$' . number_format((float)$v, 2); });

        // Ensure $_POST is empty — simulating Stripe webhook context
        $_POST = [];

        $booking = $this->makeSummerBooking();
        $entry = $this->makeSummerEntry();

        $template = '[[FirstName]] - [[ArrivalDate]] - [[Total]]';
        $result = $booking->exposeComposeConfirmationMessage($entry, $template);

        $this->assertStringNotContainsString('[[', $result);
        $this->assertStringContainsString('John', $result);
        $this->assertStringContainsString('2026-07-15', $result);
    }

    // ------------------------------------------------------------------
    // Winter booking
    // ------------------------------------------------------------------

    private function makeWinterBooking(): ConfirmationTestableWinterBooking
    {
        $pricing = [
            'member'     => ['adult' => 40, 'child' => 20],
            'non_member' => ['adult' => 60, 'child' => 30],
        ];

        $user = Mockery::mock(\WP_User::class);
        $user->first_name = 'Jane';
        $user->last_name = 'Smith';

        Functions\expect('get_userdata')->andReturn($user);

        $booking = new ConfirmationTestableWinterBooking();
        $booking->setPricing($pricing);
        return $booking;
    }

    private function makeWinterEntry(): array
    {
        return [
            'id'           => 99,
            'created_by'   => 2,
            'date_created' => '2026-12-20 14:00:00',
            4              => '2026-12-25',   // arrival_date
            5              => '2026-12-28',   // departure_date
            6              => 'Private Room', // room_type
            71             => 4,              // room_capacity
            9              => 2,              // number_of_persons
            21             => 'Winter 2026',  // season
            66             => '240.00',       // subtotal
            86             => '-10.00',       // adjustment
            64             => '230.00',       // total
            77             => '555-9876',     // phone
            76             => 'jane@test.com',// email
            // address subfields
            '67.1'         => '456 Oak Ave',
            '67.2'         => 'Apt 2',
            '67.3'         => 'Boulder',
            '67.4'         => 'CO',
            '67.5'         => '80301',
            '67.6'         => 'US',
            // person fields (winter uses index 1+ for non-hostel)
            10             => 'Jane Smith',
            11             => 'adult',
            12             => 'Member',
            13             => 'Tom Smith',
            14             => '12 & under',
            15             => 'Member',
        ];
    }

    public function test_winter_replaces_all_placeholders_from_entry(): void
    {
        Functions\expect('format_currency')
            ->andReturnUsing(function ($v) { return '$' . number_format((float)$v, 2); });

        $booking = $this->makeWinterBooking();
        $entry = $this->makeWinterEntry();

        $template = 'Hi [[FirstName]], order #[[EntryID]], conf [[ConfirmationNumber]], '
            . 'created [[CreatedAt]], room [[RoomType]], season [[Season]], '
            . 'arrive [[ArrivalDate]], depart [[DepartureDate]], '
            . 'guests [[Guests]], price [[Price]], '
            . 'sub [[SubTotal]], disc [[Discount]], adj [[Adjustment]], total [[Total]], '
            . 'addr [[Address]], phone [[Phone]], min [[MinimumChargePolicy]]';

        $result = $booking->exposeComposeConfirmationMessage($entry, $template);

        // No unreplaced placeholders should remain
        $this->assertStringNotContainsString('[[', $result);
        $this->assertStringNotContainsString(']]', $result);

        // Check key values
        $this->assertStringContainsString('Hi Jane', $result);
        $this->assertStringContainsString('order #99', $result);
        $this->assertStringContainsString('99-smith', $result);
        $this->assertStringContainsString('Private Room', $result);
        $this->assertStringContainsString('Winter 2026', $result);
        $this->assertStringContainsString('2026-12-25', $result);
        $this->assertStringContainsString('Jane Smith', $result);
        $this->assertStringContainsString('Tom Smith', $result);
        $this->assertStringContainsString('555-9876', $result);
        $this->assertStringContainsString('Boulder', $result);
    }

    public function test_winter_does_not_crash_when_no_post_data(): void
    {
        Functions\expect('format_currency')
            ->andReturnUsing(function ($v) { return '$' . number_format((float)$v, 2); });

        $_POST = [];

        $booking = $this->makeWinterBooking();
        $entry = $this->makeWinterEntry();

        $template = '[[FirstName]] - [[ArrivalDate]] - [[Total]] - [[RoomType]]';
        $result = $booking->exposeComposeConfirmationMessage($entry, $template);

        $this->assertStringNotContainsString('[[', $result);
        $this->assertStringContainsString('Jane', $result);
        $this->assertStringContainsString('2026-12-25', $result);
        $this->assertStringContainsString('Private Room', $result);
    }

    /** @dataProvider seasons */
    public function test_submitted_values_are_escaped(string $season, string $nameField): void
    {
        Functions\expect('format_currency')
            ->andReturnUsing(function ($v) { return '$' . number_format((float)$v, 2); });
        $booking = $season === 'winter' ? $this->makeWinterBooking() : $this->makeSummerBooking();
        $entry = $season === 'winter' ? $this->makeWinterEntry() : $this->makeSummerEntry();
        $entry[$nameField] = '<img src=x onerror=alert(1)>';
        $entry['67.1'] = '<script>alert(2)</script>';
        $entry[77] = '<b>555</b>';

        $result = $booking->exposeComposeConfirmationMessage($entry, '[[Guests]] [[Address]] [[Phone]]');

        $this->assertStringNotContainsString('<img', $result);
        $this->assertStringNotContainsString('<script', $result);
        $this->assertStringNotContainsString('<b>', $result);
        $this->assertStringContainsString('&lt;img', $result);
    }

    public function seasons(): array
    {
        return ['summer' => ['summer', '10'], 'winter' => ['winter', '10']];
    }
}
