<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\PrivateLessonFormIdCommand;
use skibacs\coaching\RegistrationSession;

require_once dirname(__DIR__) . '/Fixtures/FormIdCommand/wp-cli-shim.php';
require_once dirname(__DIR__, 2) . '/include/cli-form-id.php';

class FormIdResolutionSession extends RegistrationSession
{
    public const PLUGIN_DIR = __DIR__ . '/../../build/test-runtime/form-id-resolution/';
    public const PLUGIN_URL = 'http://localhost/form-id-resolution/';
}

class FormIdResolutionSingletonSession extends RegistrationSession
{
    public const PLUGIN_DIR = __DIR__ . '/../../build/test-runtime/form-id-resolution-singleton/';
    public const PLUGIN_URL = 'http://localhost/form-id-resolution-singleton/';
}

final class FormIdResolutionTest extends TestCase
{
    /**
     * @dataProvider resolutionProvider
     */
    public function test_resolution_preserves_existing_integer_and_records_source(
        $saved,
        $configured,
        int $expectedId,
        string $expectedSource,
        array $handlerCases
    ): void {
        $this->writeConfig(FormIdResolutionSession::PLUGIN_DIR, $configured);
        $calls = 0;
        Functions\when('get_option')->alias(
            function ($key, $default = 0) use ($saved, &$calls) {
                ++$calls;
                $this->assertSame('pl_form_id', $key);
                $this->assertSame(0, $default);
                return $saved === null ? $default : $saved;
            }
        );

        $session = new FormIdResolutionSession();
        $resolution = $session->get_form_id_resolution();

        $this->assertSame(
            ['form_id' => $expectedId, 'source' => $expectedSource],
            $resolution
        );
        $this->assertSame($expectedId, $session->get_form_id());
        $this->assertSame($expectedId, $session->form_id);
        $this->assertSame(1, $calls);
        $this->assertSame(1, $GLOBALS['private_form_id_config_includes']);

        $resolution['form_id'] = 999;
        $resolution['source'] = 'mutated-local-copy';
        $this->assertSame($expectedId, $session->get_form_id());
        $this->assertSame($expectedId, $session->form_id);
        $this->assertSame(
            ['form_id' => $expectedId, 'source' => $expectedSource],
            $session->get_form_id_resolution()
        );
        foreach ($handlerCases as $handlerCase) {
            $this->assertHandlerCase($session, $handlerCase);
        }
        $this->assertSame(1, $calls);
        $this->assertSame(1, $GLOBALS['private_form_id_config_includes']);
    }

    public function resolutionProvider(): array
    {
        return [
            'saved wins' => [
                41,
                43,
                41,
                'saved-option',
                [[
                    'assoc_args' => [],
                    'stdout' => "form_id=41 source=saved-option\n",
                    'stderr' => '',
                    'status' => 0,
                ]],
            ],
            'equal positive remains saved' => [43, 43, 43, 'saved-option', []],
            'positive one wins negative default' => [1, -7, 1, 'saved-option', []],
            'absent saved uses default' => [
                null,
                43,
                43,
                'environment-default',
                [[
                    'assoc_args' => [],
                    'stdout' => "form_id=43 source=environment-default\n",
                    'stderr' => '',
                    'status' => 0,
                ]],
            ],
            'zero saved uses default' => [
                0,
                43,
                43,
                'environment-default',
                [[
                    'assoc_args' => [],
                    'stdout' => "form_id=43 source=environment-default\n",
                    'stderr' => '',
                    'status' => 0,
                ]],
            ],
            'negative saved uses positive one' => [-1, 1, 1, 'environment-default', []],
            'missing default is unresolved zero' => [
                0,
                null,
                0,
                'unresolved',
                [
                    [
                        'assoc_args' => [],
                        'stdout' => "form_id=0 source=unresolved\n",
                        'stderr' => "Error: effective Private Lesson form ID is unresolved.\n",
                        'status' => 1,
                    ],
                    [
                        'assoc_args' => ['format' => 'json'],
                        'stdout' => "{\"form_id\":0,\"source\":\"unresolved\"}\n",
                        'stderr' => "Error: effective Private Lesson form ID is unresolved.\n",
                        'status' => 1,
                    ],
                ],
            ],
            'negative default is preserved' => [
                -1,
                -7,
                -7,
                'unresolved',
                [[
                    'assoc_args' => [],
                    'stdout' => "form_id=-7 source=unresolved\n",
                    'stderr' => "Error: effective Private Lesson form ID is unresolved.\n",
                    'status' => 1,
                ]],
            ],
            'numeric strings keep existing casts' => ['41', '43', 41, 'saved-option', []],
            'nonnumeric saved falls back' => ['not-a-number', '43', 43, 'environment-default', []],
        ];
    }

    public function test_resolution_is_an_exactly_once_constructor_snapshot(): void
    {
        $this->writeConfig(FormIdResolutionSession::PLUGIN_DIR, 43, 99);
        $saved = 41;
        $calls = 0;
        Functions\when('get_option')->alias(
            function ($key, $default = 0) use (&$saved, &$calls) {
                ++$calls;
                return $saved;
            }
        );

        $session = new FormIdResolutionSession();
        $saved = 72;
        $first = $session->get_form_id_resolution();
        $first['form_id'] = 999;

        for ($read = 0; $read < 3; ++$read) {
            $this->assertSame(
                ['form_id' => 41, 'source' => 'saved-option'],
                $session->get_form_id_resolution()
            );
            $this->assertSame(41, $session->get_form_id());
            $this->assertSame(41, $session->form_id);
        }
        $this->assertSame(1, $calls);
        $this->assertSame(1, $GLOBALS['private_form_id_config_includes']);
        $this->assertSame(
            0,
            $GLOBALS['private_form_id_fallback_includes'] ?? 0
        );
    }

    public function test_fallback_and_missing_config_paths_preserve_baseline_order(): void
    {
        $this->removeRuntime(FormIdResolutionSession::PLUGIN_DIR);
        $this->writeConfig(FormIdResolutionSession::PLUGIN_DIR, -7, null, true);
        $optionReads = 0;
        Functions\when('get_option')->alias(
            function ($key, $default = 0) use (&$optionReads) {
                ++$optionReads;
                $this->assertSame('pl_form_id', $key);
                $this->assertSame(0, $default);
                return $default;
            }
        );

        $fallbackIncludesBefore = $GLOBALS['private_form_id_fallback_includes'] ?? 0;
        $fallback = new FormIdResolutionSession();
        for ($read = 0; $read < 3; ++$read) {
            $this->assertSame(
                ['form_id' => -7, 'source' => 'unresolved'],
                $fallback->get_form_id_resolution()
            );
            $this->assertSame(-7, $fallback->get_form_id());
            $this->assertSame(-7, $fallback->form_id);
        }
        $this->assertSame(1, $optionReads);
        $this->assertSame(
            1,
            $GLOBALS['private_form_id_fallback_includes']
                - $fallbackIncludesBefore
        );
        $this->assertSame(
            0,
            $GLOBALS['private_form_id_config_includes'] ?? 0
        );

        $this->removeRuntime(FormIdResolutionSession::PLUGIN_DIR);
        $fallbackIncludesBefore = $GLOBALS['private_form_id_fallback_includes'];
        $configIncludesBefore = $GLOBALS['private_form_id_config_includes'] ?? 0;
        $missing = new FormIdResolutionSession();
        for ($read = 0; $read < 3; ++$read) {
            $this->assertSame(
                ['form_id' => 0, 'source' => 'unresolved'],
                $missing->get_form_id_resolution()
            );
            $this->assertSame(0, $missing->get_form_id());
            $this->assertSame(0, $missing->form_id);
        }
        $this->assertSame(2, $optionReads);
        $this->assertSame(
            $fallbackIncludesBefore,
            $GLOBALS['private_form_id_fallback_includes']
        );
        $this->assertSame(
            $configIncludesBefore,
            $GLOBALS['private_form_id_config_includes'] ?? 0
        );
    }

    public function test_singleton_access_does_not_reconstruct_resolution(): void
    {
        $this->writeConfig(FormIdResolutionSingletonSession::PLUGIN_DIR, 43);
        $calls = 0;
        Functions\when('get_option')->alias(function () use (&$calls) {
            ++$calls;
            return 41;
        });

        $first = FormIdResolutionSingletonSession::get_instance();
        $second = FormIdResolutionSingletonSession::get_instance();

        $this->assertSame($first, $second);
        $this->assertSame(
            ['form_id' => 41, 'source' => 'saved-option'],
            $second->get_form_id_resolution()
        );
        $this->assertSame(1, $calls);
    }

    public function test_public_accessor_and_existing_getter_signatures_are_compatible(): void
    {
        $resolution = new \ReflectionMethod(RegistrationSession::class, 'get_form_id_resolution');
        $formId = new \ReflectionMethod(RegistrationSession::class, 'get_form_id');

        $this->assertTrue($resolution->isPublic());
        $this->assertSame(0, $resolution->getNumberOfParameters());
        $this->assertSame(0, $resolution->getNumberOfRequiredParameters());
        $this->assertSame('array', (string) $resolution->getReturnType());
        $this->assertTrue($formId->isPublic());
        $this->assertSame(0, $formId->getNumberOfParameters());
        $this->assertSame(0, $formId->getNumberOfRequiredParameters());
        $this->assertSame('int', (string) $formId->getReturnType());
    }

    protected function tearDown(): void
    {
        $this->removeRuntime(FormIdResolutionSession::PLUGIN_DIR);
        $this->removeRuntime(FormIdResolutionSingletonSession::PLUGIN_DIR);
        unset(
            $GLOBALS['private_form_id_config_includes'],
            $GLOBALS['private_form_id_fallback_includes']
        );
        parent::tearDown();
    }

    private function writeConfig(
        string $pluginDir,
        $configured,
        $fallbackConfigured = null,
        bool $fallbackOnly = false
    ): void {
        $this->removeRuntime($pluginDir);
        $relative = $fallbackOnly ? 'conf/config.php' : 'build/env/config.php';
        $counter = $fallbackOnly
            ? 'private_form_id_fallback_includes'
            : 'private_form_id_config_includes';
        $path = $pluginDir . $relative;
        mkdir(dirname($path), 0777, true);
        $value = $configured === null
            ? '[]'
            : var_export([
                'private-lesson-registration' => ['default_form_id' => $configured],
            ], true);
        file_put_contents(
            $path,
            "<?php\n"
            . "\$GLOBALS['{$counter}'] = (\$GLOBALS['{$counter}'] ?? 0) + 1;\n"
            . "return {$value};\n"
        );

        if (!$fallbackOnly && $fallbackConfigured !== null) {
            $fallbackPath = $pluginDir . 'conf/config.php';
            mkdir(dirname($fallbackPath), 0777, true);
            $fallback = var_export([
                'private-lesson-registration' => [
                    'default_form_id' => $fallbackConfigured,
                ],
            ], true);
            file_put_contents(
                $fallbackPath,
                "<?php\n"
                . "\$GLOBALS['private_form_id_fallback_includes'] = "
                . "(\$GLOBALS['private_form_id_fallback_includes'] ?? 0) + 1;\n"
                . "return {$fallback};\n"
            );
        }
    }

    private function removeRuntime(string $pluginDir): void
    {
        if (!is_dir($pluginDir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $pluginDir,
                \FilesystemIterator::SKIP_DOTS
            ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($pluginDir);
    }

    private function assertHandlerCase(
        RegistrationSession $session,
        array $case
    ): void {
        \WP_CLI::reset();
        $command = new PrivateLessonFormIdCommand($session);
        $status = 0;
        try {
            $command([], $case['assoc_args']);
        } catch (\PrivateFormIdHalt $halt) {
            $status = $halt->status;
        }
        $this->assertSame($case['stdout'], \WP_CLI::$stdout);
        $this->assertSame($case['stderr'], \WP_CLI::$stderr);
        $this->assertSame($case['status'], $status);
    }
}
