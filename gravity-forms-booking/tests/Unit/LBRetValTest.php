<?php

namespace Tests\Unit;

/**
 * Tests for LBRetVal — the plugin's lightweight operation-result wrapper.
 *
 * LBRetVal is a pure value object with no WordPress dependencies, making it
 * the simplest class to test and a good baseline for CI health.
 *
 * @see include/cls-common.php
 */
class LBRetValTest extends TestCase
{
    // ------------------------------------------------------------------
    // Constructor
    // ------------------------------------------------------------------

    public function test_success_flag_is_stored(): void
    {
        $result = new \LBRetVal(true, 'some-value');

        $this->assertTrue($result->success);
    }

    public function test_failure_flag_is_stored(): void
    {
        $result = new \LBRetVal(false, null, 'Something went wrong');

        $this->assertFalse($result->success);
    }

    public function test_value_is_stored(): void
    {
        $result = new \LBRetVal(true, ['room' => 'A1', 'qty' => 2]);

        $this->assertSame(['room' => 'A1', 'qty' => 2], $result->value);
    }

    public function test_error_message_is_stored(): void
    {
        $result = new \LBRetVal(false, null, 'Room unavailable');

        $this->assertSame('Room unavailable', $result->error);
    }

    public function test_extra_data_is_stored(): void
    {
        $extra  = ['entry_id' => 42, 'lodge_id' => 99];
        $result = new \LBRetVal(true, null, '', $extra);

        $this->assertSame($extra, $result->extra);
    }

    public function test_defaults_produce_empty_error_and_extra(): void
    {
        $result = new \LBRetVal(true, 'anything');

        $this->assertSame('', $result->error);
        $this->assertSame([], $result->extra);
    }

    // ------------------------------------------------------------------
    // Static factory: true()
    // ------------------------------------------------------------------

    public function test_true_factory_returns_successful_instance(): void
    {
        $result = \LBRetVal::true();

        $this->assertTrue($result->success);
    }

    public function test_true_factory_returns_same_instance_every_call(): void
    {
        // LBRetVal::true() uses a static variable, so it must always return
        // the identical object — callers must never mutate it.
        $a = \LBRetVal::true();
        $b = \LBRetVal::true();

        $this->assertSame($a, $b);
    }

    public function test_true_singleton_has_empty_error(): void
    {
        $result = \LBRetVal::true();

        $this->assertSame('', $result->error);
        $this->assertEmpty($result->extra);
    }
}
