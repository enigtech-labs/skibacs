<?php

namespace Tests\Unit;

use Tests\Fixtures\FormIdCommand\FormUpdateOwnedFixture;

require_once dirname(__DIR__)
    . '/Fixtures/FormIdCommand/form-update-support.php';

final class FormUpdateCommandRegistrationTest extends TestCase
{
    /**
     * @dataProvider nonCliProvider
     */
    public function test_non_cli_context_does_not_load_update_command(
        string $mode
    ): void {
        $result = $this->runCompositionRoot($mode);

        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertArrayHasKey(
            'update_class_declared',
            $result['payload']
        );
        $this->assertFalse($result['payload']['update_class_declared']);
        $this->assertFalse($result['payload']['updater_class_declared']);
        $this->assertSame([], $result['payload']['commands']);
        $this->assertNotContains(
            $this->updateCliFilePath(),
            $result['payload']['included_files']
        );
        $this->assertNull($result['payload']['uncaught']);
        $this->assertSame(1, $result['payload']['lifecycle_calls']);
        $this->assertSame(0, $result['payload']['routes']);
        $this->assertSame(0, $result['payload']['gf_get_calls']);
        $this->assertSame(0, $result['payload']['gf_update_calls']);
        $this->assertSame(1, $result['payload']['session_source_reads']);
    }

    public function nonCliProvider(): array
    {
        return [
            'undefined' => ['undefined'],
            'false' => ['false'],
        ];
    }

    public function test_cli_context_registers_both_exact_leaves_once(): void
    {
        $result = $this->runCompositionRoot('true');

        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertTrue($result['payload']['update_class_declared']);
        $this->assertTrue($result['payload']['updater_class_declared']);
        $this->assertContains(
            $this->updateCliFilePath(),
            $result['payload']['included_files']
        );
        $this->assertSame([
            [
                'name' => 'private-lesson form-id',
                'handler' => 'skibacs\\coaching\\PrivateLessonFormIdCommand',
                'args' => [
                    'shortdesc' => 'Report the effective Private Lesson form ID.',
                ],
            ],
            [
                'name' => 'private-lesson form-update',
                'handler' => 'skibacs\\coaching\\PrivateLessonFormUpdateCommand',
                'args' => [
                    'shortdesc' => 'Validate and update the Private Lesson form.',
                ],
            ],
        ], $result['payload']['commands']);
        $this->assertSame(0, $result['payload']['routes']);
        $this->assertSame(1, $result['payload']['lifecycle_calls']);
        $this->assertSame(0, $result['payload']['gf_get_calls']);
        $this->assertSame(0, $result['payload']['gf_update_calls']);
        $this->assertSame(1, $result['payload']['session_source_reads']);
        $this->assertNull($result['payload']['uncaught']);
    }

    public function test_update_surface_is_two_classes_in_one_cli_file(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/include/cli-form-update.php'
        );

        $this->assertIsString($source);
        $this->assertSame(
            2,
            preg_match_all('/^final class /m', $source)
        );
        $this->assertStringContainsString(
            'final class PrivateLessonFormUpdateCommand',
            $source
        );
        $this->assertStringContainsString(
            'final class PrivateLessonFormUpdater',
            $source
        );
        $this->assertStringNotContainsString('register_rest_route', $source);
        $this->assertStringNotContainsString('http://', $source);
        $this->assertStringNotContainsString('https://', $source);
    }

    public function test_actual_dispatcher_reaches_json_dry_run(): void
    {
        $payloadPath = realpath(
            dirname(__DIR__, 2) . '/build/form/private-lesson-autogen.json'
        );
        $payload = json_decode(file_get_contents($payloadPath), true);
        $result = $this->runProcess(
            [
                '/usr/local/bin/wp',
                '--path=' . dirname(__DIR__)
                    . '/Fixtures/FormIdCommand/wordpress',
                'private-lesson',
                'form-update',
                '--from=' . $payloadPath,
                '--dry-run',
                '--format=json',
            ],
            [
                'PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved',
                'XDEBUG_MODE' => 'develop',
            ]
        );

        $expected = '{"stage":"complete","form_id":41,'
            . '"source":"saved-option","payload_form_id":'
            . $payload['0']['id'] . ',"payload_version":"'
            . $payload['version'] . '","field_count":'
            . count($payload['0']['fields'])
            . ',"backup_path":null,"dry_run":true,'
            . '"result":"validated"}' . "\n";
        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame($expected, $result['stdout']);

        $repeat = $this->runProcess(
            [
                '/usr/local/bin/wp',
                '--path=' . dirname(__DIR__)
                    . '/Fixtures/FormIdCommand/wordpress',
                'private-lesson',
                'form-update',
                '--from=' . $payloadPath,
                '--dry-run',
                '--format=json',
            ],
            [
                'PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved',
                'XDEBUG_MODE' => 'develop',
            ]
        );
        $this->assertSame($result, $repeat);
    }

    public function test_actual_dispatcher_mutates_once_with_observation(): void
    {
        $fixture = FormUpdateOwnedFixture::create('dispatcher');
        $payloadPath = realpath(
            dirname(__DIR__, 2) . '/build/form/private-lesson-autogen.json'
        );
        $backup = $fixture->path('backup.json');
        $observation = $fixture->path('observation.json');

        try {
            $result = $this->runProcess(
                [
                    '/usr/local/bin/wp',
                    '--path=' . dirname(__DIR__)
                        . '/Fixtures/FormIdCommand/wordpress',
                    'private-lesson',
                    'form-update',
                    '--from=' . $payloadPath,
                    '--backup-to=' . $backup,
                    '--format=json',
                ],
                [
                    'PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved',
                    'PRIVATE_FORM_ID_OBSERVATION_PATH' => $observation,
                    'XDEBUG_MODE' => 'develop',
                ]
            );
            $fixture->recordCreatedFile($backup);
            $fixture->recordCreatedFile($observation);
            $observed = json_decode(file_get_contents($observation), true);

            $this->assertSame(0, $result['exit']);
            $this->assertSame('', $result['stderr']);
            $payload = json_decode(file_get_contents($payloadPath), true);
            $this->assertSame(
                '{"stage":"complete","form_id":41,'
                    . '"source":"saved-option","payload_form_id":'
                    . $payload['0']['id'] . ',"payload_version":"'
                    . $payload['version'] . '","field_count":'
                    . count($payload['0']['fields'])
                    . ',"backup_path":'
                    . json_encode($backup, JSON_UNESCAPED_SLASHES)
                    . ',"dry_run":false,"result":"updated"}' . "\n",
                $result['stdout']
            );
            $this->assertSame([41], $observed['gf_get_calls']);
            $this->assertSame(
                [['form_id' => 41, 'payload_id' => 210]],
                $observed['gf_update_calls']
            );
            $this->assertSame(41, $observed['stored_form_id']);
            $this->assertSame(1, $observed['resolution_accessor_calls']);
            $this->assertSame(PHP_VERSION, $observed['php_version']);
            $this->assertSame(
                hash_file(
                    'sha256',
                    dirname(__DIR__, 2) . '/private-lesson-registration.php'
                ),
                $observed['source_hashes']['registration']
            );
            $this->assertSame(
                hash_file(
                    'sha256',
                    dirname(__DIR__, 2) . '/include/cli-form-update.php'
                ),
                $observed['source_hashes']['form_update']
            );
        } finally {
            $fixture->cleanup();
        }
    }

    public function test_records_actual_wp_cli_version(): void
    {
        $result = $this->runProcess(['/usr/local/bin/wp', '--version']);

        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame("WP-CLI 2.12.0\n", $result['stdout']);
    }

    public function test_actual_dispatcher_failure_matrix(): void
    {
        $fixture = FormUpdateOwnedFixture::create('failures');
        $validPayload = realpath(
            dirname(__DIR__, 2) . '/build/form/private-lesson-autogen.json'
        );
        $invalidPayload = $fixture->write('invalid.json', '{');
        $collision = $fixture->write('collision.json', 'sentinel');
        $vendorBackup = $fixture->path('vendor-failure.json');
        $isolatedRoot = $fixture->directory('isolated-plugin');
        mkdir($isolatedRoot . '/build', 0700);
        $fixture->recordCreatedDirectory($isolatedRoot . '/build');
        mkdir($isolatedRoot . '/build/env', 0700);
        $fixture->recordCreatedDirectory($isolatedRoot . '/build/env');
        $fixture->writeRelative(
            'isolated-plugin/build/env/config.php',
            '<?php $config = require '
                . var_export(
                    dirname(__DIR__, 2) . '/build/env/config.php',
                    true
                )
                . '; $config["private-lesson-registration"]'
                . '["default_form_id"] = 0; return $config;'
        );
        $fixture->symlinkRelative(
            'isolated-plugin/build/scoped',
            dirname(__DIR__, 2) . '/build/scoped'
        );
        $fixture->symlinkRelative(
            'isolated-plugin/build/form',
            dirname(__DIR__, 2) . '/build/form'
        );
        $fixture->symlinkRelative(
            'isolated-plugin/include',
            dirname(__DIR__, 2) . '/include'
        );
        $wpPath = '--path=' . dirname(__DIR__)
            . '/Fixtures/FormIdCommand/wordpress';
        $cases = [
            'syntax' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    'extra',
                    '--from=' . $validPayload,
                    '--dry-run',
                ],
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved'],
                2,
                '',
                "Error: [stage=usage] invalid usage; expected: "
                    . "wp private-lesson form-update --from=<path> "
                    . "[--backup-to=<path>] [--dry-run] "
                    . "[--format=human|json]\n",
            ],
            'unsupported format' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $validPayload,
                    '--backup-to=' . $fixture->path('unused.json'),
                    '--format=yaml',
                ],
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved'],
                2,
                '',
                "Error: [stage=usage] unsupported format \"yaml\"; "
                    . "supported formats: human, json\n",
            ],
            'missing before unsupported' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $validPayload,
                    '--format=yaml',
                ],
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved'],
                2,
                '',
                "Error: [stage=usage] invalid usage; expected: "
                    . "wp private-lesson form-update --from=<path> "
                    . "[--backup-to=<path>] [--dry-run] "
                    . "[--format=human|json]\n",
            ],
            'unresolved' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $validPayload,
                    '--dry-run',
                    '--format=json',
                ],
                [
                    'PRIVATE_FORM_ID_DISPATCH_MODE' => 'unresolved',
                    'PRIVATE_FORM_ID_ISOLATED_PLUGIN_DIR' => $isolatedRoot,
                ],
                1,
                '{"stage":"destination-resolution","form_id":null,'
                    . '"source":null,"payload_form_id":null,'
                    . '"payload_version":null,"field_count":null,'
                    . '"backup_path":null,"dry_run":true,'
                    . '"result":"refused"}' . "\n",
                '',
            ],
            'invalid payload' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $invalidPayload,
                    '--dry-run',
                    '--format=json',
                ],
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved'],
                3,
                '{"stage":"payload-json","form_id":41,'
                    . '"source":"saved-option","payload_form_id":null,'
                    . '"payload_version":null,"field_count":null,'
                    . '"backup_path":null,"dry_run":true,'
                    . '"result":"refused"}' . "\n",
                '',
            ],
            'absent destination' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $validPayload,
                    '--dry-run',
                    '--format=json',
                ],
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'missing'],
                4,
                '{"stage":"destination-state","form_id":41,'
                    . '"source":"saved-option","payload_form_id":210,'
                    . '"payload_version":"3.1.2","field_count":123,'
                    . '"backup_path":null,"dry_run":true,'
                    . '"result":"refused"}' . "\n",
                '',
            ],
            'backup collision' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $validPayload,
                    '--backup-to=' . $collision,
                    '--format=json',
                ],
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved'],
                4,
                '{"stage":"preimage-create","form_id":41,'
                    . '"source":"saved-option","payload_form_id":210,'
                    . '"payload_version":"3.1.2","field_count":123,'
                    . '"backup_path":null,"dry_run":false,'
                    . '"result":"refused"}' . "\n",
                '',
            ],
            'vendor failure' => [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $validPayload,
                    '--backup-to=' . $vendorBackup,
                    '--format=json',
                ],
                [
                    'PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved',
                    'PRIVATE_FORM_UPDATE_VENDOR_MODE' => 'false',
                ],
                5,
                '{"stage":"vendor-update","form_id":41,'
                    . '"source":"saved-option","payload_form_id":210,'
                    . '"payload_version":"3.1.2","field_count":123,'
                    . '"backup_path":'
                    . json_encode($vendorBackup, JSON_UNESCAPED_SLASHES)
                    . ',"dry_run":false,"result":"failed"}' . "\n",
                '',
            ],
        ];
        foreach ([
            'unknown option' => [
                '--from=' . $validPayload,
                '--unknown=value',
            ],
            'absent from' => ['--dry-run'],
            'valueless from' => ['--from', '--dry-run'],
            'valueless backup' => [
                '--from=' . $validPayload,
                '--backup-to',
            ],
            'valueless format' => [
                '--from=' . $validPayload,
                '--format',
            ],
            'valued dry-run' => [
                '--from=' . $validPayload,
                '--dry-run=true',
            ],
            'unparseable plus missing' => [
                '--backup-to',
            ],
            'unparseable plus unsupported' => [
                '--from=' . $validPayload,
                '--backup-to',
                '--format=yaml',
            ],
            'unknown plus unsupported' => [
                '--from=' . $validPayload,
                '--backup-to=' . $fixture->path('pair-unused.json'),
                '--unknown=value',
                '--format=yaml',
            ],
        ] as $name => $arguments) {
            $cases[$name] = [
                array_merge(
                    [
                        '/usr/local/bin/wp',
                        $wpPath,
                        'private-lesson',
                        'form-update',
                    ],
                    $arguments
                ),
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved'],
                2,
                '',
                "Error: [stage=usage] invalid usage; expected: "
                    . "wp private-lesson form-update --from=<path> "
                    . "[--backup-to=<path>] [--dry-run] "
                    . "[--format=human|json]\n",
            ];
        }
        foreach ([
            'quoted' => 'a"b',
            'backslash' => 'a\\b',
            'newline' => "a\nb",
            'non-ASCII' => "caf\u{00e9}",
        ] as $label => $token) {
            $unusedBackup = $fixture->path(
                'escaped-' . preg_replace('/[^A-Za-z-]/', '-', $label)
                    . '.json'
            );
            $cases['escaped ' . $label] = [
                [
                    '/usr/local/bin/wp',
                    $wpPath,
                    'private-lesson',
                    'form-update',
                    '--from=' . $validPayload,
                    '--backup-to=' . $unusedBackup,
                    '--dry-run',
                    '--format=' . $token,
                ],
                ['PRIVATE_FORM_ID_DISPATCH_MODE' => 'resolved'],
                2,
                '',
                'Error: [stage=usage] unsupported format '
                    . json_encode($token)
                    . "; supported formats: human, json\n",
            ];
        }

        try {
            $caseIndex = 0;
            foreach ($cases as $name => $case) {
                $observation = $fixture->path(
                    'failure-observation-' . $caseIndex . '.json'
                );
                $result = $this->runProcess(
                    $case[0],
                    $case[1] + [
                        'PRIVATE_FORM_ID_OBSERVATION_PATH' => $observation,
                        'XDEBUG_MODE' => 'develop',
                    ]
                );
                $fixture->recordCreatedFile($observation);
                if (is_file($vendorBackup)) {
                    $fixture->recordCreatedFile($vendorBackup);
                }
                $observed = json_decode(
                    file_get_contents($observation),
                    true
                );
                $this->assertIsArray($observed, $name);
                $this->assertSame($case[2], $result['exit'], $name);
                $this->assertSame($case[3], $result['stdout'], $name);
                $this->assertSame($case[4], $result['stderr'], $name);
                $isSyntax = !in_array($name, [
                    'unresolved',
                    'invalid payload',
                    'absent destination',
                    'backup collision',
                    'vendor failure',
                ], true);
                $this->assertSame(
                    $isSyntax ? 0 : 1,
                    $observed['resolution_accessor_calls'],
                    $name
                );
                $expectsGet = in_array(
                    $name,
                    [
                        'absent destination',
                        'backup collision',
                        'vendor failure',
                    ],
                    true
                );
                $this->assertSame(
                    $expectsGet ? [41] : [],
                    $observed['gf_get_calls'],
                    $name
                );
                $this->assertSame(
                    $name === 'vendor failure'
                        ? [['form_id' => 41, 'payload_id' => 210]]
                        : [],
                    $observed['gf_update_calls'],
                    $name
                );
                $this->assertSame(
                    hash_file(
                        'sha256',
                        dirname(__DIR__, 2)
                            . '/private-lesson-registration.php'
                    ),
                    $observed['source_hashes']['registration'],
                    $name
                );
                $this->assertSame(
                    hash_file(
                        'sha256',
                        dirname(__DIR__, 2)
                            . '/include/cli-form-update.php'
                    ),
                    $observed['source_hashes']['form_update'],
                    $name
                );
                ++$caseIndex;
            }
            $this->assertSame('sentinel', file_get_contents($collision));
        } finally {
            $fixture->cleanup();
        }
    }

    private function runCompositionRoot(string $mode): array
    {
        $fixture = dirname(__DIR__)
            . '/Fixtures/FormIdCommand/composition-root.php';
        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open(
            [PHP_BINARY, $fixture, $mode],
            $descriptor,
            $pipes,
            dirname(__DIR__, 2)
        );
        if (!is_resource($process)) {
            $this->fail('Unable to start composition-root fixture.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $payload = json_decode($stdout, true);
        $this->assertIsArray($payload, $stdout);
        return [
            'exit' => $exit,
            'stderr' => $stderr,
            'payload' => $payload,
        ];
    }

    private function updateCliFilePath(): string
    {
        return realpath(
            dirname(__DIR__, 2) . '/include/cli-form-update.php'
        );
    }

    private function runProcess(
        array $command,
        array $extraEnvironment = []
    ): array {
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
            $this->fail('Unable to start dispatcher process.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        return [
            'stdout' => $stdout,
            'stderr' => $stderr,
            'exit' => proc_close($process),
        ];
    }
}
