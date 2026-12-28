<?php

namespace {
    require_once dirname(__DIR__) . '/Fixtures/FormIdCommand/wp-cli-shim.php';
    require_once dirname(__DIR__)
        . '/Fixtures/FormIdCommand/form-update-support.php';
    require_once dirname(__DIR__)
        . '/Fixtures/FormIdCommand/form-update-data.php';
}

namespace Tests\Unit {

    use skibacs\coaching\PrivateLessonFormUpdateCommand;
    use skibacs\coaching\PrivateLessonFormUpdater;
    use skibacs\coaching\RegistrationSession;
    use Tests\Fixtures\FormIdCommand\FormUpdateData;
    use Tests\Fixtures\FormIdCommand\FormUpdateOwnedFixture;

    final class FormUpdateCommandSession extends RegistrationSession
    {
        private $resolution;
        public $calls = 0;

        public function __construct(array $resolution = null)
        {
            $this->resolution = $resolution ?? [
                'form_id' => 43,
                'source' => 'environment-default',
            ];
        }

        public function get_form_id_resolution(): array
        {
            ++$this->calls;
            return $this->resolution;
        }
    }

    final class PrivateLessonFormUpdateCommandTest extends TestCase
    {
        private const USAGE = 'Error: [stage=usage] invalid usage; expected: '
            . 'wp private-lesson form-update --from=<path> '
            . '[--backup-to=<path>] [--dry-run] [--format=human|json]'
            . "\n";

        protected function setUp(): void
        {
            parent::setUp();
            \WP_CLI::reset();
            $path = dirname(__DIR__, 2) . '/include/cli-form-update.php';
            if (is_file($path)) {
                require_once $path;
            }
        }

        /**
         * @dataProvider invalidUsageProvider
         */
        public function test_usage_faults_precede_runtime_work(
            array $args,
            array $assocArgs
        ): void {
            $session = new FormUpdateCommandSession();
            $result = $this->invoke($session, $args, $assocArgs);

            $this->assertSame('', $result['stdout']);
            $this->assertSame(self::USAGE, $result['stderr']);
            $this->assertSame(2, $result['status']);
            $this->assertSame(0, $session->calls);
        }

        public function invalidUsageProvider(): array
        {
            return [
                'positional before unknown' => [
                    ['extra'],
                    ['unknown' => 'value'],
                ],
                'valueless from before unknown' => [
                    [],
                    ['from' => true, 'unknown' => 'value'],
                ],
                'valueless backup' => [
                    [],
                    ['from' => '/tmp/input.json', 'backup-to' => true],
                ],
                'valueless format' => [
                    [],
                    [
                        'from' => '/tmp/input.json',
                        'backup-to' => '/tmp/backup.json',
                        'format' => true,
                    ],
                ],
                'value-bearing dry-run' => [
                    [],
                    ['from' => '/tmp/input.json', 'dry-run' => 'yes'],
                ],
                'unknown before missing' => [
                    [],
                    ['unknown' => 'value'],
                ],
                'missing from' => [
                    [],
                    ['backup-to' => '/tmp/backup.json'],
                ],
                'missing mutating backup' => [
                    [],
                    ['from' => '/tmp/input.json'],
                ],
                'unparseable plus missing' => [
                    [],
                    ['backup-to' => true],
                ],
                'unparseable plus unsupported' => [
                    [],
                    [
                        'from' => '/tmp/input.json',
                        'backup-to' => true,
                        'format' => 'yaml',
                    ],
                ],
                'unknown plus unsupported' => [
                    [],
                    [
                        'from' => '/tmp/input.json',
                        'backup-to' => '/tmp/backup.json',
                        'unknown' => 'value',
                        'format' => 'yaml',
                    ],
                ],
            ];
        }

        /**
         * @dataProvider unsupportedFormatProvider
         */
        public function test_unsupported_format_is_safely_escaped(
            string $format,
            string $expectedToken
        ): void {
            $session = new FormUpdateCommandSession();
            $result = $this->invoke(
                $session,
                [],
                [
                    'from' => '/tmp/input.json',
                    'backup-to' => '/tmp/backup.json',
                    'format' => $format,
                ]
            );

            $this->assertSame('', $result['stdout']);
            $this->assertSame(
                'Error: [stage=usage] unsupported format '
                    . $expectedToken
                    . '; supported formats: human, json'
                    . "\n",
                $result['stderr']
            );
            $this->assertSame(2, $result['status']);
            $this->assertSame(0, $session->calls);
        }

        public function unsupportedFormatProvider(): array
        {
            return [
                'plain' => ['yaml', '"yaml"'],
                'escaped' => [
                    "ya\"ml\\\n\u{00e9}",
                    '"ya\\"ml\\\\\\n\\u00e9"',
                ],
            ];
        }

        public function test_missing_option_precedes_unsupported_format(): void
        {
            $session = new FormUpdateCommandSession();
            $result = $this->invoke(
                $session,
                [],
                ['from' => '/tmp/input.json', 'format' => 'yaml']
            );

            $this->assertSame(self::USAGE, $result['stderr']);
            $this->assertSame(2, $result['status']);
            $this->assertSame(0, $session->calls);
        }

        public function test_present_empty_is_not_missing(): void
        {
            $session = new FormUpdateCommandSession();
            $emptyFrom = $this->invoke(
                $session,
                [],
                ['from' => '', 'dry-run' => true, 'format' => 'json']
            );
            $this->assertSame(3, $emptyFrom['status']);
            $this->assertStringContainsString(
                '"stage":"payload-path"',
                $emptyFrom['stdout']
            );
            $this->assertSame(1, $session->calls);

            $emptyBackup = $this->invokeConfigured(
                $this->configuredUpdater($this->validEnvelope()),
                [
                    'from' => '/owned/form.json',
                    'backup-to' => '',
                    'format' => 'json',
                ]
            );
            $this->assertSame(4, $emptyBackup['status']);
            $this->assertStringContainsString(
                '"stage":"preimage-create"',
                $emptyBackup['stdout']
            );

            $emptyFormat = $this->invoke(
                new FormUpdateCommandSession(),
                [],
                [
                    'from' => '/owned/form.json',
                    'backup-to' => '/owned/backup.json',
                    'format' => '',
                ]
            );
            $this->assertSame(2, $emptyFormat['status']);
            $this->assertSame(
                "Error: [stage=usage] unsupported format \"\"; "
                    . "supported formats: human, json\n",
                $emptyFormat['stderr']
            );
        }

        public function test_json_resolution_refusal_is_one_record(): void
        {
            $session = new FormUpdateCommandSession([
                'form_id' => 0,
                'source' => 'unresolved',
            ]);
            $result = $this->invoke(
                $session,
                [],
                [
                    'from' => '/unreadable.json',
                    'dry-run' => true,
                    'format' => 'json',
                ]
            );

            $this->assertSame(
                '{"stage":"destination-resolution","form_id":null,'
                    . '"source":null,"payload_form_id":null,'
                    . '"payload_version":null,"field_count":null,'
                    . '"backup_path":null,"dry_run":true,"result":"refused"}'
                    . "\n",
                $result['stdout']
            );
            $this->assertSame('', $result['stderr']);
            $this->assertSame(1, $result['status']);
            $this->assertSame(1, $session->calls);
        }

        public function test_json_dry_run_matches_fixed_shape(): void
        {
            $envelope = $this->validEnvelope();
            FormUpdateOwnedFixture::run(
                'json-dry-run',
                function (FormUpdateOwnedFixture $fixture) use (
                    $envelope
                ): void {
                    $existing = $fixture->write(
                        'existing-backup.json',
                        'sentinel'
                    );
                    foreach (['', 'https://example.invalid/backup', $existing]
                        as $backup
                    ) {
                        $calls = ['backup' => 0, 'vendor' => 0];
                        $result = $this->invokeConfigured(
                            $this->configuredUpdater(
                                $envelope,
                                [
                                    'create_exclusive' => static function () use (
                                        &$calls
                                    ) {
                                        ++$calls['backup'];
                                        return false;
                                    },
                                    'update_form' => static function () use (
                                        &$calls
                                    ): bool {
                                        ++$calls['vendor'];
                                        return true;
                                    },
                                ]
                            ),
                            [
                                'from' => '/owned/form.json',
                                'backup-to' => $backup,
                                'dry-run' => true,
                                'format' => 'json',
                            ]
                        );

                        $this->assertSame(
                            '{"stage":"complete","form_id":43,'
                                . '"source":"environment-default",'
                                . '"payload_form_id":210,'
                                . '"payload_version":"3.1.2",'
                                . '"field_count":'
                                . count($envelope['0']['fields']) . ','
                                . '"backup_path":null,"dry_run":true,'
                                . '"result":"validated"}' . "\n",
                            $result['stdout']
                        );
                        $this->assertSame('', $result['stderr']);
                        $this->assertSame(0, $result['status']);
                        $this->assertSame(
                            ['backup' => 0, 'vendor' => 0],
                            $calls
                        );
                        $this->assertSame(
                            1,
                            substr_count($result['stdout'], "\n")
                        );
                    }
                    $this->assertSame('sentinel', file_get_contents($existing));
                }
            );
        }

        public function test_default_and_human_operation_records_are_exact(): void
        {
            $fixture = FormUpdateOwnedFixture::create('human');
            try {
                foreach (['omitted', 'explicit'] as $formatMode) {
                    $backup = $fixture->path(
                        $formatMode . '-mutation.json'
                    );
                    $mutationArgs = [
                        'from' => '/owned/form.json',
                        'backup-to' => $backup,
                    ];
                    if ($formatMode === 'explicit') {
                        $mutationArgs['format'] = 'human';
                    }
                    $mutation = $this->invokeConfigured(
                        $this->configuredUpdater($this->validEnvelope()),
                        $mutationArgs
                    );
                    $fixture->recordCreatedFile($backup);
                    $this->assertSame(
                        'stage=complete result=updated form_id=43 '
                            . 'source="environment-default" '
                            . 'payload_form_id=210 '
                            . 'payload_version="3.1.2" field_count=123 '
                            . 'backup_path='
                            . json_encode(
                                $backup,
                                JSON_UNESCAPED_SLASHES
                            )
                            . ' dry_run=false' . "\n",
                        $mutation['stdout']
                    );
                    $this->assertSame('', $mutation['stderr']);
                    $this->assertSame(0, $mutation['status']);
                    $this->assertSame(1, substr_count(
                        $mutation['stdout'] . $mutation['stderr'],
                        "\n"
                    ));

                    $existing = $fixture->write(
                        $formatMode . '-existing.json',
                        'sentinel'
                    );
                    foreach (['', 'https://example.invalid/backup', $existing]
                        as $dryRunBackup
                    ) {
                        $calls = ['backup' => 0, 'vendor' => 0];
                        $dryRunArgs = [
                            'from' => '/owned/form.json',
                            'backup-to' => $dryRunBackup,
                            'dry-run' => true,
                        ];
                        if ($formatMode === 'explicit') {
                            $dryRunArgs['format'] = 'human';
                        }
                        $dryRun = $this->invokeConfigured(
                            $this->configuredUpdater(
                                $this->validEnvelope(),
                                [
                                    'create_exclusive' => static function () use (
                                        &$calls
                                    ) {
                                        ++$calls['backup'];
                                        return false;
                                    },
                                    'update_form' => static function () use (
                                        &$calls
                                    ): bool {
                                        ++$calls['vendor'];
                                        return true;
                                    },
                                ]
                            ),
                            $dryRunArgs
                        );
                        $this->assertSame(
                            'stage=complete result=validated form_id=43 '
                                . 'source="environment-default" '
                                . 'payload_form_id=210 '
                                . 'payload_version="3.1.2" field_count=123 '
                                . 'backup_path=null dry_run=true' . "\n",
                            $dryRun['stdout']
                        );
                        $this->assertSame('', $dryRun['stderr']);
                        $this->assertSame(0, $dryRun['status']);
                        $this->assertSame(
                            ['backup' => 0, 'vendor' => 0],
                            $calls
                        );
                        $this->assertSame(1, substr_count(
                            $dryRun['stdout'] . $dryRun['stderr'],
                            "\n"
                        ));
                    }
                    $this->assertSame('sentinel', file_get_contents($existing));
                }
            } finally {
                $fixture->cleanup();
            }
        }

        public function test_invalid_utf8_format_is_output_safe(): void
        {
            $session = new FormUpdateCommandSession();
            $result = $this->invoke(
                $session,
                [],
                [
                    'from' => '/owned/form.json',
                    'backup-to' => '/owned/backup.json',
                    'format' => "\xB1",
                ]
            );

            $this->assertSame('', $result['stdout']);
            $this->assertSame(
                "Error: [stage=usage] unsupported format \"\\ufffd\"; "
                    . "supported formats: human, json\n",
                $result['stderr']
            );
            $this->assertSame(2, $result['status']);
            $this->assertSame(0, $session->calls);
        }

        public function test_first_failure_and_human_diagnostic_are_exact(): void
        {
            $session = new FormUpdateCommandSession([
                'form_id' => 0,
                'source' => 'unresolved',
            ]);
            $updater = new PrivateLessonFormUpdater(
                $session,
                require dirname(__DIR__, 2) . '/build/form/fields_meta.php',
                [
                    'resolve_local_regular' => static function (): ?string {
                        throw new \RuntimeException('later-stage-marker');
                    },
                ]
            );
            $result = $this->invokeConfigured(
                $updater,
                [
                    'from' => '/synthetic-secret-input.json',
                    'dry-run' => true,
                ]
            );

            $this->assertSame('', $result['stdout']);
            $this->assertSame(
                'Error: stage=destination-resolution result=refused '
                    . 'form_id=null source=null payload_form_id=null '
                    . 'payload_version=null field_count=null backup_path=null '
                    . 'dry_run=true diagnostic='
                    . '"effective Private Lesson form ID is unresolved."'
                    . "\n",
                $result['stderr']
            );
            $this->assertSame(1, $result['status']);
            $this->assertStringNotContainsString(
                'later-stage-marker',
                $result['stderr']
            );
            $this->assertStringNotContainsString(
                'synthetic-secret-input',
                $result['stderr']
            );
        }

        public function test_eight_simultaneous_fault_pairs_stop_first(): void
        {
            $fixture = FormUpdateOwnedFixture::create('pairs');
            $existingBackup = $fixture->write(
                'existing-backup.json',
                'sentinel'
            );
            $validBytes = json_encode(
                $this->validEnvelope(),
                JSON_UNESCAPED_SLASHES
            );
            $multiForm = $this->validEnvelope();
            $multiForm['0']['fields'] = 'invalid';
            $multiForm['1'] = ['id' => 999, 'fields' => 'invalid'];
            $cases = [
                'usage+unresolved' => [
                    'resolution' => [
                        'form_id' => 0,
                        'source' => 'unresolved',
                    ],
                    'args' => ['extra'],
                    'bytes' => $validBytes,
                    'destination' => false,
                    'metadata' => FormUpdateData::privateMetadata(),
                    'expected' => [
                        'stdout' => '',
                        'stderr' => self::USAGE,
                        'status' => 2,
                    ],
                    'calls' => [
                        'path' => 0,
                        'read' => 0,
                        'destination' => 0,
                        'create' => 0,
                        'vendor' => 0,
                    ],
                ],
                'unresolved+bad-payload' => [
                    'resolution' => [
                        'form_id' => 0,
                        'source' => 'unresolved',
                    ],
                    'args' => [],
                    'bytes' => '{',
                    'destination' => false,
                    'metadata' => FormUpdateData::privateMetadata(),
                    'expected' => [
                        'stdout' => '{"stage":"destination-resolution",'
                            . '"form_id":null,"source":null,'
                            . '"payload_form_id":null,'
                            . '"payload_version":null,"field_count":null,'
                            . '"backup_path":null,"dry_run":false,'
                            . '"result":"refused"}' . "\n",
                        'stderr' => '',
                        'status' => 1,
                    ],
                    'calls' => [
                        'path' => 0,
                        'read' => 0,
                        'destination' => 0,
                        'create' => 0,
                        'vendor' => 0,
                    ],
                ],
                'bad-json+absent-destination' => [
                    'resolution' => [
                        'form_id' => 43,
                        'source' => 'environment-default',
                    ],
                    'args' => [],
                    'bytes' => '{',
                    'destination' => false,
                    'metadata' => FormUpdateData::privateMetadata(),
                    'expected' => [
                        'stdout' => '{"stage":"payload-json","form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":null,'
                            . '"payload_version":null,"field_count":null,'
                            . '"backup_path":null,"dry_run":false,'
                            . '"result":"refused"}' . "\n",
                        'stderr' => '',
                        'status' => 3,
                    ],
                    'calls' => [
                        'path' => 1,
                        'read' => 1,
                        'destination' => 0,
                        'create' => 0,
                        'vendor' => 0,
                    ],
                ],
                'multi-form+invalid-fields' => [
                    'resolution' => [
                        'form_id' => 43,
                        'source' => 'environment-default',
                    ],
                    'args' => [],
                    'bytes' => json_encode(
                        $multiForm,
                        JSON_UNESCAPED_SLASHES
                    ),
                    'destination' => false,
                    'metadata' => FormUpdateData::privateMetadata(),
                    'expected' => [
                        'stdout' => '{"stage":"payload-envelope",'
                            . '"form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":null,"backup_path":null,'
                            . '"dry_run":false,"result":"refused"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 3,
                    ],
                    'calls' => [
                        'path' => 1,
                        'read' => 1,
                        'destination' => 0,
                        'create' => 0,
                        'vendor' => 0,
                    ],
                ],
                'invalid-fields+missing-declaration' => [
                    'resolution' => [
                        'form_id' => 43,
                        'source' => 'environment-default',
                    ],
                    'args' => [],
                    'bytes' => '{"0":{"id":210,"fields":{}},'
                        . '"version":"3.1.2"}',
                    'destination' => false,
                    'metadata' => [],
                    'expected' => [
                        'stdout' => '{"stage":"payload-fields",'
                            . '"form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":null,"backup_path":null,'
                            . '"dry_run":false,"result":"refused"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 3,
                    ],
                    'calls' => [
                        'path' => 1,
                        'read' => 1,
                        'destination' => 0,
                        'create' => 0,
                        'vendor' => 0,
                    ],
                ],
                'foreign-structure+absent-destination' => [
                    'resolution' => [
                        'form_id' => 43,
                        'source' => 'environment-default',
                    ],
                    'args' => [],
                    'bytes' => FormUpdateData::groupExportBytes(),
                    'destination' => false,
                    'metadata' => FormUpdateData::privateMetadata(),
                    'expected' => [
                        'stdout' => '{"stage":"payload-structure",'
                            . '"form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":209,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":230,"backup_path":null,'
                            . '"dry_run":false,"result":"refused"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 3,
                    ],
                    'calls' => [
                        'path' => 1,
                        'read' => 1,
                        'destination' => 0,
                        'create' => 0,
                        'vendor' => 0,
                    ],
                ],
                'absent-destination+existing-backup' => [
                    'resolution' => [
                        'form_id' => 43,
                        'source' => 'environment-default',
                    ],
                    'args' => [],
                    'bytes' => $validBytes,
                    'destination' => false,
                    'metadata' => FormUpdateData::privateMetadata(),
                    'expected' => [
                        'stdout' => '{"stage":"destination-state",'
                            . '"form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":123,"backup_path":null,'
                            . '"dry_run":false,"result":"refused"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 4,
                    ],
                    'calls' => [
                        'path' => 1,
                        'read' => 1,
                        'destination' => 1,
                        'create' => 0,
                        'vendor' => 0,
                    ],
                ],
                'existing-backup+unencodable-preimage' => [
                    'resolution' => [
                        'form_id' => 43,
                        'source' => 'environment-default',
                    ],
                    'args' => [],
                    'bytes' => $validBytes,
                    'destination' => array_replace(
                        $this->validDestination(),
                        ['title' => "\xB1"]
                    ),
                    'metadata' => FormUpdateData::privateMetadata(),
                    'expected' => [
                        'stdout' => '{"stage":"preimage-create",'
                            . '"form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":123,"backup_path":null,'
                            . '"dry_run":false,"result":"refused"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 4,
                    ],
                    'calls' => [
                        'path' => 1,
                        'read' => 1,
                        'destination' => 1,
                        'create' => 1,
                        'vendor' => 0,
                    ],
                ],
            ];

            try {
                foreach ($cases as $name => $case) {
                    $calls = [
                        'path' => 0,
                        'read' => 0,
                        'destination' => 0,
                        'create' => 0,
                        'vendor' => 0,
                    ];
                    $journal = [];
                    $session = new FormUpdateCommandSession(
                        $case['resolution']
                    );
                    $updater = new PrivateLessonFormUpdater(
                        $session,
                        $case['metadata'],
                        [
                            'resolve_local_regular' => static function () use (
                                &$calls,
                                &$journal
                            ): ?string {
                                ++$calls['path'];
                                $journal[] = 'path';
                                return '/owned/form.json';
                            },
                            'read_file' => static function () use (
                                &$calls,
                                &$journal,
                                $case
                            ): string {
                                ++$calls['read'];
                                $journal[] = 'read';
                                return $case['bytes'];
                            },
                            'get_form' => static function () use (
                                &$calls,
                                &$journal,
                                $case
                            ) {
                                ++$calls['destination'];
                                $journal[] = 'destination';
                                return $case['destination'];
                            },
                            'create_exclusive' => static function () use (
                                &$calls,
                                &$journal,
                                $existingBackup
                            ) {
                                ++$calls['create'];
                                $journal[] = 'create';
                                return @fopen($existingBackup, 'xb');
                            },
                            'update_form' => static function () use (
                                &$calls,
                                &$journal
                            ): bool {
                                ++$calls['vendor'];
                                $journal[] = 'vendor';
                                return true;
                            },
                        ]
                    );
                    $command = new PrivateLessonFormUpdateCommand($updater);
                    \WP_CLI::reset();
                    $status = 0;
                    try {
                        $command(
                            $case['args'],
                            [
                                'from' => '/owned/form.json',
                                'backup-to' => $existingBackup,
                                'format' => 'json',
                            ]
                        );
                    } catch (\PrivateFormIdHalt $halt) {
                        $status = $halt->status;
                    }
                    $this->assertSame(
                        $case['expected'],
                        [
                            'stdout' => \WP_CLI::$stdout,
                            'stderr' => \WP_CLI::$stderr,
                            'status' => $status,
                        ],
                        $name
                    );
                    $this->assertSame($case['calls'], $calls, $name);
                    $this->assertSame(
                        array_keys(array_filter($case['calls'])),
                        $journal,
                        $name
                    );
                    $this->assertSame(
                        'sentinel',
                        file_get_contents($existingBackup),
                        $name
                    );
                }
            } finally {
                $fixture->cleanup();
            }
        }

        public function test_metadata_frontier_and_redaction(): void
        {
            $bytes = '{"0":{"id":210,"fields":[]},"version":"3.1.2",'
                . '"notification":"synthetic-routing-marker@example.invalid"}';
            $updater = new PrivateLessonFormUpdater(
                new FormUpdateCommandSession(),
                require dirname(__DIR__, 2) . '/build/form/fields_meta.php',
                [
                    'resolve_local_regular' => static function (): ?string {
                        return '/synthetic-secret-input.json';
                    },
                    'read_file' => static function () use ($bytes): string {
                        return $bytes;
                    },
                ]
            );
            $result = $this->invokeConfigured(
                $updater,
                [
                    'from' => '/synthetic-secret-input.json',
                    'dry-run' => true,
                    'format' => 'json',
                ]
            );

            $this->assertSame(3, $result['status']);
            $this->assertSame(
                '{"stage":"payload-fields","form_id":43,'
                    . '"source":"environment-default",'
                    . '"payload_form_id":210,'
                    . '"payload_version":"3.1.2","field_count":0,'
                    . '"backup_path":null,"dry_run":true,'
                    . '"result":"refused"}' . "\n",
                $result['stdout']
            );
            $this->assertSame('', $result['stderr']);
            $this->assertStringNotContainsString(
                'synthetic-routing-marker',
                $result['stdout']
            );
            $this->assertStringNotContainsString(
                'synthetic-secret-input',
                $result['stdout']
            );
        }

        public function test_reused_command_has_fresh_outcome_state(): void
        {
            $fixture = FormUpdateOwnedFixture::create('stream');
            $bytes = json_encode(
                $this->validEnvelope(),
                JSON_UNESCAPED_SLASHES
            );
            $state = [
                'readable' => true,
                'update_result' => true,
                'updates' => [],
            ];
            $session = new FormUpdateCommandSession();
            $updater = new PrivateLessonFormUpdater(
                $session,
                require dirname(__DIR__, 2) . '/build/form/fields_meta.php',
                [
                    'resolve_local_regular' => static function () use (
                        &$state
                    ): ?string {
                        return $state['readable'] ? '/owned/form.json' : null;
                    },
                    'read_file' => static function () use ($bytes): string {
                        return $bytes;
                    },
                    'get_form' => function (): array {
                        return $this->validDestination();
                    },
                    'update_form' => static function (
                        array $form,
                        int $formId
                    ) use (&$state) {
                        $state['updates'][] = [$form, $formId];
                        return $state['update_result'];
                    },
                ]
            );
            $command = new PrivateLessonFormUpdateCommand($updater);
            $successfulBackup = $fixture->path('success.json');
            $failedBackup = $fixture->path('failure.json');

            try {
                $first = $this->captureCommand($command, [
                    'from' => '/owned/form.json',
                    'backup-to' => $successfulBackup,
                    'format' => 'json',
                ]);
                $fixture->recordCreatedFile($successfulBackup);
                $successfulDigest = hash_file('sha256', $successfulBackup);

                $state['readable'] = false;
                $second = $this->captureCommand($command, [
                    'from' => '/owned/form.json',
                    'dry-run' => true,
                    'format' => 'json',
                ]);

                $state['readable'] = true;
                $third = $this->captureCommand($command, [
                    'from' => '/owned/form.json',
                    'dry-run' => true,
                    'format' => 'json',
                ]);

                $state['update_result'] = false;
                $fourth = $this->captureCommand($command, [
                    'from' => '/owned/form.json',
                    'backup-to' => $failedBackup,
                    'format' => 'json',
                ]);
                $fixture->recordCreatedFile($failedBackup);

                $this->assertSame(
                    [
                        'stdout' => '{"stage":"complete","form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":123,"backup_path":'
                            . json_encode(
                                $successfulBackup,
                                JSON_UNESCAPED_SLASHES
                            )
                            . ',"dry_run":false,"result":"updated"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 0,
                    ],
                    $first
                );
                $this->assertSame(
                    [
                        'stdout' => '{"stage":"payload-path","form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":null,'
                            . '"payload_version":null,"field_count":null,'
                            . '"backup_path":null,"dry_run":true,'
                            . '"result":"refused"}' . "\n",
                        'stderr' => '',
                        'status' => 3,
                    ],
                    $second
                );
                $this->assertSame(
                    [
                        'stdout' => '{"stage":"complete","form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":123,"backup_path":null,'
                            . '"dry_run":true,"result":"validated"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 0,
                    ],
                    $third
                );
                $this->assertSame(
                    [
                        'stdout' => '{"stage":"vendor-update","form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":123,"backup_path":'
                            . json_encode(
                                $failedBackup,
                                JSON_UNESCAPED_SLASHES
                            )
                            . ',"dry_run":false,"result":"failed"}'
                            . "\n",
                        'stderr' => '',
                        'status' => 5,
                    ],
                    $fourth
                );
                $this->assertSame(
                    $successfulDigest,
                    hash_file('sha256', $successfulBackup)
                );
                $this->assertSame(4, $session->calls);
                $this->assertCount(2, $state['updates']);
                foreach ([$first, $second, $third, $fourth] as $capture) {
                    $this->assertSame(
                        1,
                        substr_count(
                            $capture['stdout'] . $capture['stderr'],
                            "\n"
                        )
                    );
                }
            } finally {
                $fixture->cleanup();
            }
        }

        public function test_verified_path_is_escaped_in_one_record(): void
        {
            $fixture = FormUpdateOwnedFixture::create('owner');
            $path = $fixture->path("private \"caf\u{00e9}\"\n.json");

            try {
                $updater = $this->configuredUpdater(
                    $this->validEnvelope(),
                    [
                        'update_form' => static function (): bool {
                            return false;
                        },
                    ]
                );
                $result = $this->invokeConfigured(
                    $updater,
                    [
                        'from' => '/owned/form.json',
                        'backup-to' => $path,
                        'format' => 'json',
                    ]
                );
                $fixture->recordCreatedFile($path);

                $this->assertSame(5, $result['status']);
                $this->assertSame('', $result['stderr']);
                $this->assertSame(1, substr_count($result['stdout'], "\n"));
                $normalized = str_replace(
                    $fixture->root(),
                    '<OWNED>',
                    $result['stdout']
                );
                $this->assertSame(
                    '{"stage":"vendor-update","form_id":43,'
                        . '"source":"environment-default",'
                        . '"payload_form_id":210,'
                        . '"payload_version":"3.1.2",'
                        . '"field_count":123,'
                        . '"backup_path":"<OWNED>/private '
                        . '\\"caf\\u00e9\\"\\n.json",'
                        . '"dry_run":false,"result":"failed"}' . "\n",
                    $normalized
                );
            } finally {
                $fixture->cleanup();
            }
        }

        public function test_invalid_utf8_filename_is_substituted_in_output(): void
        {
            $fixture = FormUpdateOwnedFixture::create('invalid-utf8');
            $path = $fixture->path("invalid-\xB1.json");
            try {
                $result = $this->invokeConfigured(
                    $this->configuredUpdater(
                        $this->validEnvelope(),
                        [
                            'update_form' => static function (): bool {
                                return false;
                            },
                        ]
                    ),
                    [
                        'from' => '/owned/form.json',
                        'backup-to' => $path,
                        'format' => 'json',
                    ]
                );
                $fixture->recordCreatedFile($path);
                $normalized = str_replace(
                    $fixture->root(),
                    '<OWNED>',
                    $result['stdout']
                );

                $this->assertSame(5, $result['status']);
                $this->assertSame('', $result['stderr']);
                $this->assertSame(
                    '{"stage":"vendor-update","form_id":43,'
                        . '"source":"environment-default",'
                        . '"payload_form_id":210,'
                        . '"payload_version":"3.1.2",'
                        . '"field_count":123,'
                        . '"backup_path":"<OWNED>/invalid-\\ufffd.json",'
                        . '"dry_run":false,"result":"failed"}' . "\n",
                    $normalized
                );
                $backupBytes = file_get_contents($path);
                $this->assertIsString($backupBytes);
                $backupEnvelope = json_decode($backupBytes, true);
                $this->assertSame(JSON_ERROR_NONE, json_last_error());
                $this->assertSame(43, $backupEnvelope['0']['id']);
                $this->assertSame('3.1.2', $backupEnvelope['version']);
            } finally {
                $fixture->cleanup();
            }
        }

        public function test_no_output_precedes_vendor_attempt(): void
        {
            $fixture = FormUpdateOwnedFixture::create('output');
            $backup = $fixture->path('backup.json');
            $observed = null;
            $updater = $this->configuredUpdater(
                $this->validEnvelope(),
                [
                    'update_form' => static function (
                        array $form,
                        int $formId
                    ) use (&$observed): bool {
                        $observed = [
                            'stdout' => \WP_CLI::$stdout,
                            'stderr' => \WP_CLI::$stderr,
                            'form_id' => $formId,
                            'payload_id' => $form['id'],
                        ];
                        return true;
                    },
                ]
            );

            try {
                $result = $this->invokeConfigured(
                    $updater,
                    [
                        'from' => '/owned/form.json',
                        'backup-to' => $backup,
                        'format' => 'json',
                    ]
                );
                $fixture->recordCreatedFile($backup);

                $this->assertSame('', $observed['stdout']);
                $this->assertSame('', $observed['stderr']);
                $this->assertSame(43, $observed['form_id']);
                $this->assertSame(210, $observed['payload_id']);
                $normalized = str_replace(
                    $fixture->root(),
                    '<OWNED>',
                    $result['stdout']
                );
                $this->assertSame(
                    '{"stage":"complete","form_id":43,'
                        . '"source":"environment-default",'
                        . '"payload_form_id":210,'
                        . '"payload_version":"3.1.2",'
                        . '"field_count":123,'
                        . '"backup_path":"<OWNED>/backup.json",'
                        . '"dry_run":false,"result":"updated"}' . "\n",
                    $normalized
                );
                $this->assertSame('', $result['stderr']);
                $this->assertSame(0, $result['status']);
            } finally {
                $fixture->cleanup();
            }
        }

        public function test_preimage_write_failure_has_null_path(): void
        {
            $fixture = FormUpdateOwnedFixture::create('preimage-write');
            $backup = $fixture->path('backup.json');
            $destination = $this->validDestination();
            $destination['title'] = "\xB1";
            try {
                $result = $this->invokeConfigured(
                    $this->configuredUpdater(
                        $this->validEnvelope(),
                        [
                            'get_form' => static function () use (
                                $destination
                            ): array {
                                return $destination;
                            },
                        ]
                    ),
                    [
                        'from' => '/owned/form.json',
                        'backup-to' => $backup,
                        'format' => 'json',
                    ]
                );
                $fixture->recordCreatedFile($backup);

                $this->assertSame(
                    '{"stage":"preimage-write","form_id":43,'
                        . '"source":"environment-default",'
                        . '"payload_form_id":210,'
                        . '"payload_version":"3.1.2",'
                        . '"field_count":123,"backup_path":null,'
                        . '"dry_run":false,"result":"refused"}' . "\n",
                    $result['stdout']
                );
                $this->assertSame('', $result['stderr']);
                $this->assertSame(4, $result['status']);
                $this->assertSame('', file_get_contents($backup));
            } finally {
                $fixture->cleanup();
            }
        }

        public function test_human_vendor_failure_preserves_recovery_artifact(): void
        {
            FormUpdateOwnedFixture::run(
                'human',
                function (FormUpdateOwnedFixture $fixture): void {
                    $backup = $fixture->path(
                        "recover \"caf\u{00e9}\"\n.json"
                    );
                    $result = $this->invokeConfigured(
                        $this->configuredUpdater(
                            $this->validEnvelope(),
                            [
                                'update_form' => static function (): bool {
                                    return false;
                                },
                            ]
                        ),
                        [
                            'from' => '/owned/form.json',
                            'backup-to' => $backup,
                            'format' => 'human',
                        ]
                    );
                    $fixture->recordCreatedFile($backup);
                    $normalized = str_replace(
                        $fixture->root(),
                        '<OWNED>',
                        $result['stderr']
                    );

                    $this->assertSame('', $result['stdout']);
                    $this->assertSame(5, $result['status']);
                    $this->assertSame(
                        'Error: stage=vendor-update result=failed form_id=43 '
                            . 'source="environment-default" '
                            . 'payload_form_id=210 '
                            . 'payload_version="3.1.2" field_count=123 '
                            . 'backup_path="<OWNED>/recover '
                            . '\\"caf\\u00e9\\"\\n.json" dry_run=false '
                            . 'diagnostic="Gravity Forms update failed; '
                            . 'destination may be partially modified; recover '
                            . 'from \\"<OWNED>/recover '
                            . '\\\\\\"caf\\\\u00e9\\\\\\"\\\\n.json\\"."'
                            . "\n",
                        $normalized
                    );
                    $backupBytes = file_get_contents($backup);
                    $this->assertIsString($backupBytes);
                    $backupEnvelope = json_decode($backupBytes, true);
                    $this->assertSame(JSON_ERROR_NONE, json_last_error());
                    $this->assertSame(43, $backupEnvelope['0']['id']);
                    $this->assertSame(
                        '3.1.2',
                        $backupEnvelope['version']
                    );
                }
            );
        }

        public function test_json_goldens_cover_late_preimage_barriers(): void
        {
            FormUpdateOwnedFixture::run(
                'late-preimage',
                function (FormUpdateOwnedFixture $fixture): void {
                    $cases = [
                        'preimage-readback' => [
                            'backup' => $fixture->path('readback.json'),
                            'seams' => [
                                'read_back' => static function (): string {
                                    return "mismatch\n";
                                },
                            ],
                        ],
                        'preimage-validation' => [
                            'backup' => $fixture->path('validation.json'),
                            'seams' => [
                                'get_form' => function (): array {
                                    $destination = $this->validDestination();
                                    array_pop($destination['fields']);
                                    return $destination;
                                },
                            ],
                        ],
                    ];
                    foreach ($cases as $stage => $case) {
                        $result = $this->invokeConfigured(
                            $this->configuredUpdater(
                                $this->validEnvelope(),
                                $case['seams']
                            ),
                            [
                                'from' => '/owned/form.json',
                                'backup-to' => $case['backup'],
                                'format' => 'json',
                            ]
                        );
                        $fixture->recordCreatedFile($case['backup']);

                        $this->assertSame(
                            '{"stage":"' . $stage . '","form_id":43,'
                                . '"source":"environment-default",'
                                . '"payload_form_id":210,'
                                . '"payload_version":"3.1.2",'
                                . '"field_count":123,"backup_path":null,'
                                . '"dry_run":false,"result":"refused"}'
                                . "\n",
                            $result['stdout'],
                            $stage
                        );
                        $this->assertSame('', $result['stderr'], $stage);
                        $this->assertSame(4, $result['status'], $stage);
                    }

                    $logicalPath = "/frozen/private \"caf\u{00e9}\"\n.json";
                    $physicalPath = $fixture->path(
                        'frozen-escaped-path.json'
                    );
                    $mapped = $this->invokeConfigured(
                        $this->configuredUpdater(
                            $this->validEnvelope(),
                            [
                                'create_exclusive' => static function (
                                    string $path
                                ) use (
                                    $logicalPath,
                                    $physicalPath
                                ) {
                                    if ($path !== $logicalPath) {
                                        return false;
                                    }
                                    return fopen($physicalPath, 'xb');
                                },
                                'read_back' => static function (
                                    string $path
                                ) use (
                                    $logicalPath,
                                    $physicalPath
                                ): string {
                                    if ($path !== $logicalPath) {
                                        return '';
                                    }
                                    return file_get_contents($physicalPath);
                                },
                                'update_form' => static function (): bool {
                                    return false;
                                },
                            ]
                        ),
                        [
                            'from' => '/owned/form.json',
                            'backup-to' => $logicalPath,
                            'format' => 'json',
                        ]
                    );
                    $fixture->recordCreatedFile($physicalPath);
                    $this->assertSame(
                        '{"stage":"vendor-update","form_id":43,'
                            . '"source":"environment-default",'
                            . '"payload_form_id":210,'
                            . '"payload_version":"3.1.2",'
                            . '"field_count":123,'
                            . '"backup_path":"/frozen/private '
                            . '\\"caf\\u00e9\\"\\n.json",'
                            . '"dry_run":false,"result":"failed"}'
                            . "\n",
                        $mapped['stdout']
                    );
                    $this->assertSame('', $mapped['stderr']);
                    $this->assertSame(5, $mapped['status']);
                }
            );
        }

        public function test_handler_metadata_frontiers_are_exact(): void
        {
            $validEnvelope = $this->validEnvelope();
            $formBytes = json_encode(
                $validEnvelope['0'],
                JSON_UNESCAPED_SLASHES
            );
            $missingId = $validEnvelope;
            unset($missingId['0']['id']);
            $invalidId = $this->validEnvelope();
            $invalidId['0']['id'] = 0;
            $cases = [
                'payload-path' => [
                    'bytes' => json_encode(
                        $validEnvelope,
                        JSON_UNESCAPED_SLASHES
                    ),
                    'resolve' => null,
                    'destination' => $this->validDestination(),
                    'expected' => [null, null, null],
                    'status' => 3,
                    'result' => 'refused',
                ],
                'payload-json' => [
                    'bytes' => '{',
                    'resolve' => '/owned/form.json',
                    'destination' => $this->validDestination(),
                    'expected' => [null, null, null],
                    'status' => 3,
                    'result' => 'refused',
                ],
                'payload-envelope' => [
                    'bytes' => '{"0":' . $formBytes . '}',
                    'resolve' => '/owned/form.json',
                    'destination' => $this->validDestination(),
                    'expected' => [210, null, 123],
                    'status' => 3,
                    'result' => 'refused',
                ],
                'payload-fields' => [
                    'bytes' => '{"0":{"id":210,"fields":{}},'
                        . '"version":"3.1.2"}',
                    'resolve' => '/owned/form.json',
                    'destination' => $this->validDestination(),
                    'expected' => [210, '3.1.2', null],
                    'status' => 3,
                    'result' => 'refused',
                ],
                'payload-structure' => [
                    'bytes' => FormUpdateData::groupExportBytes(),
                    'resolve' => '/owned/form.json',
                    'destination' => $this->validDestination(),
                    'expected' => [209, '3.1.2', 230],
                    'status' => 3,
                    'result' => 'refused',
                ],
                'destination-state' => [
                    'bytes' => json_encode(
                        $validEnvelope,
                        JSON_UNESCAPED_SLASHES
                    ),
                    'resolve' => '/owned/form.json',
                    'destination' => false,
                    'expected' => [210, '3.1.2', 123],
                    'status' => 4,
                    'result' => 'refused',
                ],
                'complete-missing-embedded-id' => [
                    'bytes' => json_encode(
                        $missingId,
                        JSON_UNESCAPED_SLASHES
                    ),
                    'resolve' => '/owned/form.json',
                    'destination' => $this->validDestination(),
                    'expected' => [null, '3.1.2', 123],
                    'status' => 0,
                    'result' => 'validated',
                    'stage' => 'complete',
                ],
                'complete-invalid-embedded-id' => [
                    'bytes' => json_encode(
                        $invalidId,
                        JSON_UNESCAPED_SLASHES
                    ),
                    'resolve' => '/owned/form.json',
                    'destination' => $this->validDestination(),
                    'expected' => [null, '3.1.2', 123],
                    'status' => 0,
                    'result' => 'validated',
                    'stage' => 'complete',
                ],
            ];
            foreach ($cases as $name => $case) {
                $stage = $case['stage'] ?? $name;
                $result = $this->invokeConfigured(
                    new PrivateLessonFormUpdater(
                        new FormUpdateCommandSession(),
                        FormUpdateData::privateMetadata(),
                        [
                            'resolve_local_regular' =>
                                static function () use ($case): ?string {
                                    return $case['resolve'];
                                },
                            'read_file' => static function () use (
                                $case
                            ): string {
                                return $case['bytes'];
                            },
                            'get_form' => static function () use ($case) {
                                return $case['destination'];
                            },
                        ]
                    ),
                    [
                        'from' => '/owned/form.json',
                        'dry-run' => true,
                        'format' => 'json',
                    ]
                );
                $expected = $case['expected'];
                $this->assertSame(
                    '{"stage":"' . $stage . '","form_id":43,'
                        . '"source":"environment-default",'
                        . '"payload_form_id":'
                        . json_encode($expected[0]) . ','
                        . '"payload_version":'
                        . json_encode($expected[1]) . ',"field_count":'
                        . json_encode($expected[2])
                        . ',"backup_path":null,"dry_run":true,'
                        . '"result":"' . $case['result'] . '"}' . "\n",
                    $result['stdout'],
                    $name
                );
                $this->assertSame('', $result['stderr'], $name);
                $this->assertSame(
                    $case['status'],
                    $result['status'],
                    $name
                );
            }
        }

        public function test_human_failure_stage_catalog_is_exact(): void
        {
            FormUpdateOwnedFixture::run(
                'human-catalog',
                function (FormUpdateOwnedFixture $fixture): void {
                    $collision = $fixture->write(
                        'collision.json',
                        'sentinel'
                    );
                    $cases = [
                        'payload-path' => [
                            new PrivateLessonFormUpdater(
                                new FormUpdateCommandSession(),
                                FormUpdateData::privateMetadata(),
                                [
                                    'resolve_local_regular' =>
                                        static function (): ?string {
                                            return null;
                                        },
                                ]
                            ),
                            null,
                            3,
                            'payload_form_id=null payload_version=null '
                                . 'field_count=null',
                            'payload path is not a readable local regular '
                                . 'file.',
                        ],
                        'payload-json' => [
                            new PrivateLessonFormUpdater(
                                new FormUpdateCommandSession(),
                                FormUpdateData::privateMetadata(),
                                [
                                    'resolve_local_regular' =>
                                        static function (): ?string {
                                            return '/owned/form.json';
                                        },
                                    'read_file' => static function (): string {
                                        return '{';
                                    },
                                ]
                            ),
                            null,
                            3,
                            'payload_form_id=null payload_version=null '
                                . 'field_count=null',
                            'payload is not valid JSON.',
                        ],
                        'payload-envelope' => [
                            new PrivateLessonFormUpdater(
                                new FormUpdateCommandSession(),
                                FormUpdateData::privateMetadata(),
                                [
                                    'resolve_local_regular' =>
                                        static function (): ?string {
                                            return '/owned/form.json';
                                        },
                                    'read_file' => function (): string {
                                        $envelope = $this->validEnvelope();
                                        return '{"0":'
                                            . json_encode(
                                                $envelope['0'],
                                                JSON_UNESCAPED_SLASHES
                                            )
                                            . '}';
                                    },
                                ]
                            ),
                            null,
                            3,
                            'payload_form_id=210 payload_version=null '
                                . 'field_count=123',
                            'payload is not a single Gravity Forms export '
                                . 'envelope.',
                        ],
                        'payload-fields' => [
                            new PrivateLessonFormUpdater(
                                new FormUpdateCommandSession(),
                                FormUpdateData::privateMetadata(),
                                [
                                    'resolve_local_regular' =>
                                        static function (): ?string {
                                            return '/owned/form.json';
                                        },
                                    'read_file' => static function (): string {
                                        return '{"0":{"id":210,"fields":{}},'
                                            . '"version":"3.1.2"}';
                                    },
                                ]
                            ),
                            null,
                            3,
                            'payload_form_id=210 '
                                . 'payload_version="3.1.2" field_count=null',
                            'payload fields are invalid or ambiguous.',
                        ],
                        'payload-structure' => [
                            new PrivateLessonFormUpdater(
                                new FormUpdateCommandSession(),
                                FormUpdateData::privateMetadata(),
                                [
                                    'resolve_local_regular' =>
                                        static function (): ?string {
                                            return '/owned/form.json';
                                        },
                                    'read_file' => static function (): string {
                                        return FormUpdateData::groupExportBytes();
                                    },
                                ]
                            ),
                            null,
                            3,
                            'payload_form_id=209 '
                                . 'payload_version="3.1.2" field_count=230',
                            'payload is structurally incompatible with '
                                . 'Private Lesson.',
                        ],
                        'destination-state' => [
                            $this->configuredUpdater(
                                $this->validEnvelope(),
                                [
                                    'get_form' => static function () {
                                        return false;
                                    },
                                ]
                            ),
                            null,
                            4,
                            'payload_form_id=210 '
                                . 'payload_version="3.1.2" field_count=123',
                            'resolved destination form is missing or trashed.',
                        ],
                        'preimage-create' => [
                            $this->configuredUpdater($this->validEnvelope()),
                            $collision,
                            4,
                            'payload_form_id=210 '
                                . 'payload_version="3.1.2" field_count=123',
                            'pre-image path already exists or cannot be '
                                . 'created exclusively.',
                        ],
                        'preimage-readback' => [
                            $this->configuredUpdater(
                                $this->validEnvelope(),
                                [
                                    'read_back' => static function (): string {
                                        return "mismatch\n";
                                    },
                                ]
                            ),
                            $fixture->path('readback.json'),
                            4,
                            'payload_form_id=210 '
                                . 'payload_version="3.1.2" field_count=123',
                            'pre-image read-back did not match the written '
                                . 'bytes.',
                        ],
                        'preimage-write' => [
                            $this->configuredUpdater(
                                $this->validEnvelope(),
                                [
                                    'write_all' => static function (): bool {
                                        return false;
                                    },
                                ]
                            ),
                            null,
                            4,
                            'payload_form_id=210 '
                                . 'payload_version="3.1.2" field_count=123',
                            'pre-image could not be written, flushed, and '
                                . 'closed completely.',
                        ],
                        'preimage-validation' => [
                            $this->configuredUpdater(
                                $this->validEnvelope(),
                                [
                                    'get_form' => function (): array {
                                        $destination =
                                            $this->validDestination();
                                        array_pop($destination['fields']);
                                        return $destination;
                                    },
                                ]
                            ),
                            null,
                            4,
                            'payload_form_id=210 '
                                . 'payload_version="3.1.2" field_count=123',
                            'pre-image failed envelope or structural '
                                . 'validation.',
                        ],
                    ];
                    foreach ($cases as $stage => $case) {
                        foreach (['omitted', 'explicit'] as $formatMode) {
                            $backup = $case[1] === $collision
                                ? $collision
                                : $fixture->path(
                                    $stage . '-' . $formatMode . '.json'
                                );
                            $arguments = [
                                'from' => '/owned/form.json',
                                'backup-to' => $backup,
                            ];
                            if ($formatMode === 'explicit') {
                                $arguments['format'] = 'human';
                            }
                            $result = $this->invokeConfigured(
                                $case[0],
                                $arguments
                            );
                            if ($backup !== $collision && is_file($backup)) {
                                $fixture->recordCreatedFile($backup);
                            }
                            $label = $stage . '-' . $formatMode;
                            $this->assertSame('', $result['stdout'], $label);
                            $this->assertSame(
                                $case[2],
                                $result['status'],
                                $label
                            );
                            $this->assertSame(
                                'Error: stage=' . $stage
                                    . ' result=refused form_id=43 '
                                    . 'source="environment-default" '
                                    . $case[3]
                                    . ' backup_path=null dry_run=false '
                                    . 'diagnostic=' . json_encode($case[4])
                                    . "\n",
                                $result['stderr'],
                                $label
                            );
                        }
                    }
                }
            );
        }

        public function test_collision_sentinel_survives_refusal_and_cleanup(): void
        {
            FormUpdateOwnedFixture::run(
                'owner',
                function (FormUpdateOwnedFixture $owner): void {
                    $path = $owner->write(
                        "collision \"caf\u{00e9}\"\n.json",
                        'owned-sentinel'
                    );
                    $target = $owner->write(
                        'target.json',
                        'target-sentinel'
                    );
                    $digest = hash_file('sha256', $path);
                    $invocationRoot = null;
                    FormUpdateOwnedFixture::run(
                        'invocation',
                        function (
                            FormUpdateOwnedFixture $invocation
                        ) use (
                            $path,
                            $target,
                            &$invocationRoot
                        ): void {
                            $invocationRoot = $invocation->root();
                            $link = $invocation->symlink(
                                'borrowed-target-link',
                                $target
                            );
                            $result = $this->invokeConfigured(
                                $this->configuredUpdater(
                                    $this->validEnvelope()
                                ),
                                [
                                    'from' => '/owned/form.json',
                                    'backup-to' => $path,
                                    'format' => 'json',
                                ]
                            );

                            $this->assertSame(4, $result['status']);
                            $this->assertStringContainsString(
                                '"stage":"preimage-create"',
                                $result['stdout']
                            );
                            $this->assertStringContainsString(
                                '"backup_path":null',
                                $result['stdout']
                            );
                            $this->assertTrue(is_link($link));
                        }
                    );

                    $this->assertDirectoryDoesNotExist($invocationRoot);
                    $this->assertFileExists($path);
                    $this->assertSame(
                        'owned-sentinel',
                        file_get_contents($path)
                    );
                    $this->assertSame($digest, hash_file('sha256', $path));
                    $this->assertFileExists($target);
                    $this->assertSame(
                        'target-sentinel',
                        file_get_contents($target)
                    );
                }
            );

            $primary = new \RuntimeException('synthetic primary failure');
            $cleanupRoot = null;
            try {
                FormUpdateOwnedFixture::run(
                    'cleanup-failure',
                    static function (
                        FormUpdateOwnedFixture $fixture
                    ) use ($primary, &$cleanupRoot): void {
                        $cleanupRoot = $fixture->root();
                        $fixture->write('owned.json', '{}');
                        $fixture->failCleanupWith(
                            'synthetic owned cleanup failure'
                        );
                        throw $primary;
                    }
                );
                $this->fail('Expected combined primary and cleanup failure.');
            } catch (\RuntimeException $combined) {
                $this->assertSame($primary, $combined->getPrevious());
                $this->assertStringContainsString(
                    'synthetic owned cleanup failure',
                    $combined->getMessage()
                );
            }
            $this->assertDirectoryDoesNotExist($cleanupRoot);
        }

        private function invoke(
            FormUpdateCommandSession $session,
            array $args,
            array $assocArgs
        ): array {
            $updater = new PrivateLessonFormUpdater($session, []);
            $command = new PrivateLessonFormUpdateCommand($updater);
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

        private function invokeConfigured(
            PrivateLessonFormUpdater $updater,
            array $assocArgs
        ): array {
            $command = new PrivateLessonFormUpdateCommand($updater);
            return $this->captureCommand($command, $assocArgs);
        }

        private function captureCommand(
            PrivateLessonFormUpdateCommand $command,
            array $assocArgs
        ): array {
            \WP_CLI::reset();
            $status = 0;
            try {
                $command([], $assocArgs);
            } catch (\PrivateFormIdHalt $halt) {
                $status = $halt->status;
            }
            return [
                'stdout' => \WP_CLI::$stdout,
                'stderr' => \WP_CLI::$stderr,
                'status' => $status,
            ];
        }

        private function validDestination(): array
        {
            $form = $this->validEnvelope()['0'];
            $form['id'] = 43;
            $form['is_active'] = true;
            $form['is_trash'] = false;
            return $form;
        }

        private function configuredUpdater(
            array $envelope,
            array $extraSeams = []
        ): PrivateLessonFormUpdater {
            $bytes = json_encode($envelope, JSON_UNESCAPED_SLASHES);
            $seams = [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => static function () use ($bytes): string {
                    return $bytes;
                },
                'get_form' => function (): array {
                    $form = $this->validEnvelope()['0'];
                    $form['id'] = 43;
                    $form['is_trash'] = false;
                    return $form;
                },
            ];
            foreach ($extraSeams as $name => $seam) {
                $seams[$name] = $seam;
            }
            return new PrivateLessonFormUpdater(
                new FormUpdateCommandSession(),
                require dirname(__DIR__, 2) . '/build/form/fields_meta.php',
                $seams
            );
        }

        private function validEnvelope(): array
        {
            $fields = [];
            $metadata = require dirname(__DIR__, 2)
                . '/build/form/fields_meta.php';
            foreach ($metadata as $definition) {
                $fields[] = [
                    'id' => $definition['field_id'],
                    'type' => $definition['type'],
                    'label' => 'Synthetic field',
                ];
            }
            return [
                '0' => [
                    'id' => 210,
                    'title' => 'Synthetic Private Lesson',
                    'fields' => $fields,
                ],
                'version' => '3.1.2',
            ];
        }
    }
}
