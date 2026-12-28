<?php

namespace Tests\Integration;

/**
 * Layer 3 integration test for role attribute assignment.
 *
 * Verifies that get_role_attribute() uses real WordPress user roles
 * to determine the correct pricing_tier and max_group_size following
 * the priority: instructor > member > guest.
 *
 * Scenario covered:
 *  - Role attribute assignment (regression scenario 39)
 */
class RoleAttributeIntegrationTest extends TestCase
{
    private const ROLE_ATTRIBUTES = [
        'instructor' => [
            'pricing_tier'   => 'instructor',
            'max_group_size' => 6,
        ],
        'member' => [
            'pricing_tier'   => 'member',
            'max_group_size' => 6,
        ],
        'guest' => [
            'pricing_tier'   => 'guest',
            'max_group_size' => 2,
        ],
    ];

    private const CONFIG = [
        'group-lesson-registration' => [
            'form_id'         => 99,
            'finger_print'    => 'test',
            'fid_map'         => [],
            'role_attributes' => self::ROLE_ATTRIBUTES,
        ],
    ];

    public function setUp(): void
    {
        parent::setUp();

        // Register custom roles that the plugin uses.
        if (!get_role('instructor')) {
            add_role('instructor', 'Instructor');
        }
        if (!get_role('member')) {
            add_role('member', 'Member');
        }
        if (!get_role('guest')) {
            add_role('guest', 'Guest');
        }
    }

    private function createGravityLesson(): \skibacs\lesson\GravityLessonRegistration
    {
        $session = new \stdClass();
        $session->form_id = 99;
        $session->config = self::CONFIG;

        return new \skibacs\lesson\GravityLessonRegistration($session);
    }

    /**
     * Helper: call the private get_role_attribute() via reflection.
     */
    private function getRoleAttribute(\skibacs\lesson\GravityLessonRegistration $sut, string $key)
    {
        // Reset the cached role_attributes so it re-evaluates.
        $ref = new \ReflectionProperty($sut, 'role_attributes');
        $ref->setAccessible(true);
        $ref->setValue($sut, null);

        $method = new \ReflectionMethod($sut, 'get_role_attribute');
        $method->setAccessible(true);

        return $method->invoke($sut, $key);
    }

    // ── Priority tests ───────────────────────────────────────────────────────

    public function test_instructor_role_gets_instructor_tier(): void
    {
        $user_id = self::factory()->user->create(['role' => 'instructor']);
        wp_set_current_user($user_id);

        $sut = $this->createGravityLesson();

        $this->assertSame('instructor', $this->getRoleAttribute($sut, 'pricing_tier'));
        $this->assertSame(6, $this->getRoleAttribute($sut, 'max_group_size'));
        $this->assertSame('instructor', $this->getRoleAttribute($sut, 'matched_role'));
    }

    public function test_member_role_gets_member_tier(): void
    {
        $user_id = self::factory()->user->create(['role' => 'member']);
        wp_set_current_user($user_id);

        $sut = $this->createGravityLesson();

        $this->assertSame('member', $this->getRoleAttribute($sut, 'pricing_tier'));
        $this->assertSame('member', $this->getRoleAttribute($sut, 'matched_role'));
    }

    public function test_guest_role_gets_guest_tier(): void
    {
        $user_id = self::factory()->user->create(['role' => 'guest']);
        wp_set_current_user($user_id);

        $sut = $this->createGravityLesson();

        $this->assertSame('guest', $this->getRoleAttribute($sut, 'pricing_tier'));
        $this->assertSame(2, $this->getRoleAttribute($sut, 'max_group_size'));
    }

    public function test_multi_role_user_gets_highest_priority(): void
    {
        // User has both member and guest roles — member should win.
        $user_id = self::factory()->user->create(['role' => 'member']);
        $user = get_user_by('id', $user_id);
        $user->add_role('guest');
        wp_set_current_user($user_id);

        $sut = $this->createGravityLesson();

        $this->assertSame('member', $this->getRoleAttribute($sut, 'pricing_tier'));
        $this->assertSame('member', $this->getRoleAttribute($sut, 'matched_role'));
    }

    public function test_instructor_and_member_roles_instructor_wins(): void
    {
        $user_id = self::factory()->user->create(['role' => 'instructor']);
        $user = get_user_by('id', $user_id);
        $user->add_role('member');
        wp_set_current_user($user_id);

        $sut = $this->createGravityLesson();

        $this->assertSame('instructor', $this->getRoleAttribute($sut, 'pricing_tier'));
    }

    public function test_unknown_role_defaults_to_guest(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id);

        $sut = $this->createGravityLesson();

        $this->assertSame('guest', $this->getRoleAttribute($sut, 'pricing_tier'));
        $this->assertSame('none', $this->getRoleAttribute($sut, 'matched_role'));
    }

    public function test_anonymous_user_defaults_to_guest(): void
    {
        wp_set_current_user(0);

        $sut = $this->createGravityLesson();

        $this->assertSame('guest', $this->getRoleAttribute($sut, 'pricing_tier'));
        $this->assertSame('none', $this->getRoleAttribute($sut, 'matched_role'));
    }
}
