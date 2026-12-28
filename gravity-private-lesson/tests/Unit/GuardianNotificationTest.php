<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\GravityPrivateLessonRegistration;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Tests for GravityPrivateLessonRegistration::expand_guardian_recipients()
 * and the companion handle_disable_notification() filter.
 */
class GuardianNotificationTest extends TestCase
{
    /** @var GravityPrivateLessonRegistration */
    private $sut;

    /** @var \ReflectionClass */
    private $reflection;

    /** @var \stdClass */
    private $session;

    protected function setUp(): void
    {
        parent::setUp();

        Functions\stubs([
            'add_filter' => null,
            'add_action' => null,
            'is_email'   => function ($email) {
                return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
            },
        ]);

        $this->session = (object) [];

        $this->reflection = new \ReflectionClass(GravityPrivateLessonRegistration::class);
        $this->sut = $this->reflection->newInstanceWithoutConstructor();
        $this->setProperty('session', $this->session);
        $this->setProperty('form_id', 1);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function setProperty(string $name, $value): void
    {
        $class = $this->reflection;
        while ($class) {
            if ($class->hasProperty($name)) {
                $prop = $class->getProperty($name);
                $prop->setAccessible(true);
                $prop->setValue($this->sut, $value);
                return;
            }
            $class = $class->getParentClass();
        }
        throw new \RuntimeException("Property {$name} not found");
    }

    private function invoke(string $name, array $args)
    {
        $class = $this->reflection;
        while ($class) {
            if ($class->hasMethod($name)) {
                $method = $class->getMethod($name);
                $method->setAccessible(true);
                return $method->invokeArgs($this->sut, $args);
            }
            $class = $class->getParentClass();
        }
        throw new \RuntimeException("Method {$name} not found");
    }

    private function buildFieldCollection(array $shortNameToFid): FieldMetaCollection
    {
        $raw = [];
        foreach ($shortNameToFid as $sn => $fid) {
            $raw[$sn] = ['field_id' => (int) $fid];
        }
        return new FieldMetaCollection($raw);
    }

    private function bindFields(array $shortNameToFid): void
    {
        $this->session->fields = $this->buildFieldCollection($shortNameToFid);
    }

    private function defaultFieldMap(): array
    {
        return [
            'email'            => 2,
            'num_students'     => 89,
            'guardian_email'   => 100,
            'guardian_email_2' => 200,
            'guardian_email_3' => 300,
            'guardian_email_4' => 400,
            'guardian_email_5' => 500,
        ];
    }

    private function expand(array $entry, array $notification = []): array
    {
        $notification = array_merge([
            'name' => 'Other Guardian Request for Signed Waiver',
            'from' => 'noreply@example.org',
        ], $notification);
        return $this->invoke('expand_guardian_recipients', [$notification, $entry]);
    }

    // ------------------------------------------------------------------
    // expand_guardian_recipients
    // ------------------------------------------------------------------

    public function test_includes_only_filled_guardian_emails(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 3,
            '100' => '',
            '200' => 'aunt@example.com',
            '300' => 'uncle@example.com',
        ];

        $result = $this->expand($entry);

        $this->assertSame('noreply@example.org', $result['to']);
        $bcc = explode(',', $result['bcc']);
        sort($bcc);
        $this->assertSame(['aunt@example.com', 'uncle@example.com'], $bcc);
        $this->assertArrayNotHasKey('_skibacs_skip', $result);
    }

    public function test_skips_guardian_email_equal_to_contact_case_insensitive(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $entry = [
            '2'   => 'Parent@Example.com',
            '89'  => 2,
            '100' => 'parent@example.COM',
            '200' => 'aunt@example.com',
        ];

        $result = $this->expand($entry);

        $this->assertSame('aunt@example.com', $result['bcc']);
    }

    public function test_dedupes_guardian_emails_case_insensitive(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 4,
            '100' => 'aunt@Example.com',
            '200' => 'AUNT@example.com',
            '300' => 'uncle@example.com',
            '400' => 'aunt@example.com',
        ];

        $result = $this->expand($entry);

        $bcc = explode(',', $result['bcc']);
        sort($bcc);
        $this->assertSame(['aunt@example.com', 'uncle@example.com'], $bcc);
    }

    public function test_honors_num_students_gate(): void
    {
        $this->bindFields($this->defaultFieldMap());

        // num_students=2 means guardian_email_3..5 must be ignored even
        // if they happen to contain values (stale page state).
        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 2,
            '100' => 'mom@example.com',
            '200' => 'dad@example.com',
            '300' => 'should-be-ignored@example.com',
        ];

        $result = $this->expand($entry);

        $bcc = explode(',', $result['bcc']);
        sort($bcc);
        $this->assertSame(['dad@example.com', 'mom@example.com'], $bcc);
    }

    public function test_marks_for_skip_when_no_guardians_remain(): void
    {
        $this->bindFields($this->defaultFieldMap());

        // Adult registrant: contact email only, no guardians.
        $entry = [
            '2'   => 'self@example.com',
            '89'  => 1,
            '100' => '',
        ];

        $result = $this->expand($entry);

        $this->assertTrue($result['_skibacs_skip']);
        $this->assertArrayNotHasKey('bcc', $result);
    }

    public function test_marks_for_skip_when_only_guardian_equals_contact(): void
    {
        $this->bindFields($this->defaultFieldMap());

        // Registrant IS the guardian for the (only) student.
        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 1,
            '100' => 'parent@example.com',
        ];

        $result = $this->expand($entry);

        $this->assertTrue($result['_skibacs_skip']);
    }

    public function test_drops_invalid_guardian_emails(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 2,
            '100' => 'not-an-email',
            '200' => 'aunt@example.com',
        ];

        $result = $this->expand($entry);

        $this->assertSame('aunt@example.com', $result['bcc']);
    }

    public function test_falls_back_to_first_guardian_when_no_from(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 1,
            '100' => 'aunt@example.com',
        ];

        $result = $this->expand($entry, ['from' => '']);

        $this->assertSame('aunt@example.com', $result['to']);
        $this->assertSame('aunt@example.com', $result['bcc']);
    }

    public function test_clears_routing_to_prevent_override(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 1,
            '100' => 'aunt@example.com',
        ];

        $result = $this->expand($entry, [
            'routing' => [['email' => 'someone@else.com', 'fieldId' => 2]],
        ]);

        $this->assertArrayNotHasKey('routing', $result);
    }

    // ------------------------------------------------------------------
    // handle_notification routing
    // ------------------------------------------------------------------

    public function test_handle_notification_leaves_other_notifications_untouched(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $notification = [
            'name' => 'Admin Receipt',
            'from' => 'noreply@example.org',
            'to'   => 'admin@example.org',
        ];
        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 2,
            '100' => 'aunt@example.com',
        ];

        // replace_variables is a no-op when there are no {short-name} tokens
        $result = $this->sut->handle_notification($notification, ['fields' => []], $entry);

        $this->assertSame('admin@example.org', $result['to']);
        $this->assertArrayNotHasKey('bcc', $result);
        $this->assertArrayNotHasKey('_skibacs_skip', $result);
    }

    public function test_handle_notification_expands_matching_notification(): void
    {
        $this->bindFields($this->defaultFieldMap());

        $notification = [
            'name' => 'Other Guardian Request for Signed Waiver',
            'from' => 'noreply@example.org',
            'to'   => '{Guardian Email:100}',
        ];
        $entry = [
            '2'   => 'parent@example.com',
            '89'  => 2,
            '100' => 'aunt@example.com',
            '200' => 'uncle@example.com',
        ];

        $result = $this->sut->handle_notification($notification, ['fields' => []], $entry);

        $this->assertSame('noreply@example.org', $result['to']);
        $bcc = explode(',', $result['bcc']);
        sort($bcc);
        $this->assertSame(['aunt@example.com', 'uncle@example.com'], $bcc);
    }

    // ------------------------------------------------------------------
    // handle_disable_notification
    // ------------------------------------------------------------------

    public function test_handle_disable_notification_returns_true_when_flagged(): void
    {
        $result = $this->sut->handle_disable_notification(
            false,
            ['_skibacs_skip' => true, 'name' => 'Other Guardian Request for Signed Waiver'],
            ['id' => 1],
            ['id' => 99]
        );
        $this->assertTrue($result);
    }

    public function test_handle_disable_notification_passthrough_when_not_flagged(): void
    {
        $result = $this->sut->handle_disable_notification(
            false,
            ['name' => 'Admin Receipt'],
            ['id' => 1],
            ['id' => 99]
        );
        $this->assertFalse($result);
    }
}
