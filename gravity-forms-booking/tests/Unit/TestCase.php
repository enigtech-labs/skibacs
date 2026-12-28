<?php

namespace Tests\Unit;

use Brain\Monkey;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Base test case for all unit tests in this plugin.
 *
 * Responsibilities:
 *  - Call Brain\Monkey\setUp() before each test so that Brain Monkey can
 *    intercept WordPress function calls and Mockery can create test doubles.
 *  - Call Brain\Monkey\tearDown() after each test, which also calls
 *    Mockery::close() internally (verifying expectations and freeing mocks).
 *
 * Usage:
 *   class MyTest extends \Tests\Unit\TestCase { ... }
 */
abstract class TestCase extends PHPUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Monkey\Functions\when('wp_unslash')->returnArg();
        Monkey\Functions\when('sanitize_key')->alias(
            static fn($key) => preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key))
        );
        Monkey\Functions\when('is_user_logged_in')->justReturn(true);
        Monkey\Functions\when('absint')->alias(static fn($value) => abs((int) $value));
    }

    protected function tearDown(): void
    {
        // Tell PHPUnit about any Mockery expectations that were verified, so
        // tests that rely solely on mock expectations are not flagged as risky.
        // Must be called before Mockery::close() (which Brain Monkey triggers).
        $this->addToAssertionCount(
            \Mockery::getContainer()->mockery_getExpectationCount()
        );

        Monkey\tearDown(); // verifies Mockery expectations and closes containers
        parent::tearDown();
    }
}
