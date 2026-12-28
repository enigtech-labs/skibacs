<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use skibacs\coaching\PrivateLessonFormUpdateCommand;
use skibacs\coaching\PrivateLessonFormUpdater;
use skibacs\coaching\RegistrationSession;
use Tests\Fixtures\FormIdCommand\FormUpdateData;
use Tests\Fixtures\FormIdCommand\FormUpdateOwnedFixture;

require_once dirname(__DIR__, 2) . '/include/cli-form-update.php';
require_once dirname(__DIR__)
    . '/Fixtures/FormIdCommand/wp-cli-shim.php';
require_once dirname(__DIR__)
    . '/Fixtures/FormIdCommand/form-update-data.php';
require_once dirname(__DIR__)
    . '/Fixtures/FormIdCommand/form-update-support.php';

final class FormUpdateIntegrationSession extends RegistrationSession
{
    public function get_form_id_resolution(): array
    {
        return [
            'form_id' => 43,
            'source' => 'saved-option',
        ];
    }
}

final class CachingFormUpdateIntegrationSession extends RegistrationSession
{
    public $calls = 0;

    public function get_form_id_resolution(): array
    {
        ++$this->calls;
        return parent::get_form_id_resolution();
    }
}

final class ConfigurableFormUpdateIntegrationSession extends RegistrationSession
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

final class FormUpdateCommandIntegrationTest extends TestCase
{
    /** @var FormUpdateOwnedFixture[] */
    private $fixtures = [];

    protected function setUp(): void
    {
        parent::setUp();
        \GFAPI::reset();
    }

    protected function tearDown(): void
    {
        $errors = [];
        while ($this->fixtures !== []) {
            try {
                array_pop($this->fixtures)->cleanup();
            } catch (\Throwable $failure) {
                $errors[] = $failure->getMessage();
            }
        }
        try {
            if ($errors !== []) {
                throw new \RuntimeException(implode('; ', $errors));
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_substituted_wordpress_dry_run_is_read_only(): void
    {
        $payload = $this->writePayload();
        \GFAPI::$forms_by_id[43] = $this->destinationForm();
        $updater = $this->updater();

        $outcome = $updater->run($payload, null, true);

        $this->assertSame('complete', $outcome['stage']);
        $this->assertSame('validated', $outcome['result']);
        $this->assertSame(43, $outcome['form_id']);
        $this->assertSame([43], \GFAPI::$get_form_calls);
        $this->assertSame([], \GFAPI::$write_calls);
    }

    public function test_dry_run_preserves_existing_backup_and_state(): void
    {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->write('existing-backup.json', 'sentinel');
        \GFAPI::$forms_by_id[43] = $this->destinationForm();
        \GFAPI::$forms_by_id[43]['is_active'] = false;
        $storedBefore = unserialize(serialize(\GFAPI::$forms_by_id));

        try {
            $outcome = $this->updater()->run($payload, $backup, true);

            $this->assertSame('complete', $outcome['stage']);
            $this->assertSame('validated', $outcome['result']);
            $this->assertNull($outcome['backup_path']);
            $this->assertSame('sentinel', file_get_contents($backup));
            $this->assertSame($storedBefore, \GFAPI::$forms_by_id);
            $this->assertSame([43], \GFAPI::$get_form_calls);
            $this->assertSame([], \GFAPI::$write_calls);
        } finally {
            $fixture->cleanup();
        }
    }

    public function test_substituted_wordpress_updates_once_after_backup(): void
    {
        $payload = $this->writePayload();
        $backup = $this->temporaryPath('backup.json');
        $destination = $this->destinationForm();
        \GFAPI::$forms_by_id[43] = $destination;
        $updater = $this->updater();

        $outcome = $updater->run($payload, $backup, false);

        $this->assertSame('complete', $outcome['stage']);
        $this->assertSame('updated', $outcome['result']);
        $this->assertSame($backup, $outcome['backup_path']);
        $this->assertSame([43], \GFAPI::$get_form_calls);
        $this->assertCount(1, \GFAPI::$write_calls);
        $this->assertSame(
            'update_form',
            \GFAPI::$write_calls[0]['method']
        );
        $this->assertSame(43, \GFAPI::$write_calls[0]['args'][1]);
        $this->assertSame(210, \GFAPI::$write_calls[0]['args'][0]['id']);
        $this->assertSame(43, \GFAPI::$forms_by_id[43]['id']);
        $this->assertSame(
            json_encode(
                [
                    '0' => $destination,
                    'version' => '3.1.2',
                ],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            ) . "\n",
            file_get_contents($backup)
        );
    }

    public function test_vendor_callback_observes_verified_preimage(): void
    {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->path('backup.json');
        $frozenPreimage = json_decode(
            FormUpdateData::preimageABytes(),
            true
        );
        $this->assertIsArray($frozenPreimage);
        $destination = $frozenPreimage['0'];
        \GFAPI::$forms_by_id[43] = $destination;
        $observed = null;
        \GFAPI::$update_form_callback = static function (
            array $form,
            int $formId
        ) use ($backup, &$observed): bool {
            $observed = [
                'form_id' => $formId,
                'backup' => file_get_contents($backup),
                'form' => $form,
            ];
            return true;
        };

        try {
            $outcome = $this->updater()->run($payload, $backup, false);
            $fixture->recordCreatedFile($backup);

            $this->assertSame(0, $outcome['status']);
            $this->assertSame($backup, $outcome['backup_path']);
            $this->assertSame(43, $observed['form_id']);
            $this->assertSame(210, $observed['form']['id']);
            $this->assertSame(
                FormUpdateData::preimageABytes(),
                $observed['backup']
            );
            $this->assertCount(1, \GFAPI::$write_calls);
        } finally {
            $fixture->cleanup();
        }
    }

    /**
     * @dataProvider partialFailureProvider
     */
    public function test_partial_failure_is_not_corrected(
        string $mode
    ): void {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->path('backup.json');
        $original = $this->destinationForm();
        \GFAPI::$forms_by_id[43] = $original;
        \GFAPI::$forms_by_id[41] = ['id' => 41, 'title' => 'Unrelated'];
        \GFAPI::$next_entries = [[
            'id' => 'entry-sentinel',
            'form_id' => 43,
            'value' => 'preserve',
        ]];
        \GFAPI::$update_form_callback = static function () use ($mode) {
            \GFAPI::$forms_by_id[43] = [
                'id' => 43,
                'title' => 'Partial mutation',
            ];
            if ($mode === 'throw') {
                throw new \RuntimeException('Synthetic vendor failure.');
            }
            return new \WP_Error('synthetic', 'Synthetic vendor failure.');
        };

        try {
            $window = $this->runCalibratedWordPressWindow(
                function () use ($payload, $backup) {
                    return $this->updater()->run(
                        $payload,
                        $backup,
                        false
                    );
                }
            );
            $outcome = $window['result'];
            $fixture->recordCreatedFile($backup);
            $digest = hash_file('sha256', $backup);

            $this->assertSame('vendor-update', $outcome['stage']);
            $this->assertSame('failed', $outcome['result']);
            $this->assertSame(5, $outcome['status']);
            $this->assertSame($backup, $outcome['backup_path']);
            $this->assertSame('Partial mutation', \GFAPI::$forms_by_id[43]['title']);
            $this->assertSame('Unrelated', \GFAPI::$forms_by_id[41]['title']);
            $this->assertSame([], $window['write_queries']);
            $this->assertSame([], $window['option_hooks']);
            $this->assertSame([], $window['post_hooks']);
            $this->assertSame(
                $window['before']['preserved'],
                $window['after']['preserved']
            );
            $this->assertSame([43], $window['get_calls']);
            $this->assertCount(1, $window['write_calls']);
            $this->assertSame($digest, hash_file('sha256', $backup));
            $this->assertSame(
                json_encode(
                    ['0' => $original, 'version' => '3.1.2'],
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
                ) . "\n",
                file_get_contents($backup)
            );
        } finally {
            $fixture->cleanup();
        }
    }

    public function partialFailureProvider(): array
    {
        return [
            'WP_Error after mutation' => ['wp-error'],
            'throw after mutation' => ['throw'],
        ];
    }

    public function test_failed_first_same_path_preserves_first_state(): void
    {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->path('backup.json');
        $original = $this->destinationForm();
        \GFAPI::$forms_by_id[43] = $original;
        \GFAPI::$partial_update_form = [
            'id' => 43,
            'title' => 'Partial mutation',
        ];
        \GFAPI::$update_form_result = false;

        try {
            $first = $this->updater()->run($payload, $backup, false);
            $fixture->recordCreatedFile($backup);
            $digest = hash_file('sha256', $backup);
            $partial = unserialize(serialize(\GFAPI::$forms_by_id[43]));
            $second = $this->updater()->run($payload, $backup, false);

            $this->assertSame(5, $first['status']);
            $this->assertSame($backup, $first['backup_path']);
            $this->assertSame(4, $second['status']);
            $this->assertSame('preimage-create', $second['stage']);
            $this->assertNull($second['backup_path']);
            $this->assertSame($digest, hash_file('sha256', $backup));
            $this->assertSame($partial, \GFAPI::$forms_by_id[43]);
            $this->assertCount(1, \GFAPI::$write_calls);
        } finally {
            $fixture->cleanup();
        }
    }

    public function test_successful_first_repeat_refuses_without_mutation(): void
    {
        $fixture = FormUpdateOwnedFixture::create('integration');
            $payload = $fixture->write(
                'payload.json',
                json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
            );
            $backup = $fixture->path('backup.json');
            \GFAPI::$forms_by_id[43] = $this->destinationForm();

            try {
                $first = $this->updater()->run($payload, $backup, false);
                $fixture->recordCreatedFile($backup);
                $digest = hash_file('sha256', $backup);
                $afterFirst = unserialize(serialize(\GFAPI::$forms_by_id));
                $attempts = count(\GFAPI::$write_calls);
                $second = $this->updater()->run($payload, $backup, false);

                $this->assertSame(0, $first['status']);
                $this->assertSame('updated', $first['result']);
                $this->assertSame('preimage-create', $second['stage']);
                $this->assertSame(4, $second['status']);
                $this->assertSame('refused', $second['result']);
                $this->assertNull($second['backup_path']);
                $this->assertSame($digest, hash_file('sha256', $backup));
                $this->assertSame($afterFirst, \GFAPI::$forms_by_id);
                $this->assertSame($attempts, count(\GFAPI::$write_calls));
                $this->assertSame(1, $attempts);
            } finally {
                $fixture->cleanup();
        }
    }

    public function test_fresh_repeat_matches_independent_expected_form(): void
    {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $firstBackup = $fixture->path('first.json');
        $secondBackup = $fixture->path('second.json');
        \GFAPI::$forms_by_id[43] = $this->destinationForm();
        $expected = $this->payloadEnvelope()['0'];
        $expected['id'] = 43;

        try {
            $first = $this->updater()->run($payload, $firstBackup, false);
            $fixture->recordCreatedFile($firstBackup);
            $second = $this->updater()->run($payload, $secondBackup, false);
            $fixture->recordCreatedFile($secondBackup);

            $this->assertSame(0, $first['status']);
            $this->assertSame(0, $second['status']);
            $this->assertSame(
                FormUpdateData::canonicalForm($expected),
                FormUpdateData::canonicalForm(\GFAPI::$forms_by_id[43])
            );
            $this->assertCount(2, \GFAPI::$write_calls);

            $changed = \GFAPI::$forms_by_id[43];
            $changed['fields'] = array_reverse($changed['fields']);
            $this->assertNotSame(
                FormUpdateData::canonicalForm($expected),
                FormUpdateData::canonicalForm($changed)
            );
            $changed = \GFAPI::$forms_by_id[43];
            $changed['date_updated'] = 'transient';
            $this->assertSame(
                FormUpdateData::canonicalForm($expected),
                FormUpdateData::canonicalForm($changed)
            );
        } finally {
            $fixture->cleanup();
        }
    }

    public function test_restore_uses_fresh_preimage_and_can_fail_partially(): void
    {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backupA = $fixture->path('a-original.json');
        $backupC = $fixture->path('c-before-restore.json');
        $original = $this->destinationForm();
        $original['title'] = 'Original';
        \GFAPI::$forms_by_id[43] = $original;

        try {
            $updated = $this->updater()->run($payload, $backupA, false);
            $fixture->recordCreatedFile($backupA);
            $preRestore = unserialize(serialize(\GFAPI::$forms_by_id[43]));
            $restored = $this->updater()->run($backupA, $backupC, false);
            $fixture->recordCreatedFile($backupC);

            $this->assertSame(0, $updated['status']);
            $this->assertSame(0, $restored['status']);
            $this->assertSame(
                FormUpdateData::canonicalForm($original),
                FormUpdateData::canonicalForm(\GFAPI::$forms_by_id[43])
            );
            $this->assertSame(
                FormUpdateData::canonicalForm($preRestore),
                FormUpdateData::canonicalForm(
                    json_decode(file_get_contents($backupC), true)['0']
                )
            );

            $backupD = $fixture->path('d-before-failed-restore.json');
            \GFAPI::$forms_by_id[43] = $preRestore;
            \GFAPI::$partial_update_form = [
                'id' => 43,
                'title' => 'Partial restore',
            ];
            \GFAPI::$update_form_result = false;
            $failed = $this->updater()->run($backupA, $backupD, false);
            $fixture->recordCreatedFile($backupD);

            $this->assertSame(5, $failed['status']);
            $this->assertSame($backupD, $failed['backup_path']);
            $this->assertSame('Partial restore', \GFAPI::$forms_by_id[43]['title']);
            $this->assertSame(
                FormUpdateData::canonicalForm($preRestore),
                FormUpdateData::canonicalForm(
                    json_decode(file_get_contents($backupD), true)['0']
                )
            );
        } finally {
            $fixture->cleanup();
        }
    }

    public function test_partial_first_failure_then_explicit_restore(): void
    {
        $fixture = FormUpdateOwnedFixture::create('partial-first');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backupA = $fixture->path('a-original.json');
        $backupC = $fixture->path('c-partial.json');
        $original = $this->destinationForm();
        $original['title'] = 'Original A';
        $partial = $this->destinationForm();
        $partial['title'] = 'Partial B';
        \GFAPI::$forms_by_id[43] = $original;
        \GFAPI::$forms_by_id[41] = [
            'id' => 41,
            'title' => 'Unrelated sentinel',
        ];
        \GFAPI::$partial_update_form = $partial;
        \GFAPI::$update_form_result = false;

        try {
            $failed = $this->updater()->run($payload, $backupA, false);
            $fixture->recordCreatedFile($backupA);
            $digestA = hash_file('sha256', $backupA);
            $this->assertSame(5, $failed['status']);
            $this->assertSame('Partial B', \GFAPI::$forms_by_id[43]['title']);
            $this->assertCount(1, \GFAPI::$write_calls);

            \GFAPI::$partial_update_form = null;
            \GFAPI::$update_form_result = true;
            $restored = $this->updater()->run($backupA, $backupC, false);
            $fixture->recordCreatedFile($backupC);

            $this->assertSame(0, $restored['status']);
            $this->assertSame(
                FormUpdateData::canonicalForm($original),
                FormUpdateData::canonicalForm(\GFAPI::$forms_by_id[43])
            );
            $this->assertSame(
                FormUpdateData::canonicalForm($partial),
                FormUpdateData::canonicalForm(
                    json_decode(file_get_contents($backupC), true)['0']
                )
            );
            $this->assertSame($digestA, hash_file('sha256', $backupA));
            $this->assertCount(2, \GFAPI::$write_calls);
            $this->assertSame([43, 43], \GFAPI::$get_form_calls);
            $this->assertSame(
                'Unrelated sentinel',
                \GFAPI::$forms_by_id[41]['title']
            );
        } finally {
            $fixture->cleanup();
        }
    }

    /**
     * @dataProvider refusalStageProvider
     */
    public function test_refusals_attempt_no_writes(
        string $mode,
        string $expectedStage,
        int $expectedStatus
    ): void {
        $fixture = FormUpdateOwnedFixture::create('refusal');
        $payloadBytes = json_encode(
            $this->payloadEnvelope(),
            JSON_UNESCAPED_SLASHES
        );
        $destination = $this->destinationForm();
        $resolution = ['form_id' => 43, 'source' => 'saved-option'];
        $seams = [];
        $backup = $fixture->path('backup.json');

        if ($mode === 'resolution') {
            $resolution = ['form_id' => 0, 'source' => 'unresolved'];
        } elseif ($mode === 'path') {
            $seams['resolve_local_regular'] = static function (): ?string {
                return null;
            };
        } elseif ($mode === 'payload-structure') {
            $payloadBytes = FormUpdateData::groupExportBytes();
        } elseif ($mode === 'destination') {
            $destination = null;
        } elseif ($mode === 'trash') {
            $destination['is_trash'] = '1';
        } elseif ($mode === 'collision') {
            $fixture->write('backup.json', 'sentinel');
        } elseif ($mode === 'readback') {
            $seams['read_back'] = static function (): string {
                return "mismatch\n";
            };
        } elseif ($mode === 'validation') {
            array_pop($destination['fields']);
        } elseif ($mode === 'write') {
            $seams['write_all'] = static function (): bool {
                return false;
            };
        }

        $payload = $fixture->write('payload.json', $payloadBytes);
        if ($destination !== null) {
            \GFAPI::$forms_by_id[43] = $destination;
        }
        \GFAPI::$forms_by_id[41] = [
            'id' => 41,
            'title' => 'Unrelated refusal sentinel',
        ];
        \GFAPI::$next_entries = [[
            'id' => 'entry-refusal-sentinel',
            'form_id' => 43,
            'value' => 'preserve',
        ]];
        $storedBefore = unserialize(serialize(\GFAPI::$forms_by_id));
        $session = new ConfigurableFormUpdateIntegrationSession($resolution);
        $updater = new PrivateLessonFormUpdater(
            $session,
            FormUpdateData::privateMetadata(),
            $seams
        );

        try {
            $window = $this->runCalibratedWordPressWindow(
                static function () use (
                    $updater,
                    $payload,
                    $backup
                ) {
                    return $updater->run($payload, $backup, false);
                }
            );
            $outcome = $window['result'];
            if (is_file($backup) && $mode !== 'collision') {
                $fixture->recordCreatedFile($backup);
            }

            $this->assertSame($expectedStage, $outcome['stage']);
            $this->assertSame($expectedStatus, $outcome['status']);
            $this->assertSame(1, $session->calls);
            $this->assertSame([], $window['write_queries']);
            $this->assertSame([], $window['option_hooks']);
            $this->assertSame([], $window['post_hooks']);
            $this->assertSame(
                $window['before']['preserved'],
                $window['after']['preserved']
            );
            $this->assertSame([], $window['write_calls']);
            $this->assertNull($outcome['backup_path']);
            $this->assertSame($storedBefore, \GFAPI::$forms_by_id);
        } finally {
            $fixture->cleanup();
        }
    }

    public function refusalStageProvider(): array
    {
        return [
            'resolution first' => [
                'resolution',
                'destination-resolution',
                1,
            ],
            'payload path' => ['path', 'payload-path', 3],
            'payload structure' => [
                'payload-structure',
                'payload-structure',
                3,
            ],
            'missing destination' => [
                'destination',
                'destination-state',
                4,
            ],
            'trashed destination' => [
                'trash',
                'destination-state',
                4,
            ],
            'backup collision' => [
                'collision',
                'preimage-create',
                4,
            ],
            'preimage write' => ['write', 'preimage-write', 4],
            'readback mismatch' => [
                'readback',
                'preimage-readback',
                4,
            ],
            'structural preimage' => [
                'validation',
                'preimage-validation',
                4,
            ],
        ];
    }

    public function test_simultaneous_fault_pairs_preserve_wordpress(): void
    {
        FormUpdateOwnedFixture::run(
            'wordpress-pairs',
            function (FormUpdateOwnedFixture $fixture): void {
                $validBytes = json_encode(
                    $this->payloadEnvelope(),
                    JSON_UNESCAPED_SLASHES
                );
                $multiForm = $this->payloadEnvelope();
                $multiForm['0']['fields'] = 'invalid';
                $multiForm['1'] = ['id' => 999, 'fields' => 'invalid'];
                $existingBackup = $fixture->write(
                    'existing-backup.json',
                    'sentinel'
                );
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
                        'stage' => 'usage',
                        'status' => 2,
                        'journal' => [],
                        'gets' => [],
                        'session_calls' => 0,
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
                        'stage' => 'destination-resolution',
                        'status' => 1,
                        'journal' => [],
                        'gets' => [],
                        'session_calls' => 1,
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
                        'stage' => 'payload-json',
                        'status' => 3,
                        'journal' => ['path', 'read'],
                        'gets' => [],
                        'session_calls' => 1,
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
                        'stage' => 'payload-envelope',
                        'status' => 3,
                        'journal' => ['path', 'read'],
                        'gets' => [],
                        'session_calls' => 1,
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
                        'stage' => 'payload-fields',
                        'status' => 3,
                        'journal' => ['path', 'read'],
                        'gets' => [],
                        'session_calls' => 1,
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
                        'stage' => 'payload-structure',
                        'status' => 3,
                        'journal' => ['path', 'read'],
                        'gets' => [],
                        'session_calls' => 1,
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
                        'stage' => 'destination-state',
                        'status' => 4,
                        'journal' => ['path', 'read', 'destination'],
                        'gets' => [43],
                        'session_calls' => 1,
                    ],
                    'existing-backup+unencodable-preimage' => [
                        'resolution' => [
                            'form_id' => 43,
                            'source' => 'environment-default',
                        ],
                        'args' => [],
                        'bytes' => $validBytes,
                        'destination' => array_replace(
                            $this->destinationForm(),
                            ['title' => "\xB1"]
                        ),
                        'metadata' => FormUpdateData::privateMetadata(),
                        'stage' => 'preimage-create',
                        'status' => 4,
                        'journal' => [
                            'path',
                            'read',
                            'destination',
                            'create',
                        ],
                        'gets' => [43],
                        'session_calls' => 1,
                    ],
                ];

                foreach ($cases as $name => $case) {
                    \GFAPI::reset();
                    if (is_array($case['destination'])) {
                        \GFAPI::$forms_by_id[43] = $case['destination'];
                    }
                    \GFAPI::$forms_by_id[41] = [
                        'id' => 41,
                        'title' => 'Unrelated pair sentinel',
                    ];
                    \GFAPI::$next_entries = [[
                        'id' => 'entry-pair-sentinel',
                        'form_id' => 43,
                        'value' => 'preserve',
                    ]];
                    $journal = [];
                    \GFAPI::$get_form_callback = static function (
                        int $formId
                    ) use (&$journal, $case) {
                        $journal[] = 'destination';
                        return $case['destination'];
                    };
                    $session = new ConfigurableFormUpdateIntegrationSession(
                        $case['resolution']
                    );
                    $updater = new PrivateLessonFormUpdater(
                        $session,
                        $case['metadata'],
                        [
                            'resolve_local_regular' =>
                                static function () use (
                                    &$journal
                                ): ?string {
                                    $journal[] = 'path';
                                    return '/owned/form.json';
                                },
                            'read_file' => static function () use (
                                &$journal,
                                $case
                            ): string {
                                $journal[] = 'read';
                                return $case['bytes'];
                            },
                            'create_exclusive' =>
                                static function () use (
                                    &$journal,
                                    $existingBackup
                                ) {
                                    $journal[] = 'create';
                                    return @fopen($existingBackup, 'xb');
                                },
                        ]
                    );
                    $command = new PrivateLessonFormUpdateCommand($updater);
                    $window = $this->runCalibratedWordPressWindow(
                        static function () use (
                            $command,
                            $case,
                            $existingBackup
                        ): array {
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
                            return [
                                'stdout' => \WP_CLI::$stdout,
                                'stderr' => \WP_CLI::$stderr,
                                'status' => $status,
                            ];
                        }
                    );

                    $this->assertSame(
                        $case['status'],
                        $window['result']['status'],
                        $name
                    );
                    if ($case['stage'] === 'usage') {
                        $this->assertSame('', $window['result']['stdout']);
                        $this->assertStringContainsString(
                            '[stage=usage]',
                            $window['result']['stderr'],
                            $name
                        );
                    } else {
                        $this->assertStringContainsString(
                            '"stage":"' . $case['stage'] . '"',
                            $window['result']['stdout'],
                            $name
                        );
                        $this->assertSame('', $window['result']['stderr']);
                    }
                    $this->assertSame($case['journal'], $journal, $name);
                    $this->assertSame(
                        $case['session_calls'],
                        $session->calls,
                        $name
                    );
                    $this->assertSame($case['gets'], $window['get_calls'], $name);
                    $this->assertSame([], $window['write_calls'], $name);
                    $this->assertSame([], $window['write_queries'], $name);
                    $this->assertSame([], $window['option_hooks'], $name);
                    $this->assertSame([], $window['post_hooks'], $name);
                    $this->assertSame(
                        $window['before']['preserved'],
                        $window['after']['preserved'],
                        $name
                    );
                    $this->assertSame(
                        $window['before']['managed_form'],
                        $window['after']['managed_form'],
                        $name
                    );
                    $this->assertSame(
                        'sentinel',
                        file_get_contents($existingBackup),
                        $name
                    );
                }
            }
        );
    }

    /**
     * @dataProvider strictVendorFailureProvider
     */
    public function test_vendor_boundary_requires_strict_true(
        string $mode
    ): void {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->path('backup.json');
        \GFAPI::$forms_by_id[43] = $this->destinationForm();
        \GFAPI::$update_form_callback = static function () use ($mode) {
            if ($mode === 'throw') {
                throw new \RuntimeException('Synthetic vendor failure.');
            }
            if ($mode === 'wp-error') {
                return new \WP_Error('synthetic', 'Synthetic vendor failure.');
            }
            return $mode === 'false' ? false : null;
        };

        try {
            $outcome = $this->updater()->run($payload, $backup, false);
            $fixture->recordCreatedFile($backup);

            $this->assertSame('vendor-update', $outcome['stage']);
            $this->assertSame(5, $outcome['status']);
            $this->assertSame($backup, $outcome['backup_path']);
            $this->assertSame([43], \GFAPI::$get_form_calls);
            $this->assertCount(1, \GFAPI::$write_calls);
        } finally {
            $fixture->cleanup();
        }
    }

    public function strictVendorFailureProvider(): array
    {
        return [
            'false' => ['false'],
            'null' => ['null'],
            'WP_Error' => ['wp-error'],
            'throw' => ['throw'],
        ];
    }

    public function test_updated_form_preserves_wordpress_state(): void
    {
        $fixture = FormUpdateOwnedFixture::create('integration');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->path('backup.json');
        $option = 'private_form_update_' . wp_generate_uuid4();
        add_option($option, 'sentinel');
        $managedOptions = ['pl_form_id', 'pl_lesson_pricing'];
        $previousOptions = [];
        foreach ($managedOptions as $managedOption) {
            $previousOptions[$managedOption] = get_option(
                $managedOption,
                '__form_update_missing__'
            );
        }

        $runCalibratedObserverWindows = function (): void {
            FormUpdateOwnedFixture::run(
                'observers',
                function (FormUpdateOwnedFixture $fixture): void {
                    $validPayload = $fixture->write(
                        'valid.json',
                        json_encode(
                            $this->payloadEnvelope(),
                            JSON_UNESCAPED_SLASHES
                        )
                    );
                    $invalidPayload = $fixture->write('invalid.json', '{}');
                    $cases = [
                        'dry-run' => [
                            'payload' => $validPayload,
                            'backup' => $fixture->write(
                                'existing-backup.json',
                                'sentinel'
                            ),
                            'dry_run' => true,
                            'status' => 0,
                            'stage' => 'complete',
                            'gets' => [43],
                            'writes' => 0,
                        ],
                        'refusal' => [
                            'payload' => $invalidPayload,
                            'backup' => null,
                            'dry_run' => true,
                            'status' => 3,
                            'stage' => 'payload-envelope',
                            'gets' => [],
                            'writes' => 0,
                        ],
                        'partial-failure' => [
                            'payload' => $validPayload,
                            'backup' => $fixture->path('partial.json'),
                            'dry_run' => false,
                            'status' => 5,
                            'stage' => 'vendor-update',
                            'gets' => [43],
                            'writes' => 1,
                        ],
                        'success' => [
                            'payload' => $validPayload,
                            'backup' => $fixture->path('success.json'),
                            'dry_run' => false,
                            'status' => 0,
                            'stage' => 'complete',
                            'gets' => [43],
                            'writes' => 1,
                        ],
                    ];

                    foreach ($cases as $name => $case) {
                        \GFAPI::reset();
                        \GFAPI::$forms_by_id[43] = $this->destinationForm();
                        \GFAPI::$forms_by_id[41] = [
                            'id' => 41,
                            'title' => 'Unrelated form sentinel',
                        ];
                        \GFAPI::$next_entries = [[
                            'id' => 'entry-sentinel',
                            'form_id' => 43,
                            'value' => 'preserve',
                        ]];
                        if ($name === 'partial-failure') {
                            \GFAPI::$update_form_callback =
                                static function () {
                                    \GFAPI::$forms_by_id[43] = [
                                        'id' => 43,
                                        'title' => 'Partial mutation',
                                    ];
                                    return new \WP_Error(
                                        'synthetic',
                                        'Synthetic partial failure.'
                                    );
                                };
                        }

                        $window = $this->runCalibratedWordPressWindow(
                            function () use ($case) {
                                return $this->updater()->run(
                                    $case['payload'],
                                    $case['backup'],
                                    $case['dry_run']
                                );
                            }
                        );
                        if ($case['backup'] !== null
                            && is_file($case['backup'])
                            && $name !== 'dry-run'
                        ) {
                            $fixture->recordCreatedFile($case['backup']);
                        }

                        $this->assertSame(
                            $case['status'],
                            $window['result']['status'],
                            $name
                        );
                        $this->assertSame(
                            $case['stage'],
                            $window['result']['stage'],
                            $name
                        );
                        $this->assertSame([], $window['write_queries'], $name);
                        $this->assertSame([], $window['option_hooks'], $name);
                        $this->assertSame([], $window['post_hooks'], $name);
                        $this->assertSame(
                            $window['before']['preserved'],
                            $window['after']['preserved'],
                            $name
                        );
                        $this->assertSame(
                            $case['gets'],
                            $window['get_calls'],
                            $name
                        );
                        $this->assertCount(
                            $case['writes'],
                            $window['write_calls'],
                            $name
                        );
                        if ($name === 'dry-run') {
                            $this->assertSame(
                                'sentinel',
                                file_get_contents($case['backup'])
                            );
                            $this->assertSame(
                                $window['before']['managed_form'],
                                $window['after']['managed_form']
                            );
                        } elseif ($name === 'refusal') {
                            $this->assertSame(
                                $window['before']['managed_form'],
                                $window['after']['managed_form']
                            );
                        } elseif ($name === 'partial-failure') {
                            $this->assertSame(
                                'Partial mutation',
                                $window['after']['managed_form']['title']
                            );
                        } else {
                            $this->assertSame(
                                43,
                                $window['after']['managed_form']['id']
                            );
                            $this->assertSame(
                                210,
                                $window['write_calls'][0]['args'][0]['id']
                            );
                        }
                    }
                }
            );
        };
        $runCalibratedObserverWindows();
        \GFAPI::reset();
        update_option('pl_form_id', 43);
        update_option('pl_lesson_pricing', ['sentinel' => 'pricing']);
        $postId = wp_insert_post([
            'post_title' => 'sentinel',
            'post_status' => 'draft',
            'post_type' => 'post',
        ]);
        \GFAPI::$forms_by_id[43] = $this->destinationForm();
        \GFAPI::$forms_by_id[41] = ['id' => 41, 'title' => 'Other form'];
        $stateBefore = [
            'option' => get_option($option),
            'form_id' => get_option('pl_form_id'),
            'pricing' => get_option('pl_lesson_pricing'),
            'post' => get_post($postId)->post_title,
            'other_form' => \GFAPI::$forms_by_id[41],
        ];
        $queries = [];
        $optionHooks = [];
        $postHooks = [];
        $queryObserver = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        $optionObserver = static function (string $name) use (
            &$optionHooks
        ): void {
            $optionHooks[] = $name;
        };
        $postObserver = static function (int $observedPostId) use (
            &$postHooks
        ): void {
            $postHooks[] = $observedPostId;
        };
        add_filter('query', $queryObserver);
        add_action('updated_option', $optionObserver, 10, 1);
        add_action('save_post', $postObserver, 10, 1);

        update_option($option, 'observer-calibration');
        wp_update_post([
            'ID' => $postId,
            'post_title' => 'Observer calibration',
        ]);
        $this->assertNotSame([], $queries);
        $this->assertContains($option, $optionHooks);
        $this->assertContains($postId, $postHooks);
        update_option($option, 'sentinel');
        wp_update_post([
            'ID' => $postId,
            'post_title' => 'sentinel',
        ]);
        $queries = [];
        $optionHooks = [];
        $postHooks = [];
        \GFAPI::$write_calls = [];

        try {
            try {
                $outcome = $this->updater()->run($payload, $backup, false);
            } finally {
                remove_filter('query', $queryObserver);
                remove_action('updated_option', $optionObserver, 10);
                remove_action('save_post', $postObserver, 10);
            }
            $fixture->recordCreatedFile($backup);
            $stateAfter = [
                'option' => get_option($option),
                'form_id' => get_option('pl_form_id'),
                'pricing' => get_option('pl_lesson_pricing'),
                'post' => get_post($postId)->post_title,
                'other_form' => \GFAPI::$forms_by_id[41],
            ];
            $this->assertSame([], $queries);
            $this->assertSame([], $optionHooks);
            $this->assertSame([], $postHooks);
            $this->assertSame($stateBefore, $stateAfter);
            $this->assertCount(1, \GFAPI::$write_calls);
            $this->assertSame('update_form', \GFAPI::$write_calls[0]['method']);
            $this->assertSame(43, \GFAPI::$write_calls[0]['args'][1]);

            $stored = [];
            foreach (\GFAPI::$forms_by_id[43]['fields'] as $field) {
                $stored[$field['id']] = $field;
            }
            $declaredTypes = [];
            foreach (FormUpdateData::privateMetadata() as $definition) {
                $declaredTypes[$definition['field_id']] = $definition['type'];
            }
            foreach ([89, 129, 130, 131, 132, 133, 136, 137, 138] as $id) {
                $this->assertSame(
                    $declaredTypes[$id],
                    $stored[$id]['type'],
                    'Stored field type changed for ' . $id
                );
            }

            $priced = \skibacs\coaching\PricingFormAdapter::apply(
                \GFAPI::$forms_by_id[43],
                33000,
                98000,
                4500,
                3
            );
            $indexed = [];
            foreach ($priced['fields'] as $field) {
                $indexed[$field['id']] = $field;
            }

            $this->assertSame(0, $outcome['status']);
            $this->assertSame('$330.00', $indexed[136]['basePrice']);
            $this->assertSame('$980.00', $indexed[137]['basePrice']);
            $this->assertSame('$45.00', $indexed[138]['basePrice']);
            $this->assertSame('product', $indexed[136]['type']);
            $this->assertSame('product', $indexed[137]['type']);
            $this->assertSame('product', $indexed[138]['type']);
            $this->assertSame(
                $stored[89]['label'],
                $indexed[89]['label']
            );
            $this->assertSame(
                '(' . '{' . $indexed[89]['label'] . ':89}-1)*45.00',
                $indexed[138]['calculationFormula']
            );
            $this->assertSame('sentinel', get_option($option));
            $this->assertSame(
                'sentinel',
                get_post($postId)->post_title
            );
            $this->assertSame('Other form', \GFAPI::$forms_by_id[41]['title']);
            $this->assertSame([43], \GFAPI::$get_form_calls);
        } finally {
            remove_filter('query', $queryObserver);
            remove_action('updated_option', $optionObserver, 10);
            remove_action('save_post', $postObserver, 10);
            delete_option($option);
            wp_delete_post($postId, true);
            foreach ($previousOptions as $managedOption => $previousValue) {
                if ($previousValue === '__form_update_missing__') {
                    delete_option($managedOption);
                } else {
                    update_option($managedOption, $previousValue);
                }
            }
            $fixture->cleanup();
        }
    }

    public function test_owned_collision_is_preserved_in_wordpress_lane(): void
    {
        FormUpdateOwnedFixture::run(
            'owner',
            function (FormUpdateOwnedFixture $owner): void {
                $backup = $owner->write(
                    "collision \"caf\u{00e9}\"\n.json",
                    'sentinel'
                );
                $digest = hash_file('sha256', $backup);
                $invocationRoot = null;
                FormUpdateOwnedFixture::run(
                    'invocation',
                    function (
                        FormUpdateOwnedFixture $invocation
                    ) use (
                        $backup,
                        &$invocationRoot
                    ): void {
                        $invocationRoot = $invocation->root();
                        $payload = $invocation->write(
                            'payload.json',
                            json_encode(
                                $this->payloadEnvelope(),
                                JSON_UNESCAPED_SLASHES
                            )
                        );
                        \GFAPI::$forms_by_id[43] =
                            $this->destinationForm();

                        $outcome = $this->updater()->run(
                            $payload,
                            $backup,
                            false
                        );

                        $this->assertSame(
                            'preimage-create',
                            $outcome['stage']
                        );
                        $this->assertSame(4, $outcome['status']);
                        $this->assertNull($outcome['backup_path']);
                        $this->assertSame([], \GFAPI::$write_calls);
                    }
                );

                $this->assertDirectoryDoesNotExist($invocationRoot);
                $this->assertFileExists($backup);
                $this->assertSame('sentinel', file_get_contents($backup));
                $this->assertSame($digest, hash_file('sha256', $backup));
            }
        );
    }

    public function test_integration_gfapi_owner_calibrates_and_resets(): void
    {
        \GFAPI::$forms_by_id[43] = ['id' => 43, 'title' => 'First'];
        \GFAPI::$forms_by_id[41] = ['id' => 41, 'title' => 'Second'];

        $copy = \GFAPI::get_form(43);
        $copy['title'] = 'Local only';
        $this->assertSame('First', \GFAPI::$forms_by_id[43]['title']);

        \GFAPI::$partial_update_form = [
            'id' => 43,
            'title' => 'Partial',
        ];
        \GFAPI::$update_form_result = false;
        $this->assertFalse(\GFAPI::update_form(['id' => 210], 43));
        $this->assertSame('Partial', \GFAPI::$forms_by_id[43]['title']);
        $this->assertSame('Second', \GFAPI::$forms_by_id[41]['title']);
        $this->assertCount(1, \GFAPI::$write_calls);

        \GFAPI::$get_form_callback = static function (int $id): array {
            return ['id' => $id, 'title' => 'Callback'];
        };
        \GFAPI::$update_form_callback = static function (): bool {
            return true;
        };
        $this->assertSame('Callback', \GFAPI::get_form(72)['title']);
        $this->assertTrue(\GFAPI::update_form(['id' => 9], 72));

        \GFAPI::reset();

        $this->assertSame([], \GFAPI::$forms_by_id);
        $this->assertSame([], \GFAPI::$get_form_calls);
        $this->assertSame([], \GFAPI::$write_calls);
        $this->assertNull(\GFAPI::$get_form_callback);
        $this->assertNull(\GFAPI::$update_form_callback);
        $this->assertNull(\GFAPI::$partial_update_form);
        $this->assertTrue(\GFAPI::$update_form_result);
    }

    public function test_pinned_private_and_group_exports_use_real_decoder(): void
    {
        FormUpdateData::assertProvenance();
        $fixture = FormUpdateOwnedFixture::create('integration');
        $private = $fixture->write(
            'private.json',
            FormUpdateData::privateExportBytes()
        );
        $group = $fixture->write(
            'group.json',
            FormUpdateData::groupExportBytes()
        );
        \GFAPI::$forms_by_id[43] = $this->destinationForm();

        try {
            $privateOutcome = $this->updater()->run($private, null, true);
            $this->assertSame('complete', $privateOutcome['stage']);
            $this->assertSame('validated', $privateOutcome['result']);
            $this->assertSame(210, $privateOutcome['payload_form_id']);
            $this->assertSame(123, $privateOutcome['field_count']);

            \GFAPI::reset();
            $groupOutcome = $this->updater()->run($group, null, true);
            $this->assertSame('payload-structure', $groupOutcome['stage']);
            $this->assertSame(3, $groupOutcome['status']);
            $this->assertSame(209, $groupOutcome['payload_form_id']);
            $this->assertSame(230, $groupOutcome['field_count']);
            $this->assertSame([], \GFAPI::$get_form_calls);
            $this->assertSame([], \GFAPI::$write_calls);
        } finally {
            $fixture->cleanup();
        }
    }

    /**
     * @dataProvider cachedResolutionProvider
     */
    public function test_handler_uses_cached_resolution_through_vendor(
        $savedOption,
        int $expectedId,
        string $expectedSource
    ): void
    {
        $previous = get_option('pl_form_id', '__form_update_missing__');
        if ($savedOption === null) {
            delete_option('pl_form_id');
        } else {
            update_option('pl_form_id', $savedOption);
        }
        $session = new CachingFormUpdateIntegrationSession();
        $changedId = $expectedId === 41 ? 43 : 41;
        update_option('pl_form_id', $changedId);
        $fixture = FormUpdateOwnedFixture::create('handler');
        $payload = $fixture->write(
            'payload.json',
            FormUpdateData::privateExportBytes()
        );
        $backup = $fixture->path('backup.json');
        \GFAPI::$forms_by_id[$expectedId] = $this->destinationForm();
        \GFAPI::$forms_by_id[$expectedId]['id'] = $expectedId;
        \GFAPI::$forms_by_id[$changedId] = [
            'id' => $changedId,
            'title' => 'Changed backing option sentinel',
        ];
        \WP_CLI::reset();
        $vendorEntry = null;
        \GFAPI::$update_form_observer = static function (
            array $payload,
            int $formId
        ) use (&$vendorEntry): void {
            $vendorEntry = [
                'stdout' => \WP_CLI::$stdout,
                'stderr' => \WP_CLI::$stderr,
                'form_id' => $formId,
                'payload' => $payload,
            ];
        };

        try {
            $command = new PrivateLessonFormUpdateCommand(
                new PrivateLessonFormUpdater(
                    $session,
                    FormUpdateData::privateMetadata()
                )
            );
            $command(
                [],
                [
                    'from' => $payload,
                    'backup-to' => $backup,
                    'format' => 'json',
                ]
            );
            $fixture->recordCreatedFile($backup);

            $this->assertSame(1, $session->calls);
            $this->assertSame([$expectedId], \GFAPI::$get_form_calls);
            $this->assertCount(1, \GFAPI::$write_calls);
            $this->assertSame(
                $expectedId,
                \GFAPI::$write_calls[0]['args'][1]
            );
            $this->assertSame(
                [
                    'stdout' => '',
                    'stderr' => '',
                    'form_id' => $expectedId,
                    'payload' => \GFAPI::$write_calls[0]['args'][0],
                ],
                $vendorEntry
            );
            $this->assertSame(
                $expectedId,
                \GFAPI::$forms_by_id[$expectedId]['id']
            );
            $this->assertSame(
                'Changed backing option sentinel',
                \GFAPI::$forms_by_id[$changedId]['title']
            );
            $this->assertSame('', \WP_CLI::$stderr);
            $this->assertStringContainsString(
                '"stage":"complete","form_id":' . $expectedId
                    . ',"source":"' . $expectedSource . '"',
                \WP_CLI::$stdout
            );
            $this->assertSame(1, substr_count(\WP_CLI::$stdout, "\n"));
        } finally {
            $fixture->cleanup();
            if ($previous === '__form_update_missing__') {
                delete_option('pl_form_id');
            } else {
                update_option('pl_form_id', $previous);
            }
        }
    }

    public function cachedResolutionProvider(): array
    {
        $config = require dirname(__DIR__, 2) . '/build/env/config.php';
        $configured = $config['private-lesson-registration']['default_form_id'];

        return [
            'saved positive over config' => [
                41,
                41,
                'saved-option',
            ],
            'saved equals config' => [$configured, $configured, 'saved-option'],
            'saved absent uses config' => [
                null,
                $configured,
                'environment-default',
            ],
            'saved zero uses config' => [
                0,
                $configured,
                'environment-default',
            ],
            'saved negative uses config' => [
                -7,
                $configured,
                'environment-default',
            ],
        ];
    }

    public function test_handler_emits_once_and_stops_first(): void
    {
        $fixture = FormUpdateOwnedFixture::create('handler');
        $payload = $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
        \GFAPI::$forms_by_id[43] = $this->destinationForm();

        try {
            \WP_CLI::reset();
            $success = new PrivateLessonFormUpdateCommand($this->updater());
            $success(
                [],
                [
                    'from' => $payload,
                    'dry-run' => true,
                    'format' => 'json',
                ]
            );
            $this->assertSame(
                '{"stage":"complete","form_id":43,'
                    . '"source":"saved-option","payload_form_id":210,'
                    . '"payload_version":"3.1.2","field_count":123,'
                    . '"backup_path":null,"dry_run":true,'
                    . '"result":"validated"}' . "\n",
                \WP_CLI::$stdout
            );
            $this->assertSame('', \WP_CLI::$stderr);
            $this->assertSame(1, substr_count(\WP_CLI::$stdout, "\n"));
            $this->assertSame([], \GFAPI::$write_calls);

            \WP_CLI::reset();
            \GFAPI::reset();
            $session = new ConfigurableFormUpdateIntegrationSession([
                'form_id' => 0,
                'source' => 'unresolved',
            ]);
            $failure = new PrivateLessonFormUpdateCommand(
                new PrivateLessonFormUpdater(
                    $session,
                    FormUpdateData::privateMetadata()
                )
            );
            try {
                $failure(
                    [],
                    [
                        'from' => '/later-secret.json',
                        'dry-run' => true,
                        'format' => 'json',
                    ]
                );
                $status = 0;
            } catch (\PrivateFormIdHalt $halt) {
                $status = $halt->status;
            }
            $this->assertSame(1, $status);
            $this->assertStringContainsString(
                '"stage":"destination-resolution"',
                \WP_CLI::$stdout
            );
            $this->assertStringNotContainsString(
                'later-secret',
                \WP_CLI::$stdout
            );
            $this->assertSame(1, substr_count(\WP_CLI::$stdout, "\n"));
            $this->assertSame('', \WP_CLI::$stderr);
            $this->assertSame([], \GFAPI::$get_form_calls);
            $this->assertSame([], \GFAPI::$write_calls);
        } finally {
            $fixture->cleanup();
        }
    }

    public function test_runtime_logs_and_effects_are_confined(): void
    {
        $fixture = FormUpdateOwnedFixture::create('runtime');
        $payloadEnvelope = $this->payloadEnvelope();
        $payloadEnvelope['0']['routing_marker']
            = 'secret-success-routing-marker@example.invalid';
        $payloadEnvelope['0']['fields'][0]['description']
            = 'secret-success-body-marker';
        $payload = $fixture->write(
            'payload.json',
            json_encode($payloadEnvelope, JSON_UNESCAPED_SLASHES)
        );
        $successBackup = $fixture->path('success.json');
        $failureBackup = $fixture->path('failure.json');
        $logPath = $fixture->reserve('runtime.log');
        $previousErrorLog = ini_get('error_log');
        ini_set('error_log', $logPath);
        error_log('owned-log-calibration-marker');
        $this->assertStringContainsString(
            'owned-log-calibration-marker',
            file_get_contents($logPath)
        );
        file_put_contents($logPath, '', LOCK_EX);
        $errors = [];
        $handler = static function (
            int $severity,
            string $message
        ) use (&$errors): bool {
            $errors[] = [$severity, $message];
            return true;
        };
        set_error_handler($handler);

        try {
            \GFAPI::$forms_by_id[43] = $this->destinationForm();
            \WP_CLI::reset();
            $success = new PrivateLessonFormUpdateCommand($this->updater());
            $success(
                [],
                [
                    'from' => $payload,
                    'backup-to' => $successBackup,
                    'format' => 'json',
                ]
            );
            $fixture->recordCreatedFile($successBackup);
            $successOutput = \WP_CLI::$stdout . \WP_CLI::$stderr;
            $this->assertSame([43], \GFAPI::$get_form_calls);
            $this->assertCount(1, \GFAPI::$write_calls);

            \GFAPI::reset();
            \WP_CLI::reset();
            $refusal = new PrivateLessonFormUpdateCommand(
                new PrivateLessonFormUpdater(
                    new ConfigurableFormUpdateIntegrationSession([
                        'form_id' => 0,
                        'source' => 'unresolved',
                    ]),
                    FormUpdateData::privateMetadata()
                )
            );
            try {
                $refusal(
                    [],
                    [
                        'from' => '/secret/refusal-payload.json',
                        'dry-run' => true,
                        'format' => 'json',
                    ]
                );
            } catch (\PrivateFormIdHalt $ignored) {
            }
            $refusalOutput = \WP_CLI::$stdout . \WP_CLI::$stderr;
            $this->assertSame([], \GFAPI::$get_form_calls);
            $this->assertSame([], \GFAPI::$write_calls);

            \GFAPI::reset();
            \WP_CLI::reset();
            $filesystemFailure = new PrivateLessonFormUpdateCommand(
                new PrivateLessonFormUpdater(
                    new ConfigurableFormUpdateIntegrationSession([
                        'form_id' => 43,
                        'source' => 'saved-option',
                    ]),
                    FormUpdateData::privateMetadata(),
                    [
                        'resolve_local_regular' => static function (): ?string {
                            return '/owned/filesystem.json';
                        },
                        'read_file' => static function (): string {
                            throw new \RuntimeException(
                                'secret-filesystem-exception-marker'
                            );
                        },
                    ]
                )
            );
            try {
                $filesystemFailure(
                    [],
                    [
                        'from' => '/owned/filesystem.json',
                        'dry-run' => true,
                        'format' => 'json',
                    ]
                );
            } catch (\PrivateFormIdHalt $ignored) {
            }
            $filesystemOutput = \WP_CLI::$stdout . \WP_CLI::$stderr;
            $this->assertSame([], \GFAPI::$get_form_calls);
            $this->assertSame([], \GFAPI::$write_calls);

            \GFAPI::reset();
            \GFAPI::$forms_by_id[43] = $this->destinationForm();
            \GFAPI::$update_form_callback = static function (): void {
                throw new \RuntimeException(
                    'secret-vendor-routing-marker@example.invalid'
                );
            };
            \WP_CLI::reset();
            $failure = new PrivateLessonFormUpdateCommand($this->updater());
            try {
                $failure(
                    [],
                    [
                        'from' => $payload,
                        'backup-to' => $failureBackup,
                        'format' => 'json',
                    ]
                );
            } catch (\PrivateFormIdHalt $ignored) {
            }
            $fixture->recordCreatedFile($failureBackup);
            $failureOutput = \WP_CLI::$stdout . \WP_CLI::$stderr;
            $this->assertSame([43], \GFAPI::$get_form_calls);
            $this->assertCount(1, \GFAPI::$write_calls);

            $combined = $successOutput . $refusalOutput . $failureOutput
                . $filesystemOutput . file_get_contents($logPath)
                . json_encode($errors);
            $this->assertStringNotContainsString(
                'secret/refusal-payload',
                $combined
            );
            $this->assertStringNotContainsString(
                'secret-vendor-routing-marker',
                $combined
            );
            $this->assertStringNotContainsString(
                'example.invalid',
                $combined
            );
            $this->assertStringNotContainsString(
                'secret-success-body-marker',
                $combined
            );
            $this->assertStringNotContainsString(
                'secret-filesystem-exception-marker',
                $combined
            );
            $this->assertSame([], $errors);
            $this->assertSame('', file_get_contents($logPath));
            $this->assertSame(1, substr_count($successOutput, "\n"));
            $this->assertSame(1, substr_count($refusalOutput, "\n"));
            $this->assertSame(1, substr_count($filesystemOutput, "\n"));
            $this->assertSame(1, substr_count($failureOutput, "\n"));
            $this->assertFileExists($successBackup);
            $this->assertFileExists($failureBackup);
        } finally {
            restore_error_handler();
            ini_set('error_log', $previousErrorLog);
            $fixture->cleanup();
        }
    }

    private function updater(): PrivateLessonFormUpdater
    {
        return new PrivateLessonFormUpdater(
            new FormUpdateIntegrationSession(),
            require dirname(__DIR__, 2) . '/build/form/fields_meta.php'
        );
    }

    private function runCalibratedWordPressWindow(
        callable $operation
    ): array {
        $option = 'private_form_update_observer_' . wp_generate_uuid4();
        add_option($option, 'sentinel');
        $postId = wp_insert_post([
            'post_title' => 'Observer sentinel',
            'post_status' => 'draft',
            'post_type' => 'post',
        ]);
        $queries = [];
        $optionHooks = [];
        $postHooks = [];
        $queryObserver = static function (string $query) use (
            &$queries
        ): string {
            $queries[] = $query;
            return $query;
        };
        $optionObserver = static function (string $name) use (
            &$optionHooks
        ): void {
            $optionHooks[] = $name;
        };
        $postObserver = static function (int $observedPostId) use (
            &$postHooks
        ): void {
            $postHooks[] = $observedPostId;
        };
        add_filter('query', $queryObserver);
        add_action('updated_option', $optionObserver, 10, 1);
        add_action('save_post', $postObserver, 10, 1);

        update_option($option, 'calibration');
        wp_update_post([
            'ID' => $postId,
            'post_title' => 'Observer calibration',
        ]);
        $this->assertNotSame([], $queries);
        $this->assertContains($option, $optionHooks);
        $this->assertContains($postId, $postHooks);
        update_option($option, 'sentinel');
        wp_update_post([
            'ID' => $postId,
            'post_title' => 'Observer sentinel',
        ]);
        $before = [
            'managed_form' => array_key_exists(43, \GFAPI::$forms_by_id)
                ? unserialize(serialize(\GFAPI::$forms_by_id[43]))
                : null,
            'preserved' => [
                'option' => get_option($option),
                'post' => get_post($postId)->post_title,
                'entries' => unserialize(serialize(\GFAPI::$next_entries)),
                'unrelated_form' => unserialize(
                    serialize(\GFAPI::$forms_by_id[41])
                ),
            ],
        ];
        $queries = [];
        $optionHooks = [];
        $postHooks = [];
        \GFAPI::$get_form_calls = [];
        \GFAPI::$write_calls = [];

        try {
            try {
                $result = $operation();
            } finally {
                remove_filter('query', $queryObserver);
                remove_action('updated_option', $optionObserver, 10);
                remove_action('save_post', $postObserver, 10);
            }
            $after = [
                'managed_form' => array_key_exists(43, \GFAPI::$forms_by_id)
                    ? unserialize(serialize(\GFAPI::$forms_by_id[43]))
                    : null,
                'preserved' => [
                    'option' => get_option($option),
                    'post' => get_post($postId)->post_title,
                    'entries' => unserialize(
                        serialize(\GFAPI::$next_entries)
                    ),
                    'unrelated_form' => unserialize(
                        serialize(\GFAPI::$forms_by_id[41])
                    ),
                ],
            ];
            return [
                'result' => $result,
                'before' => $before,
                'after' => $after,
                'queries' => $queries,
                'write_queries' => array_values(array_filter(
                    $queries,
                    static function (string $query): bool {
                        return preg_match(
                            '/^\s*(INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|'
                                . 'ALTER|DROP|CREATE)\b/i',
                            $query
                        ) === 1;
                    }
                )),
                'option_hooks' => $optionHooks,
                'post_hooks' => $postHooks,
                'get_calls' => \GFAPI::$get_form_calls,
                'write_calls' => \GFAPI::$write_calls,
            ];
        } finally {
            remove_filter('query', $queryObserver);
            remove_action('updated_option', $optionObserver, 10);
            remove_action('save_post', $postObserver, 10);
            delete_option($option);
            wp_delete_post($postId, true);
        }
    }

    private function writePayload(): string
    {
        $fixture = FormUpdateOwnedFixture::create('integration-payload');
        $this->fixtures[] = $fixture;
        return $fixture->write(
            'payload.json',
            json_encode($this->payloadEnvelope(), JSON_UNESCAPED_SLASHES)
        );
    }

    private function payloadEnvelope(): array
    {
        $metadata = require dirname(__DIR__, 2)
            . '/build/form/fields_meta.php';
        $fields = [];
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

    private function destinationForm(): array
    {
        $metadata = require dirname(__DIR__, 2)
            . '/build/form/fields_meta.php';
        $fields = [];
        foreach ($metadata as $definition) {
            $fields[] = [
                'id' => $definition['field_id'],
                'type' => $definition['type'],
                'label' => 'Existing field',
            ];
        }
        return [
            'id' => 43,
            'title' => 'Existing Private Lesson',
            'is_trash' => false,
            'fields' => $fields,
        ];
    }

    private function temporaryPath(string $suffix): string
    {
        $fixture = FormUpdateOwnedFixture::create('integration-path');
        $this->fixtures[] = $fixture;
        return $fixture->reserve($suffix);
    }
}
