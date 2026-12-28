<?php

namespace {
    require_once dirname(__DIR__) . '/Fixtures/FormIdCommand/wp-cli-shim.php';
    require_once dirname(__DIR__, 2) . '/include/cli-form-id.php';
}

namespace Tests\Integration {

    use skibacs\coaching\PrivateLessonFormIdCommand;
    use skibacs\coaching\RegistrationSession;

    class ObservedIntegrationFormIdSession extends RegistrationSession
    {
        public const PLUGIN_DIR = __DIR__
            . '/../../build/test-runtime/form-id-integration/';
        public const PLUGIN_URL = 'http://localhost/form-id-integration/';

        public $resolutionCalls = 0;
        public $throwOnResolution = false;

        public function get_form_id_resolution(): array
        {
            ++$this->resolutionCalls;
            if ($this->throwOnResolution) {
                throw new \RuntimeException('synthetic-integration-marker');
            }
            return parent::get_form_id_resolution();
        }
    }

    final class FormIdCommandNoWriteIntegrationTest extends TestCase
    {
        private $savedOptionRow;

        public function setUp(): void
        {
            parent::setUp();
            $this->savedOptionRow = $this->optionRow('pl_form_id');
            $this->writeRuntimeConfig();
        }

        public function tearDown(): void
        {
            try {
                $this->restoreOptionRow('pl_form_id', $this->savedOptionRow);
                $this->removeRuntimeConfig();
                \GFAPI::reset();
                \WP_CLI::reset();
            } finally {
                parent::tearDown();
            }
        }

        /**
         * @dataProvider observedPathProvider
         */
        public function test_real_session_and_handler_leave_wordpress_state_unchanged(
            string $mode,
            array $args,
            array $assocArgs,
            string $stdout,
            string $stderr,
            int $status,
            int $resolutionCalls
        ): void {
            $this->setSavedFormId($mode === 'unresolved' ? null : 41);
            $before = $this->wordpressStateSnapshot();
            $queries = [];
            $writeHooks = [];
            $queryObserver = static function ($sql) use (&$queries) {
                $queries[] = $sql;
                return $sql;
            };
            $writeObserver = static function (...$ignored) use (&$writeHooks): void {
                $writeHooks[] = current_filter();
            };
            $hooks = [
                'added_option',
                'updated_option',
                'deleted_option',
                'wp_insert_post',
                'post_updated',
                'before_delete_post',
                'deleted_post',
            ];
            add_filter('query', $queryObserver, 999);
            foreach ($hooks as $hook) {
                add_action($hook, $writeObserver, 999, 3);
            }
            \GFAPI::reset();
            \WP_CLI::reset();

            try {
                $session = new ObservedIntegrationFormIdSession();
                $session->throwOnResolution = $mode === 'throwing';
                $command = new PrivateLessonFormIdCommand($session);
                $result = $this->invokeCommand($command, $args, $assocArgs);
            } finally {
                remove_filter('query', $queryObserver, 999);
                foreach ($hooks as $hook) {
                    remove_action($hook, $writeObserver, 999);
                }
            }
            $after = $this->wordpressStateSnapshot();

            $this->assertSame($stdout, $result['stdout']);
            $this->assertSame($stderr, $result['stderr']);
            $this->assertSame($status, $result['status']);
            $this->assertSame($resolutionCalls, $session->resolutionCalls);
            $this->assertSame([], $writeHooks);
            $this->assertSame([], \GFAPI::$write_calls);
            $this->assertNotSame([], $queries);
            $this->assertTrue(
                array_reduce(
                    $queries,
                    static function (bool $found, string $query): bool {
                        return $found || stripos($query, 'options') !== false;
                    },
                    false
                ),
                'Expected an observed WordPress option query.'
            );
            foreach ($queries as $query) {
                $this->assertDoesNotMatchRegularExpression(
                    '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i',
                    $query
                );
            }
            $this->assertSame($before, $after);
        }

        public function observedPathProvider(): array
        {
            return [
                'positive' => [
                    'positive',
                    [],
                    ['format' => 'json'],
                    "{\"form_id\":41,\"source\":\"saved-option\"}\n",
                    '',
                    0,
                    1,
                ],
                'unresolved' => [
                    'unresolved',
                    [],
                    [],
                    "form_id=0 source=unresolved\n",
                    "Error: effective Private Lesson form ID is unresolved.\n",
                    1,
                    1,
                ],
                'invalid usage' => [
                    'invalid-usage',
                    ['extra'],
                    [],
                    '',
                    "Error: invalid usage; expected: wp private-lesson form-id [--format=json]\n",
                    2,
                    0,
                ],
                'throwing resolution' => [
                    'throwing',
                    [],
                    [],
                    '',
                    "Error: unable to resolve the effective Private Lesson form ID.\n",
                    2,
                    1,
                ],
            ];
        }

        private function invokeCommand(
            PrivateLessonFormIdCommand $command,
            array $args,
            array $assocArgs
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

        private function wordpressStateSnapshot(): array
        {
            global $wpdb;
            return [
                'option' => $this->optionRow('pl_form_id'),
                'posts' => $wpdb->get_row(
                    "SELECT COUNT(*) AS count, "
                    . "COALESCE(SUM(ID), 0) AS id_sum, "
                    . "COALESCE(MAX(ID), 0) AS max_id "
                    . "FROM {$wpdb->posts}",
                    ARRAY_A
                ),
                'journal' => $wpdb->get_row(
                    "SELECT COUNT(*) AS count, "
                    . "COALESCE(SUM(id), 0) AS id_sum, "
                    . "COALESCE(MAX(id), 0) AS max_id "
                    . "FROM {$wpdb->prefix}pl_journal",
                    ARRAY_A
                ),
            ];
        }

        private function optionRow(string $key): ?array
        {
            global $wpdb;
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT option_id, option_name, option_value, autoload "
                    . "FROM {$wpdb->options} WHERE option_name = %s",
                    $key
                ),
                ARRAY_A
            );
            return $row === null ? null : $row;
        }

        private function setSavedFormId(?int $value): void
        {
            if ($value === null) {
                delete_option('pl_form_id');
            } else {
                update_option('pl_form_id', $value);
            }
            wp_cache_delete('pl_form_id', 'options');
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
        }

        private function restoreOptionRow(string $key, ?array $row): void
        {
            global $wpdb;
            $wpdb->delete($wpdb->options, ['option_name' => $key]);
            if ($row !== null) {
                $wpdb->insert($wpdb->options, $row);
            }
            wp_cache_delete($key, 'options');
        }

        private function writeRuntimeConfig(): void
        {
            $path = ObservedIntegrationFormIdSession::PLUGIN_DIR
                . 'build/env/config.php';
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents(
                $path,
                "<?php\nreturn [\n"
                . "    'private-lesson-registration' => [\n"
                . "        'default_form_id' => 0,\n"
                . "    ],\n"
                . "];\n"
            );
        }

        private function removeRuntimeConfig(): void
        {
            $pluginDir = ObservedIntegrationFormIdSession::PLUGIN_DIR;
            $path = $pluginDir . 'build/env/config.php';
            if (is_file($path)) {
                unlink($path);
            }
            foreach ([$pluginDir . 'build/env', $pluginDir . 'build', $pluginDir] as $directory) {
                if (is_dir($directory)) {
                    rmdir($directory);
                }
            }
        }
    }
}
