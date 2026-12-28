<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\lesson\RegistrationSession;

/**
 * Tests for RegistrationSession::validate_pricing().
 *
 * validate_pricing() is a public method with pure validation logic
 * (no WP function calls). It throws Exception on invalid structures.
 */
class PricingValidationTest extends TestCase
{
    /** @var RegistrationSession */
    private $session;

    protected function setUp(): void
    {
        parent::setUp();

        // Stub WP functions needed by Session constructor
        Functions\stubs([
            'add_filter'    => null,
            'add_action'    => null,
            'get_option'    => function () { return false; },
            'update_option' => function () { return true; },
            'delete_option' => function () { return true; },
        ]);

        // Create session via reflection (bypass singleton + private constructor)
        $ref = new \ReflectionClass(RegistrationSession::class);
        $this->session = $ref->newInstanceWithoutConstructor();
    }

    // ------------------------------------------------------------------
    // Valid structures
    // ------------------------------------------------------------------

    public function test_valid_pricing_structure_passes(): void
    {
        $pricing = [
            'adult' => [
                'choices' => [
                    'Beginner Ski' => [
                        'label' => 'Beginner Ski',
                        'member' => 50,
                        'guest' => 75,
                        'instructor' => 0,
                        'limit' => 20,
                    ],
                ],
            ],
        ];

        // Should not throw
        $this->session->validate_pricing($pricing);
        $this->addToAssertionCount(1);
    }

    public function test_valid_multi_group_pricing(): void
    {
        $pricing = [
            'adult' => [
                'choices' => [
                    'Beginner' => ['member' => 50, 'guest' => 75, 'instructor' => 0],
                    'Advanced' => ['member' => 60, 'guest' => 85, 'instructor' => 0],
                ],
            ],
            'youth' => [
                'choices' => [
                    'Beginner' => ['member' => 40, 'guest' => 55, 'instructor' => 0],
                ],
            ],
            'jetsters' => [
                'choices' => [
                    'Intro' => ['member' => 30, 'guest' => 45, 'instructor' => 0],
                ],
            ],
        ];

        $this->session->validate_pricing($pricing);
        $this->addToAssertionCount(1);
    }

    public function test_missing_tiers_are_allowed(): void
    {
        // Tiers like 'member', 'guest', 'instructor' are optional
        $pricing = [
            'adult' => [
                'choices' => [
                    'Beginner' => ['label' => 'Beginner', 'limit' => 10],
                ],
            ],
        ];

        $this->session->validate_pricing($pricing);
        $this->addToAssertionCount(1);
    }

    public function test_zero_price_is_valid(): void
    {
        $pricing = [
            'adult' => [
                'choices' => [
                    'Free Lesson' => ['member' => 0, 'guest' => 0, 'instructor' => 0],
                ],
            ],
        ];

        $this->session->validate_pricing($pricing);
        $this->addToAssertionCount(1);
    }

    public function test_string_numeric_price_is_valid(): void
    {
        $pricing = [
            'adult' => [
                'choices' => [
                    'Beginner' => ['member' => '50.00', 'guest' => '75', 'instructor' => '0'],
                ],
            ],
        ];

        $this->session->validate_pricing($pricing);
        $this->addToAssertionCount(1);
    }

    // ------------------------------------------------------------------
    // Invalid structures
    // ------------------------------------------------------------------

    public function test_empty_pricing_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('empty');

        $this->session->validate_pricing([]);
    }

    public function test_group_not_array_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("group 'adult' is not an array");

        $this->session->validate_pricing(['adult' => 'invalid']);
    }

    public function test_missing_choices_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("missing 'choices'");

        $this->session->validate_pricing([
            'adult' => ['label' => 'Adult Group'],
        ]);
    }

    public function test_choices_not_array_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("missing 'choices'");

        $this->session->validate_pricing([
            'adult' => ['choices' => 'not-an-array'],
        ]);
    }

    public function test_lesson_not_array_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("is not an array");

        $this->session->validate_pricing([
            'adult' => [
                'choices' => [
                    'Beginner' => 'flat-value',
                ],
            ],
        ]);
    }

    public function test_non_numeric_member_price_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("must be numeric");

        $this->session->validate_pricing([
            'adult' => [
                'choices' => [
                    'Beginner' => ['member' => 'free', 'guest' => 75],
                ],
            ],
        ]);
    }

    public function test_non_numeric_guest_price_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("must be numeric");

        $this->session->validate_pricing([
            'adult' => [
                'choices' => [
                    'Beginner' => ['member' => 50, 'guest' => 'N/A'],
                ],
            ],
        ]);
    }

    public function test_non_numeric_instructor_price_throws(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("must be numeric");

        $this->session->validate_pricing([
            'adult' => [
                'choices' => [
                    'Beginner' => ['instructor' => 'waived'],
                ],
            ],
        ]);
    }
}
