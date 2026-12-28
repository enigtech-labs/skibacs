<?php

namespace {
    require_once dirname(__DIR__) . '/Fixtures/FormCommand/wp-cli-shim.php';
}

namespace Tests\Unit {

    use Brain\Monkey\Functions;
    use skibacs\lesson\GroupLessonFormIdCommand;
    use skibacs\lesson\GroupLessonFormUpdateCommand;
    use skibacs\lesson\GroupLessonFormUpdater;
    use skibacs\lesson\RegistrationSession;

    final class GroupFormCommandSession extends RegistrationSession
    {
        private $resolution;
        public $calls = 0;

        public function __construct(array $resolution)
        {
            $this->resolution = $resolution;
        }

        public function get_form_id_resolution(): array
        {
            ++$this->calls;
            return $this->resolution;
        }
    }

    final class GroupLessonFormCommandTest extends TestCase
    {
        protected function setUp(): void
        {
            parent::setUp();
            \WP_CLI::reset();
            require_once dirname(__DIR__, 2) . '/include/cli-form-id.php';
            require_once dirname(__DIR__, 2) . '/include/cli-form-update.php';
        }

        public function test_form_id_reports_cached_authority_with_provenance(): void
        {
            $session = new GroupFormCommandSession([
                'form_id' => 27,
                'source' => 'saved-option',
            ]);

            (new GroupLessonFormIdCommand($session))(
                [],
                ['format' => 'json']
            );

            $this->assertSame(
                "{\"form_id\":27,\"source\":\"saved-option\"}\n",
                \WP_CLI::$stdout
            );
            $this->assertSame('', \WP_CLI::$stderr);
            $this->assertSame(1, $session->calls);
        }

        public function test_session_resolution_accessor_is_cached_and_read_only(): void
        {
            Functions\expect('get_option')->never();
            $session = (new \ReflectionClass(RegistrationSession::class))
                ->newInstanceWithoutConstructor();
            $seed = \Closure::bind(
                function (): void {
                    $this->property_cache = [
                        'form_id' => 27,
                        'form_id_source' => 'environment-default',
                    ];
                },
                $session,
                RegistrationSession::class
            );
            $seed();

            $this->assertSame(
                ['form_id' => 27, 'source' => 'environment-default'],
                $session->get_form_id_resolution()
            );
        }

        public function test_form_update_requires_positional_payload_and_json(): void
        {
            $command = new GroupLessonFormUpdateCommand(
                $this->updater([], [], [])
            );

            $status = $this->invoke($command, [], ['format' => 'json']);

            $this->assertSame(2, $status);
            $this->assertSame('', \WP_CLI::$stdout);
            $this->assertStringContainsString(
                'wp group-lesson form-update <payload> --format=json',
                \WP_CLI::$stderr
            );
        }

        public function test_update_overrides_payload_id_after_verified_preimage_once(): void
        {
            $calls = ['get' => 0, 'update' => 0];
            $preimage = '';
            $payload = json_encode([
                '0' => [
                    'id' => 999,
                    'fields' => [['id' => 1, 'type' => 'text']],
                ],
                'version' => '2.9',
            ]);
            $updater = $this->updater(
                ['field' => ['field_id' => 1, 'type' => 'text']],
                [
                    'resolve_local_regular' => static function (
                        string $path
                    ): ?string {
                        return $path === '/payload.json' ? $path : null;
                    },
                    'read_file' => static function () use ($payload): string {
                        return $payload;
                    },
                    'get_form' => static function (int $formId) use (
                        &$calls
                    ): array {
                        ++$calls['get'];
                        return [
                            'id' => $formId,
                            'fields' => [['id' => 1, 'type' => 'text']],
                        ];
                    },
                    'create_exclusive' => static function () {
                        return new \stdClass();
                    },
                    'write_all' => static function (
                        $handle,
                        string $bytes
                    ) use (&$preimage): bool {
                        $preimage = $bytes;
                        return true;
                    },
                    'flush_close' => static function (): bool {
                        return true;
                    },
                    'read_back' => static function () use (&$preimage): string {
                        return $preimage;
                    },
                    'update_form' => function (
                        array $form,
                        int $formId
                    ) use (&$calls): bool {
                        ++$calls['update'];
                        $this->assertSame(999, $form['id']);
                        $this->assertSame(27, $formId);
                        return true;
                    },
                ],
                ['form_id' => 27, 'source' => 'environment-default']
            );

            $outcome = $updater->run(
                '/payload.json',
                '/new-backup.json',
                false
            );

            $this->assertSame('updated', $outcome['result']);
            $this->assertSame(27, $outcome['form_id']);
            $this->assertSame(999, $outcome['payload_form_id']);
            $this->assertSame('/new-backup.json', $outcome['backup_path']);
            $this->assertSame(['get' => 1, 'update' => 1], $calls);
            $this->assertStringContainsString('"id": 27', $preimage);
        }

        public function test_group_pricing_remains_form_specific_and_outside_update(): void
        {
            $session = file_get_contents(
                dirname(__DIR__, 2) . '/include/cls-my-session.php'
            );
            $updater = file_get_contents(
                dirname(__DIR__, 2) . '/include/cli-form-update.php'
            );

            $this->assertStringContainsString(
                "static::ABBR . '_pricing_' . \$this->form_id",
                $session
            );
            $this->assertStringNotContainsString('pricing_', $updater);
            $this->assertStringNotContainsString('update_option(', $updater);
        }

        public function test_vendor_failure_is_not_retried_or_read_after_write(): void
        {
            $calls = ['get' => 0, 'update' => 0];
            $preimage = '';
            $payload = json_encode([
                '0' => [
                    'id' => 158,
                    'fields' => [['id' => 1, 'type' => 'text']],
                ],
                'version' => '2.9',
            ]);
            $updater = $this->updater(
                ['field' => ['field_id' => 1, 'type' => 'text']],
                [
                    'resolve_local_regular' => static function (
                        string $path
                    ): ?string {
                        return $path;
                    },
                    'read_file' => static function () use ($payload): string {
                        return $payload;
                    },
                    'get_form' => static function (int $formId) use (
                        &$calls
                    ): array {
                        ++$calls['get'];
                        return [
                            'id' => $formId,
                            'fields' => [['id' => 1, 'type' => 'text']],
                        ];
                    },
                    'create_exclusive' => static function () {
                        return new \stdClass();
                    },
                    'write_all' => static function (
                        $handle,
                        string $bytes
                    ) use (&$preimage): bool {
                        $preimage = $bytes;
                        return true;
                    },
                    'flush_close' => static function (): bool {
                        return true;
                    },
                    'read_back' => static function () use (&$preimage): string {
                        return $preimage;
                    },
                    'update_form' => static function () use (&$calls): bool {
                        ++$calls['update'];
                        return false;
                    },
                ]
            );

            $outcome = $updater->run('/payload.json', '/backup.json', false);

            $this->assertSame('vendor-update', $outcome['stage']);
            $this->assertSame('failed', $outcome['result']);
            $this->assertSame(['get' => 1, 'update' => 1], $calls);
        }

        public function test_registration_dispatch_is_narrow(): void
        {
            $registration = file_get_contents(
                dirname(__DIR__, 2) . '/lesson-registration.php'
            );

            $this->assertStringContainsString(
                "defined('WP_CLI') && WP_CLI",
                $registration
            );
            $this->assertStringContainsString(
                "'group-lesson form-id'",
                $registration
            );
            $this->assertStringContainsString(
                "'group-lesson form-update'",
                $registration
            );
        }

        private function updater(
            array $metadata,
            array $seams,
            array $resolution = ['form_id' => 27, 'source' => 'saved-option']
        ): GroupLessonFormUpdater {
            return new GroupLessonFormUpdater(
                new GroupFormCommandSession($resolution),
                $metadata,
                $seams
            );
        }

        private function invoke(
            GroupLessonFormUpdateCommand $command,
            array $args,
            array $assocArgs
        ): int {
            try {
                $command($args, $assocArgs);
            } catch (\GroupFormCommandHalt $halt) {
                return $halt->status;
            }
            return 0;
        }
    }
}
