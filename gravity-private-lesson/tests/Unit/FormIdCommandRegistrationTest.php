<?php

namespace Tests\Unit;

final class FormIdCommandRegistrationTest extends TestCase
{
    private const COMMAND = 'private-lesson form-id';

    /**
     * @dataProvider nonCliProvider
     */
    public function test_non_cli_context_does_not_load_or_register_command(
        string $mode
    ): void {
        $result = $this->runCompositionRoot($mode);

        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertFalse($result['payload']['class_declared']);
        $this->assertSame([], $result['payload']['commands']);
        $this->assertSame(0, $result['payload']['routes']);
        $this->assertSame(1, $result['payload']['session_source_reads']);
        $this->assertNotContains(
            $this->cliFilePath(),
            $result['payload']['included_files']
        );
        $this->assertNull($result['payload']['uncaught']);
    }

    public function nonCliProvider(): array
    {
        return [
            'undefined' => ['undefined'],
            'false' => ['false'],
        ];
    }

    public function test_cli_context_registers_exact_leaf_once(): void
    {
        $result = $this->runCompositionRoot('true');

        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertTrue($result['payload']['class_declared']);
        $this->assertSame(0, $result['payload']['routes']);
        $this->assertSame(1, $result['payload']['session_source_reads']);
        $this->assertContains(
            $this->cliFilePath(),
            $result['payload']['included_files']
        );
        $this->assertNull($result['payload']['uncaught']);
        $this->assertContains([
            [
                'name' => self::COMMAND,
                'handler' => 'skibacs\\coaching\\PrivateLessonFormIdCommand',
                'args' => [
                    'shortdesc' => 'Report the effective Private Lesson form ID.',
                ],
            ],
        ][0], $result['payload']['commands']);
    }

    public function test_cli_cold_start_failure_is_contained(): void
    {
        $result = $this->runCompositionRoot('throw');

        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame('', $result['payload']['stdout']);
        $this->assertSame(
            "Error: unable to resolve the effective Private Lesson form ID.\n",
            $result['payload']['stderr']
        );
        $this->assertSame(2, $result['payload']['status']);
        $this->assertSame(1, $result['payload']['session_source_reads']);
        $this->assertNotContains(
            $this->cliFilePath(),
            $result['payload']['included_files']
        );
        $this->assertNull($result['payload']['uncaught']);
        $this->assertStringNotContainsString(
            'synthetic-cold-start-marker',
            $result['payload']['stderr']
        );
    }

    /**
     * @dataProvider dispatcherProvider
     */
    public function test_actual_dispatcher_preserves_handler_contract(
        string $mode,
        array $commandArgs,
        string $stdout,
        string $stderr,
        int $status,
        int $resolutionCalls
    ): void {
        $result = $this->runWpCli($mode, $commandArgs);

        $this->assertSame($stdout, $result['stdout']);
        $this->assertSame($stderr, $result['stderr']);
        $this->assertSame($status, $result['exit']);
        $this->assertSame(
            $resolutionCalls,
            $result['observation']['resolution_accessor_calls']
        );
        $this->assertSame(
            1,
            $result['observation']['registration_load_calls']
        );
        $this->assertSame(
            1,
            $result['observation']['session_source_reads']
        );
        $this->assertContains(
            realpath(dirname(__DIR__, 2) . '/private-lesson-registration.php'),
            $result['observation']['included_files']
        );
        $this->assertContains(
            $this->cliFilePath(),
            $result['observation']['included_files']
        );

        if ($mode === 'resolved' && $commandArgs === ['--format=json']) {
            $repeat = $this->runWpCli($mode, $commandArgs);
            $this->assertSame($result, $repeat);
            $this->assertMatchesRegularExpression(
                '/^WP-CLI \\d+\\.\\d+\\.\\d+\\n$/',
                $result['version']
            );
        }
    }

    public function dispatcherProvider(): array
    {
        $usage = "Error: invalid usage; expected: wp private-lesson form-id [--format=json]\n";
        return [
            'JSON success' => [
                'resolved',
                ['--format=json'],
                "{\"form_id\":41,\"source\":\"saved-option\"}\n",
                '',
                0,
                1,
            ],
            'bare format' => [
                'resolved',
                ['--format'],
                '',
                $usage,
                2,
                0,
            ],
            'positional' => [
                'resolved',
                ['extra'],
                '',
                $usage,
                2,
                0,
            ],
            'unknown option' => [
                'resolved',
                ['--unknown=value'],
                '',
                $usage,
                2,
                0,
            ],
            'unresolved' => [
                'unresolved',
                [],
                "form_id=0 source=unresolved\n",
                "Error: effective Private Lesson form ID is unresolved.\n",
                1,
                1,
            ],
        ];
    }

    private function runCompositionRoot(string $mode): array
    {
        $fixture = dirname(__DIR__) . '/Fixtures/FormIdCommand/composition-root.php';
        return $this->runProcess([PHP_BINARY, $fixture, $mode]);
    }

    private function cliFilePath(): string
    {
        return realpath(dirname(__DIR__, 2) . '/include/cli-form-id.php');
    }

    private function runWpCli(string $mode, array $commandArgs): array
    {
        $wordpress = dirname(__DIR__) . '/Fixtures/FormIdCommand/wordpress';
        $observationDirectory = dirname(__DIR__, 2)
            . '/build/test-runtime/form-id-dispatch/';
        if (!is_dir($observationDirectory)) {
            mkdir($observationDirectory, 0777, true);
        }
        $observationPath = $observationDirectory
            . uniqid('observation-', true) . '.json';
        $isolatedPluginDirectory = '';
        if ($mode === 'unresolved') {
            $isolatedPluginDirectory = $observationDirectory
                . uniqid('unresolved-plugin-', true) . '/';
            mkdir($isolatedPluginDirectory . 'build/env', 0777, true);
            file_put_contents(
                $isolatedPluginDirectory . 'build/env/config.php',
                "<?php\nreturn [\n"
                . "    'private-lesson-registration' => [\n"
                . "        'default_form_id' => 0,\n"
                . "        'finger_print' => 'private-lesson-registration',\n"
                . "    ],\n"
                . "];\n"
            );
            symlink(
                dirname(__DIR__, 2) . '/build/scoped',
                $isolatedPluginDirectory . 'build/scoped'
            );
            symlink(
                dirname(__DIR__, 2) . '/build/form',
                $isolatedPluginDirectory . 'build/form'
            );
            symlink(
                dirname(__DIR__, 2) . '/include',
                $isolatedPluginDirectory . 'include'
            );
        }
        $command = array_merge([
            '/usr/local/bin/wp',
            '--path=' . $wordpress,
            'private-lesson',
            'form-id',
        ], $commandArgs);
        $result = $this->runProcess(
            $command,
            [
                'PRIVATE_FORM_ID_DISPATCH_MODE' => $mode,
                'PRIVATE_FORM_ID_OBSERVATION_PATH' => $observationPath,
                'PRIVATE_FORM_ID_ISOLATED_PLUGIN_DIR' =>
                    $isolatedPluginDirectory,
                'XDEBUG_MODE' => 'develop',
            ]
        );
        $this->assertFileExists($observationPath);
        $result['observation'] = json_decode(
            file_get_contents($observationPath),
            true
        );
        unlink($observationPath);
        if ($isolatedPluginDirectory !== '') {
            unlink($isolatedPluginDirectory . 'build/scoped');
            unlink($isolatedPluginDirectory . 'build/form');
            unlink($isolatedPluginDirectory . 'include');
            unlink($isolatedPluginDirectory . 'build/env/config.php');
            rmdir($isolatedPluginDirectory . 'build/env');
            rmdir($isolatedPluginDirectory . 'build');
            rmdir($isolatedPluginDirectory);
        }
        if (glob($observationDirectory . '*') === []) {
            rmdir($observationDirectory);
        }
        $result['version'] = $this->runProcess([
            '/usr/local/bin/wp',
            'cli',
            'version',
        ])['stdout'];
        return $result;
    }

    private function runProcess(array $command, array $extraEnvironment = []): array
    {
        $environment = [];
        foreach (array_merge($_ENV, $_SERVER, $extraEnvironment) as $key => $value) {
            if (is_scalar($value)) {
                $environment[$key] = (string) $value;
            }
        }
        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open(
            $command,
            $descriptor,
            $pipes,
            dirname(__DIR__, 2),
            $environment
        );
        if (!is_resource($process)) {
            $this->fail('Unable to start child process.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $result = [
            'stdout' => $stdout,
            'stderr' => $stderr,
            'exit' => $exit,
        ];
        if (strpos($command[0], 'php') !== false) {
            $payload = json_decode($stdout, true);
            $this->assertIsArray(
                $payload,
                'Composition-root fixture did not produce JSON: ' . $stdout
            );
            $result['payload'] = $payload;
        }
        return $result;
    }
}
