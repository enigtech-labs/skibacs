<?php

namespace Tests\Unit;

use skibacs\lodge\core\Result;

/**
 * Unit tests for the Result class in build/scoped/cls-util.php.
 *
 * Result is a simple value object for AJAX-style responses with
 * success, message, value, and extra fields plus factory methods.
 */
class ResultTest extends TestCase
{
    public function test_constructor_defaults(): void
    {
        $r = new Result();
        $this->assertTrue($r->success);
        $this->assertSame('', $r->message);
        $this->assertNull($r->value);
        $this->assertSame([], $r->extra);
    }

    public function test_constructor_with_all_args(): void
    {
        $r = new Result(false, 'oops', 42, ['key' => 'val']);
        $this->assertFalse($r->success);
        $this->assertSame('oops', $r->message);
        $this->assertSame(42, $r->value);
        $this->assertSame(['key' => 'val'], $r->extra);
    }

    public function test_toArray_contains_all_fields(): void
    {
        $r = new Result(true, 'ok', ['data'], ['x' => 1]);
        $arr = $r->toArray();

        $this->assertSame(true, $arr['success']);
        $this->assertSame('ok', $arr['message']);
        $this->assertSame(['data'], $arr['value']);
        $this->assertSame(['x' => 1], $arr['extra']);
    }

    public function test_true_returns_singleton(): void
    {
        $a = Result::true();
        $b = Result::true();

        $this->assertSame($a, $b);
        $this->assertTrue($a->success);
        $this->assertSame('Success', $a->message);
    }

    public function test_success_factory(): void
    {
        $r = Result::success('Created', 123, ['id' => 1]);

        $this->assertTrue($r->success);
        $this->assertSame('Created', $r->message);
        $this->assertSame(123, $r->value);
        $this->assertSame(['id' => 1], $r->extra);
    }

    public function test_failure_factory(): void
    {
        $r = Result::failure('Not found', null, ['code' => 404]);

        $this->assertFalse($r->success);
        $this->assertSame('Not found', $r->message);
        $this->assertNull($r->value);
        $this->assertSame(['code' => 404], $r->extra);
    }

    public function test_failure_factory_defaults(): void
    {
        $r = Result::failure();

        $this->assertFalse($r->success);
        $this->assertSame('Failure', $r->message);
    }
}
