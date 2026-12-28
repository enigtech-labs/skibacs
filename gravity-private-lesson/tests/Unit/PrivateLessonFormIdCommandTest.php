<?php

namespace {
    require_once dirname(__DIR__) . '/Fixtures/FormIdCommand/wp-cli-shim.php';
}

namespace Tests\Unit {

    use Brain\Monkey\Functions;
    use skibacs\coaching\PrivateLessonFormIdCommand;
    use skibacs\coaching\RegistrationSession;

    final class FormIdCommandSession extends RegistrationSession
    {
        private $resolution;
        private $failure;
        public $calls = 0;

        public function __construct(array $resolution = [], \Throwable $failure = null)
        {
            $this->resolution = $resolution;
            $this->failure = $failure;
        }

        public function get_form_id_resolution(): array
        {
            ++$this->calls;
            if ($this->failure !== null) {
                throw $this->failure;
            }
            return $this->resolution;
        }

        public function snapshot(): array
        {
            return [
                'resolution' => $this->resolution,
                'failure_class' => $this->failure === null
                    ? null
                    : get_class($this->failure),
                'failure_message' => $this->failure === null
                    ? null
                    : $this->failure->getMessage(),
                'calls' => $this->calls,
            ];
        }
    }

    final class FormIdDatabaseWriteObserver
    {
        public $attempts = [];

        public function query($sql)
        {
            $this->attempts[] = ['method' => 'query', 'sql' => $sql];
            return true;
        }

        public function insert($table, $data, $format = null)
        {
            $this->attempts[] = ['method' => 'insert', 'table' => $table];
            return true;
        }

        public function update($table, $data, $where, $format = null, $whereFormat = null)
        {
            $this->attempts[] = ['method' => 'update', 'table' => $table];
            return true;
        }

        public function delete($table, $where, $whereFormat = null)
        {
            $this->attempts[] = ['method' => 'delete', 'table' => $table];
            return true;
        }

        public function replace($table, $data, $format = null)
        {
            $this->attempts[] = ['method' => 'replace', 'table' => $table];
            return true;
        }
    }

    final class PrivateLessonFormIdCommandTest extends TestCase
    {
        protected function setUp(): void
        {
            parent::setUp();
            \WP_CLI::reset();
            $path = dirname(__DIR__, 2) . '/include/cli-form-id.php';
            if (is_file($path)) {
                require_once $path;
            }
        }

        /**
         * @dataProvider resolvedProvider
         */
        public function test_resolved_output_is_exact_and_deterministic(
            array $resolution,
            array $assocArgs,
            string $expected
        ): void {
            $session = new FormIdCommandSession($resolution);
            $command = new PrivateLessonFormIdCommand($session);
            $firstCalls = $session->calls;
            $first = $this->invokeExistingCommand($command, [], $assocArgs);
            $this->assertSame($expected, $first['stdout']);
            $this->assertSame('', $first['stderr']);
            $this->assertSame(0, $first['status']);
            $this->assertSame($firstCalls + 1, $session->calls);

            \WP_CLI::reset();
            $secondCalls = $session->calls;
            $second = $this->invokeExistingCommand($command, [], $assocArgs);
            $this->assertSame($first, $second);
            $this->assertSame($secondCalls + 1, $session->calls);
        }

        public function resolvedProvider(): array
        {
            return [
                'saved human' => [
                    ['form_id' => 41, 'source' => 'saved-option'],
                    [],
                    "form_id=41 source=saved-option\n",
                ],
                'default human' => [
                    ['form_id' => 43, 'source' => 'environment-default'],
                    [],
                    "form_id=43 source=environment-default\n",
                ],
                'saved JSON' => [
                    ['form_id' => 41, 'source' => 'saved-option'],
                    ['format' => 'json'],
                    "{\"form_id\":41,\"source\":\"saved-option\"}\n",
                ],
                'default JSON' => [
                    ['form_id' => 43, 'source' => 'environment-default'],
                    ['format' => 'json'],
                    "{\"form_id\":43,\"source\":\"environment-default\"}\n",
                ],
            ];
        }

        /**
         * @dataProvider unresolvedProvider
         */
        public function test_unresolved_output_halts_with_one(
            array $resolution,
            array $assocArgs,
            string $expected
        ): void {
            $session = new FormIdCommandSession($resolution);
            $result = $this->invokeCommand($session, [], $assocArgs);

            $this->assertSame($expected, $result['stdout']);
            $this->assertSame(
                "Error: effective Private Lesson form ID is unresolved.\n",
                $result['stderr']
            );
            $this->assertSame(1, $result['status']);
            $this->assertSame(1, $session->calls);
        }

        public function unresolvedProvider(): array
        {
            return [
                'zero human' => [
                    ['form_id' => 0, 'source' => 'unresolved'],
                    [],
                    "form_id=0 source=unresolved\n",
                ],
                'negative JSON' => [
                    ['form_id' => -7, 'source' => 'unresolved'],
                    ['format' => 'json'],
                    "{\"form_id\":-7,\"source\":\"unresolved\"}\n",
                ],
            ];
        }

        /**
         * @dataProvider invalidUsageProvider
         */
        public function test_invalid_usage_halts_with_two(
            array $args,
            array $assocArgs
        ): void {
            $session = new FormIdCommandSession([
                'form_id' => 41,
                'source' => 'saved-option',
            ]);
            $result = $this->invokeCommand($session, $args, $assocArgs);

            $this->assertSame('', $result['stdout']);
            $this->assertSame(
                "Error: invalid usage; expected: wp private-lesson form-id [--format=json]\n",
                $result['stderr']
            );
            $this->assertSame(2, $result['status']);
            $this->assertSame(0, $session->calls);
        }

        public function invalidUsageProvider(): array
        {
            return [
                'positional' => [['extra'], []],
                'unknown option' => [[], ['unknown' => 'value']],
                'bare format' => [[], ['format' => true]],
            ];
        }

        /**
         * @dataProvider unsupportedFormatProvider
         */
        public function test_unsupported_format_is_json_escaped(
            string $value,
            string $expectedStderr
        ): void {
            $session = new FormIdCommandSession([
                'form_id' => 41,
                'source' => 'saved-option',
            ]);
            $result = $this->invokeCommand($session, [], ['format' => $value]);

            $this->assertSame('', $result['stdout']);
            $this->assertSame($expectedStderr, $result['stderr']);
            $this->assertSame(2, $result['status']);
            $this->assertSame(0, $session->calls);
        }

        public function unsupportedFormatProvider(): array
        {
            return [
                'plain yaml' => [
                    'yaml',
                    "Error: unsupported format \"yaml\"; supported format: json\n",
                ],
                'quote LF ESC' => [
                    "ya\"ml\n\e",
                    "Error: unsupported format \"ya\\\"ml\\n\\u001b\"; supported format: json\n",
                ],
            ];
        }

        public function test_invalid_utf8_format_uses_generic_runtime_error(): void
        {
            $session = new FormIdCommandSession([
                'form_id' => 41,
                'source' => 'saved-option',
            ]);
            $result = $this->invokeCommand($session, [], ['format' => "\xB1"]);

            $this->assertRuntimeFailure($result);
            $this->assertSame(0, $session->calls);
        }

        /**
         * @dataProvider malformedResolutionProvider
         */
        public function test_malformed_resolution_uses_generic_runtime_error(
            array $resolution
        ): void {
            $session = new FormIdCommandSession($resolution);
            $result = $this->invokeCommand($session);

            $this->assertRuntimeFailure($result);
            $this->assertSame(1, $session->calls);
        }

        public function malformedResolutionProvider(): array
        {
            return [
                'missing source' => [['form_id' => 41]],
                'missing ID' => [['source' => 'saved-option']],
                'noninteger ID' => [['form_id' => '41', 'source' => 'saved-option']],
                'unknown source' => [['form_id' => 41, 'source' => 'unknown']],
                'positive unresolved' => [['form_id' => 41, 'source' => 'unresolved']],
                'zero saved' => [['form_id' => 0, 'source' => 'saved-option']],
                'negative default' => [['form_id' => -7, 'source' => 'environment-default']],
            ];
        }

        /**
         * @dataProvider throwableProvider
         */
        public function test_throwables_use_generic_runtime_error(\Throwable $failure): void
        {
            $session = new FormIdCommandSession([], $failure);
            $result = $this->invokeCommand($session);

            $this->assertRuntimeFailure($result);
            $this->assertSame(1, $session->calls);
            $this->assertStringNotContainsString('synthetic-marker', $result['stderr']);
        }

        public function throwableProvider(): array
        {
            return [
                'Exception' => [new \RuntimeException('synthetic-marker')],
                'Error' => [new \Error('synthetic-marker')],
            ];
        }

        /**
         * @dataProvider noWritePathProvider
         */
        public function test_handler_performs_no_source_reread_or_write(
            array $resolution,
            \Throwable $failure = null,
            array $args = [],
            array $assocArgs = [],
            int $expectedStatus = 0,
            int $expectedResolutionCalls = 1
        ): void
        {
            foreach ([
                'get_option',
                'add_option',
                'update_option',
                'delete_option',
                'wp_insert_post',
                'wp_update_post',
                'wp_delete_post',
                'wp_insert_attachment',
            ] as $function) {
                Functions\expect($function)->never();
            }

            \GFAPI::reset();
            $database = new FormIdDatabaseWriteObserver();
            $previousDatabase = $GLOBALS['wpdb'] ?? null;
            $GLOBALS['wpdb'] = $database;
            $marker = $this->createNoWriteMarker();
            $session = new FormIdCommandSession($resolution, $failure);
            $beforeSession = $session->snapshot();
            $beforeFiles = $this->snapshotNoWriteMarker($marker);

            try {
                $result = $this->invokeCommand($session, $args, $assocArgs);
                $afterSession = $session->snapshot();
                $afterFiles = $this->snapshotNoWriteMarker($marker);

                $this->assertSame($expectedStatus, $result['status']);
                $this->assertSame(
                    $beforeSession['calls'] + $expectedResolutionCalls,
                    $afterSession['calls']
                );
                unset($beforeSession['calls'], $afterSession['calls']);
                $this->assertSame($beforeSession, $afterSession);
                $this->assertSame([], \GFAPI::$write_calls);
                $this->assertSame([], $database->attempts);
                $this->assertSame($beforeFiles, $afterFiles);
            } finally {
                if ($previousDatabase === null) {
                    unset($GLOBALS['wpdb']);
                } else {
                    $GLOBALS['wpdb'] = $previousDatabase;
                }
                $this->removeNoWriteMarker($marker);
                \GFAPI::reset();
            }
        }

        public function noWritePathProvider(): array
        {
            return [
                'positive' => [
                    ['form_id' => 41, 'source' => 'saved-option'],
                    null,
                    [],
                    ['format' => 'json'],
                    0,
                    1,
                ],
                'unresolved' => [
                    ['form_id' => 0, 'source' => 'unresolved'],
                    null,
                    [],
                    [],
                    1,
                    1,
                ],
                'invalid usage' => [
                    ['form_id' => 41, 'source' => 'saved-option'],
                    null,
                    ['extra'],
                    [],
                    2,
                    0,
                ],
                'throwing resolution' => [
                    [],
                    new \RuntimeException('synthetic-no-write-marker'),
                    [],
                    [],
                    2,
                    1,
                ],
            ];
        }

        public function test_added_form_id_path_reachable_code_is_read_only(): void
        {
            $handler = file_get_contents(
                dirname(__DIR__, 2) . '/include/cli-form-id.php'
            );
            $constructor = $this->methodSource(
                new \ReflectionMethod(RegistrationSession::class, '__construct')
            );
            $accessor = $this->methodSource(
                new \ReflectionMethod(
                    RegistrationSession::class,
                    'get_form_id_resolution'
                )
            );
            $registration = $this->registrationMethodSource();

            $this->assertSame(1, substr_count($constructor, 'get_option('));
            $this->assertStringNotContainsString('get_option(', $handler);
            $this->assertStringNotContainsString('get_option(', $accessor);
            $this->assertStringContainsString(
                "require_once PL_PLUGIN_DIR . 'include/cli-form-id.php'",
                $registration
            );
            $this->assertStringContainsString(
                "'private-lesson form-id'",
                $registration
            );

            $reachableAddedPath = $constructor . $accessor . $handler . $registration;
            foreach ([
                'GFAPI',
                '$wpdb',
                'add_option(',
                'update_option(',
                'delete_option(',
                'wp_insert_post(',
                'wp_update_post(',
                'wp_delete_post(',
                'file_put_contents(',
                'fwrite(',
                'unlink(',
                'rename(',
                'copy(',
                'mkdir(',
                'rmdir(',
                'touch(',
                'exec(',
                'shell_exec(',
                'proc_open(',
                'register_rest_route(',
            ] as $forbidden) {
                $this->assertStringNotContainsString(
                    $forbidden,
                    $reachableAddedPath
                );
            }
        }

        private function invokeCommand(
            FormIdCommandSession $session,
            array $args = [],
            array $assocArgs = []
        ): array {
            if (!class_exists(PrivateLessonFormIdCommand::class)) {
                $this->fail('PrivateLessonFormIdCommand is not implemented.');
            }
            $command = new PrivateLessonFormIdCommand($session);
            return $this->invokeExistingCommand($command, $args, $assocArgs);
        }

        private function invokeExistingCommand(
            PrivateLessonFormIdCommand $command,
            array $args = [],
            array $assocArgs = []
        ): array {
            $status = 0;
            try {
                $command($args, $assocArgs);
            } catch (\PrivateFormIdHalt $halt) {
                $status = $halt->status;
            }
            return [
                'stdout' => \WP_CLI::$stdout,
                'stderr' => \WP_CLI::$stderr,
                'status' => $status,
            ];
        }

        private function assertRuntimeFailure(array $result): void
        {
            $this->assertSame('', $result['stdout']);
            $this->assertSame(
                "Error: unable to resolve the effective Private Lesson form ID.\n",
                $result['stderr']
            );
            $this->assertSame(2, $result['status']);
        }

        private function createNoWriteMarker(): string
        {
            $directory = dirname(__DIR__, 2)
                . '/build/test-runtime/form-id-no-write/';
            if (!is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents(
                $directory . 'state.json',
                json_encode(['sentinel' => 'unchanged'], JSON_PRETTY_PRINT)
            );
            return $directory;
        }

        private function snapshotNoWriteMarker(string $directory): array
        {
            $snapshot = [];
            foreach (glob($directory . '*') as $path) {
                $snapshot[basename($path)] = hash_file('sha256', $path);
            }
            ksort($snapshot);
            return $snapshot;
        }

        private function removeNoWriteMarker(string $directory): void
        {
            foreach (glob($directory . '*') as $path) {
                unlink($path);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }

        private function methodSource(\ReflectionMethod $method): string
        {
            $lines = file($method->getFileName());
            return implode(
                '',
                array_slice(
                    $lines,
                    $method->getStartLine() - 1,
                    $method->getEndLine() - $method->getStartLine() + 1
                )
            );
        }

        private function registrationMethodSource(): string
        {
            $source = file_get_contents(
                dirname(__DIR__, 2) . '/private-lesson-registration.php'
            );
            $start = strpos($source, 'public function on_plugin_load(): void');
            $end = strpos($source, 'public function on_plugin_activate(): void');
            $this->assertNotFalse($start);
            $this->assertNotFalse($end);
            return substr($source, $start, $end - $start);
        }
    }
}
