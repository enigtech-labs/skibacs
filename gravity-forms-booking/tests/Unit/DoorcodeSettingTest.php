<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/**
 * Tests for DoorcodeSetting validation and utility methods.
 *
 * Covers:
 *  - save_doorcode() validation rules (empty code, invalid date, template)
 *  - generate_door_code() format
 *  - default_effective_date() format
 *  - get_doorcode_options() defaults
 */
class DoorcodeSettingTest extends TestCase
{
    /** @var \DoorcodeSetting */
    private $sut;

    /** @var \ReflectionClass */
    private $reflection;

    protected function setUp(): void
    {
        parent::setUp();

        Functions\stubs([
            'get_option'    => function () { return []; },
            'update_option' => function () { return true; },
        ]);

        // Build a minimal session mock
        $inventoryMgr = Mockery::mock();
        $inventoryMgr->shouldReceive('log_into_journal')->andReturn(true);

        $session = Mockery::mock();
        $session->shouldReceive('get_config')->andReturn([
            'winter_booking' => ['lodge_id' => 99],
        ]);
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($inventoryMgr);

        // Create DoorcodeSetting instance
        $this->sut = new \DoorcodeSetting($session, 'test_parent', [
            'id'     => 'doorcode',
            'action' => 'save_doorcode',
        ]);

        $this->reflection = new \ReflectionClass(\DoorcodeSetting::class);
    }

    private function invokeMethod(string $name, array $args = [])
    {
        $method = $this->reflection->getMethod($name);
        $method->setAccessible(true);
        return $method->invokeArgs($this->sut, $args);
    }

    // ------------------------------------------------------------------
    // generate_door_code()
    // ------------------------------------------------------------------

    public function test_generate_door_code_returns_6_digit_string(): void
    {
        $code = \DoorcodeSetting::generate_door_code();

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
    }

    public function test_generate_door_code_is_zero_padded(): void
    {
        // Call multiple times to verify format consistency
        for ($i = 0; $i < 10; $i++) {
            $code = \DoorcodeSetting::generate_door_code();
            $this->assertSame(6, strlen($code), "Code '$code' should be exactly 6 digits");
        }
    }

    // ------------------------------------------------------------------
    // default_effective_date()
    // ------------------------------------------------------------------

    public function test_default_effective_date_returns_first_of_next_month(): void
    {
        $date = \DoorcodeSetting::default_effective_date();

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-01$/', $date);

        // Should be in the future (or today if today is the 1st of next month)
        $this->assertGreaterThanOrEqual(date('Y-m-01'), $date);
    }

    // ------------------------------------------------------------------
    // get_doorcode_options() defaults
    // ------------------------------------------------------------------

    public function test_get_doorcode_options_fills_defaults(): void
    {
        $opts = \DoorcodeSetting::get_doorcode_options();

        $this->assertNotEmpty($opts['current_door_code']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $opts['current_door_code']);
        $this->assertSame('', $opts['new_door_code']);
        $this->assertSame('', $opts['new_door_code_effective']);
        $this->assertFalse($opts['doorcode_enabled']);
    }

    // ------------------------------------------------------------------
    // save_doorcode() validation
    // ------------------------------------------------------------------

    public function test_save_doorcode_empty_code_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('door code cannot be empty');

        $this->invokeMethod('save_doorcode', [[
            'new_door_code' => '',
            'new_door_code_effective' => '2026-12-01',
            'message_template' => 'Your code is {door_code}',
        ]]);
    }

    public function test_save_doorcode_non_digit_code_is_stripped_to_empty(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('door code cannot be empty');

        $this->invokeMethod('save_doorcode', [[
            'new_door_code' => 'abc',
            'new_door_code_effective' => '2026-12-01',
            'message_template' => 'Your code is {door_code}',
        ]]);
    }

    public function test_save_doorcode_invalid_date_format_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Effective date is invalid');

        $this->invokeMethod('save_doorcode', [[
            'new_door_code' => '123456',
            'new_door_code_effective' => '12/01/2026',
            'message_template' => 'Your code is {door_code}',
        ]]);
    }

    public function test_save_doorcode_past_date_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('today or later');

        $this->invokeMethod('save_doorcode', [[
            'new_door_code' => '123456',
            'new_door_code_effective' => '2020-01-01',
            'message_template' => 'Your code is {door_code}',
        ]]);
    }

    public function test_save_doorcode_empty_template_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Message template is required');

        $this->invokeMethod('save_doorcode', [[
            'new_door_code' => '123456',
            'new_door_code_effective' => '2030-01-01',
            'message_template' => '',
        ]]);
    }

    public function test_save_doorcode_template_missing_placeholder_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('must include {door_code}');

        $this->invokeMethod('save_doorcode', [[
            'new_door_code' => '123456',
            'new_door_code_effective' => '2030-01-01',
            'message_template' => 'Here is your access code.',
        ]]);
    }

    public function test_save_doorcode_valid_input_succeeds(): void
    {
        $result = $this->invokeMethod('save_doorcode', [[
            'new_door_code' => '654321',
            'new_door_code_effective' => '2030-06-15',
            'message_template' => 'Your door code is {door_code}. Welcome!',
            'doorcode_enabled' => '1',
        ]]);

        $this->assertStringContainsString('654321', $result);
        $this->assertStringContainsString('2030-06-15', $result);
    }

    public function test_save_doorcode_strips_non_digits_from_code(): void
    {
        $result = $this->invokeMethod('save_doorcode', [[
            'new_door_code' => 'abc123def456',
            'new_door_code_effective' => '2030-06-15',
            'message_template' => 'Code: {door_code}',
        ]]);

        // After stripping non-digits: '123456'
        $this->assertStringContainsString('123456', $result);
    }
}
