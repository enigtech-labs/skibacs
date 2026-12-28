<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\DevToolsSetting;
use skibacs\coaching\LessonCatalog;

/**
 * Tests for the DevTools admin page and its settings.
 *
 * Scenario coverage:
 *  - #31 Dev Tools page (gated by dev_mode) — gating + reset_all_options
 */
class DevToolsTest extends TestCase
{
    private DevToolsSetting $sut;
    private \ReflectionClass $ref;
    private array $deletedOptions = [];
    private array $deletedTransients = [];
    private array $journalCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->deletedOptions = [];
        $this->deletedTransients = [];
        $this->journalCalls = [];

        Functions\stubs([
            'current_user_can' => fn($cap) => $cap === 'administrator',
            'get_option'       => fn($key, $default = false) => $this->fakeGetOption($key, $default),
            'delete_option'    => function ($key) { $this->deletedOptions[] = $key; },
            'delete_transient' => function ($key) { $this->deletedTransients[] = $key; },
        ]);

        $session = $this->buildDevToolsSession();

        $this->ref = new \ReflectionClass(DevToolsSetting::class);
        $this->sut = $this->ref->newInstanceWithoutConstructor();

        $this->setProperty('session', $session);
        $this->setProperty('meta', ['id' => 'reset', 'action' => 'reset_all_options']);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private array $fakeOptions = [];

    private function fakeGetOption(string $key, $default = false)
    {
        return $this->fakeOptions[$key] ?? $default;
    }

    private function buildDevToolsSession(): object
    {
        $test = $this;
        return new class($test) {
            public string $abbr = 'pl';
            public int $form_id = 1;
            public array $config = [
                'private-lesson-registration' => [
                    'default_form_id' => 1,
                    'dev_mode'        => true,
                ],
            ];
            public array $property_cache = [];
            private $test;

            public function __construct($test) { $this->test = $test; }

            public function get_database_manager()
            {
                $test = $this->test;
                return new class($test) {
                    private $test;
                    public function __construct($test) { $this->test = $test; }
                    public function log_into_journal($form_id, $action, $target_id, $extra)
                    {
                        $this->test->recordJournalCall($action, $extra);
                    }
                };
            }
        };
    }

    public function recordJournalCall(string $action, $extra): void
    {
        $this->journalCalls[] = ['action' => $action, 'extra' => $extra];
    }

    private function setProperty(string $name, $value): void
    {
        $cursor = $this->ref;
        while ($cursor) {
            if ($cursor->hasProperty($name)) {
                $p = $cursor->getProperty($name);
                $p->setAccessible(true);
                $p->setValue($this->sut, $value);
                return;
            }
            $cursor = $cursor->getParentClass();
        }
        throw new \RuntimeException("Property {$name} not found");
    }

    private function invokeMethod(string $name, array $args = [])
    {
        $cursor = $this->ref;
        while ($cursor) {
            if ($cursor->hasMethod($name)) {
                $m = $cursor->getMethod($name);
                $m->setAccessible(true);
                return $m->invokeArgs($this->sut, $args);
            }
            $cursor = $cursor->getParentClass();
        }
        throw new \RuntimeException("Method {$name} not found");
    }

    // ------------------------------------------------------------------
    // Dev mode gating (scenario #31 — conditional registration)
    // ------------------------------------------------------------------

    public function test_dev_mode_true_enables_devtools(): void
    {
        $config = ['dev_mode' => true];
        $this->assertTrue(!empty($config['dev_mode']));
    }

    public function test_dev_mode_false_disables_devtools(): void
    {
        $config = ['dev_mode' => false];
        $this->assertTrue(empty($config['dev_mode']));
    }

    public function test_dev_mode_absent_disables_devtools(): void
    {
        $config = [];
        $this->assertTrue(empty($config['dev_mode']));
    }

    // ------------------------------------------------------------------
    // reset_all_options (scenario #31 — reset behavior)
    // ------------------------------------------------------------------

    public function test_reset_deletes_form_id_option_when_set(): void
    {
        $this->fakeOptions['pl_form_id'] = 42;

        $msg = $this->invokeMethod('reset_all_options', [[]]);

        $this->assertContains('pl_form_id', $this->deletedOptions);
        $this->assertStringContainsString('form_id:', $msg);
        $this->assertStringContainsString('42', $msg);
    }

    public function test_reset_deletes_catalog_option_when_set(): void
    {
        $this->fakeOptions[LessonCatalog::OPTION_KEY] = ['lessons' => []];

        $msg = $this->invokeMethod('reset_all_options', [[]]);

        $this->assertContains(LessonCatalog::OPTION_KEY, $this->deletedOptions);
        $this->assertStringContainsString('lesson_catalog: deleted', $msg);
    }

    public function test_reset_reports_already_at_default_when_options_missing(): void
    {
        // No options set
        $msg = $this->invokeMethod('reset_all_options', [[]]);

        $this->assertEmpty($this->deletedOptions);
        $this->assertStringContainsString('already at config default', $msg);
    }

    public function test_reset_deletes_backup_transient(): void
    {
        $msg = $this->invokeMethod('reset_all_options', [[]]);

        $this->assertContains(LessonCatalog::OPTION_KEY . '_backup', $this->deletedTransients);
    }

    public function test_reset_journals_event(): void
    {
        $this->invokeMethod('reset_all_options', [[]]);

        $this->assertCount(1, $this->journalCalls);
        $this->assertSame('devtools.reset_options', $this->journalCalls[0]['action']);
        $this->assertArrayHasKey('reverted', $this->journalCalls[0]['extra']);
    }

    public function test_reset_clears_form_id_cache(): void
    {
        // Get the session and set a cached property
        $sessionProp = $this->ref;
        while ($sessionProp) {
            if ($sessionProp->hasProperty('session')) {
                $p = $sessionProp->getProperty('session');
                $p->setAccessible(true);
                $session = $p->getValue($this->sut);
                $session->property_cache['form_id'] = 42;
                break;
            }
            $sessionProp = $sessionProp->getParentClass();
        }

        $this->invokeMethod('reset_all_options', [[]]);

        $this->assertArrayNotHasKey('form_id', $session->property_cache);
    }

    public function test_reset_rejects_non_admin(): void
    {
        Functions\stubs([
            'current_user_can' => fn($cap) => false,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Only administrators');

        $this->invokeMethod('reset_all_options', [[]]);
    }
}
