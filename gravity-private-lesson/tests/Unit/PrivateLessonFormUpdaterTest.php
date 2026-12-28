<?php

namespace Tests\Unit;

use skibacs\coaching\PrivateLessonFormUpdater;
use skibacs\coaching\RegistrationSession;
use Tests\Fixtures\FormIdCommand\FormUpdateData;
use Tests\Fixtures\FormIdCommand\FormUpdateChunkedStream;
use Tests\Fixtures\FormIdCommand\FormUpdateOwnedFixture;

require_once dirname(__DIR__)
    . '/Fixtures/FormIdCommand/form-update-data.php';
require_once dirname(__DIR__)
    . '/Fixtures/FormIdCommand/form-update-support.php';

final class FormUpdaterSession extends RegistrationSession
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

final class PrivateLessonFormUpdaterTest extends TestCase
{
    /** @var FormUpdateOwnedFixture[] */
    private $ownedFixtures = [];

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 2) . '/include/cli-form-update.php';
    }

    protected function tearDown(): void
    {
        try {
            $this->removeOwnedDirectory();
        } finally {
            parent::tearDown();
        }
    }

    public function test_consumes_valid_resolution_once_before_payload(): void
    {
        $session = new FormUpdaterSession([
            'form_id' => 33,
            'source' => 'environment-default',
        ]);
        $updater = new PrivateLessonFormUpdater($session, []);

        $outcome = $updater->run(
            '/definitely/not/a/private-form-payload.json',
            null,
            true
        );

        $this->assertSame(1, $session->calls);
        $this->assertSame(3, $outcome['status']);
        $this->assertSame('payload-path', $outcome['stage']);
        $this->assertSame('refused', $outcome['result']);
        $this->assertSame(33, $outcome['form_id']);
        $this->assertSame('environment-default', $outcome['source']);
        $this->assertNull($outcome['payload_form_id']);
        $this->assertNull($outcome['backup_path']);
    }

    /**
     * @dataProvider invalidResolutionProvider
     */
    public function test_invalid_resolution_stops_with_null_identity(
        array $resolution
    ): void {
        $calls = [
            'payload' => 0,
            'destination' => 0,
            'create' => 0,
            'write' => 0,
            'flush' => 0,
            'readback' => 0,
            'vendor' => 0,
        ];
        $session = new FormUpdaterSession($resolution);
        $updater = new PrivateLessonFormUpdater(
            $session,
            [],
            [
                'resolve_local_regular' => static function () use (
                    &$calls
                ): ?string {
                    ++$calls['payload'];
                    return null;
                },
                'get_form' => static function () use (&$calls) {
                    ++$calls['destination'];
                    return false;
                },
                'create_exclusive' => static function () use (&$calls) {
                    ++$calls['create'];
                    return false;
                },
                'write_all' => static function () use (&$calls): bool {
                    ++$calls['write'];
                    return false;
                },
                'flush_close' => static function () use (&$calls): bool {
                    ++$calls['flush'];
                    return false;
                },
                'read_back' => static function () use (&$calls): string {
                    ++$calls['readback'];
                    return '';
                },
                'update_form' => static function () use (&$calls): bool {
                    ++$calls['vendor'];
                    return false;
                },
            ]
        );

        $outcome = $updater->run('/unreadable.json', null, true);

        $this->assertSame(1, $session->calls);
        $this->assertSame(
            [
                'payload' => 0,
                'destination' => 0,
                'create' => 0,
                'write' => 0,
                'flush' => 0,
                'readback' => 0,
                'vendor' => 0,
            ],
            $calls
        );
        $this->assertSame(1, $outcome['status']);
        $this->assertSame('destination-resolution', $outcome['stage']);
        $this->assertSame('refused', $outcome['result']);
        $this->assertNull($outcome['form_id']);
        $this->assertNull($outcome['source']);
        $this->assertNull($outcome['payload_form_id']);
        $this->assertNull($outcome['payload_version']);
        $this->assertNull($outcome['field_count']);
        $this->assertNull($outcome['backup_path']);
        $this->assertTrue($outcome['dry_run']);
        $this->assertSame(
            'effective Private Lesson form ID is unresolved.',
            $outcome['diagnostic']
        );
    }

    public function invalidResolutionProvider(): array
    {
        return [
            'zero unresolved' => [
                ['form_id' => 0, 'source' => 'unresolved'],
            ],
            'negative unresolved' => [
                ['form_id' => -7, 'source' => 'unresolved'],
            ],
            'missing member' => [['form_id' => 33]],
            'noninteger' => [
                ['form_id' => '33', 'source' => 'environment-default'],
            ],
            'unknown source' => [
                ['form_id' => 33, 'source' => 'unknown'],
            ],
            'mismatched source' => [
                ['form_id' => 33, 'source' => 'unresolved'],
            ],
        ];
    }

    /**
     * @dataProvider invalidPathProvider
     */
    public function test_invalid_payload_paths_stop_before_read(
        string $path,
        bool $controlledResolutionFailure = false
    ): void {
        $calls = [
            'read' => 0,
            'destination' => 0,
            'backup' => 0,
            'vendor' => 0,
        ];
        $session = $this->resolvedSession();
        $seams = [
            'read_file' => static function () use (&$calls): string {
                ++$calls['read'];
                return '{}';
            },
            'get_form' => static function () use (&$calls) {
                ++$calls['destination'];
                return false;
            },
            'create_exclusive' => static function () use (&$calls) {
                ++$calls['backup'];
                return false;
            },
            'update_form' => static function () use (&$calls): bool {
                ++$calls['vendor'];
                return true;
            },
        ];
        if ($controlledResolutionFailure) {
            $seams['resolve_local_regular'] = static function (): ?string {
                return null;
            };
        }
        $updater = new PrivateLessonFormUpdater(
            $session,
            [],
            $seams
        );

        $outcome = $updater->run($path, '/owned/backup.json', false);

        $this->assertSame('payload-path', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertNull($outcome['payload_form_id']);
        $this->assertNull($outcome['payload_version']);
        $this->assertNull($outcome['field_count']);
        $this->assertNull($outcome['backup_path']);
        $this->assertSame(
            [
                'read' => 0,
                'destination' => 0,
                'backup' => 0,
                'vendor' => 0,
            ],
            $calls
        );
        $this->assertSame(1, $session->calls);
    }

    public function invalidPathProvider(): array
    {
        return [
            'empty' => [''],
            'nonexistent' => ['/not/a/private-form.json'],
            'URL' => ['https://example.invalid/form.json'],
            'HTTP URL' => ['http://example.invalid/form.json'],
            'wrapper' => ['php://stdin'],
            'directory' => [__DIR__],
            'controlled unreadable file' => [
                '/owned/unreadable.json',
                true,
            ],
            'controlled device metadata refusal' => [
                '/dev/null',
                true,
            ],
        ];
    }

    public function test_real_invalid_links_stop_all_downstream_work(): void
    {
        $fixture = FormUpdateOwnedFixture::create('links');
        $dangling = $fixture->symlink(
            'dangling.json',
            $fixture->path('missing.json')
        );
        $directoryLink = $fixture->symlink(
            'directory.json',
            $fixture->root()
        );
        $calls = ['read' => 0, 'destination' => 0, 'vendor' => 0];

        try {
            foreach ([$dangling, $directoryLink] as $path) {
                $updater = new PrivateLessonFormUpdater(
                    $this->resolvedSession(),
                    FormUpdateData::privateMetadata(),
                    [
                        'read_file' => static function () use (&$calls) {
                            ++$calls['read'];
                            return false;
                        },
                        'get_form' => static function () use (&$calls) {
                            ++$calls['destination'];
                            return false;
                        },
                        'update_form' => static function () use (&$calls) {
                            ++$calls['vendor'];
                            return true;
                        },
                    ]
                );
                $outcome = $updater->run(
                    $path,
                    '/owned/backup.json',
                    false
                );

                $this->assertSame('payload-path', $outcome['stage']);
                $this->assertSame(3, $outcome['status']);
                $this->assertNull($outcome['payload_form_id']);
                $this->assertNull($outcome['payload_version']);
                $this->assertNull($outcome['field_count']);
                $this->assertNull($outcome['backup_path']);
            }
            $this->assertSame(
                ['read' => 0, 'destination' => 0, 'vendor' => 0],
                $calls
            );
        } finally {
            $fixture->cleanup();
        }
    }

    public function test_real_local_paths_and_symlink_validate(): void
    {
        FormUpdateOwnedFixture::run(
            'updater',
            function (FormUpdateOwnedFixture $fixture): void {
                $path = $fixture->write(
                    'payload with spaces.json',
                    json_encode(
                        $this->validEnvelope(),
                        JSON_UNESCAPED_SLASHES
                    )
                );
                $link = $fixture->symlink('payload-link.json', $path);
                $root = dirname(__DIR__, 2);
                $relative = substr($path, strlen($root) + 1);
                $calls = [
                    'destination' => 0,
                    'backup' => 0,
                    'vendor' => 0,
                ];
            foreach ([$path, $relative, $link] as $candidate) {
                $outcome = (new PrivateLessonFormUpdater(
                    $this->resolvedSession(),
                    require $root . '/build/form/fields_meta.php',
                    [
                        'get_form' => function () use (&$calls): array {
                            ++$calls['destination'];
                            return $this->validDestination();
                        },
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
                ))->run($candidate, null, true);

                $this->assertSame('complete', $outcome['stage']);
                $this->assertSame('validated', $outcome['result']);
                $this->assertSame(0, $outcome['status']);
                $this->assertSame(210, $outcome['payload_form_id']);
                $this->assertSame('3.1.2', $outcome['payload_version']);
                $this->assertSame(
                    count($this->validEnvelope()['0']['fields']),
                    $outcome['field_count']
                );
                $this->assertNull($outcome['backup_path']);
            }
            $this->assertSame(
                ['destination' => 3, 'backup' => 0, 'vendor' => 0],
                $calls
            );
            }
        );
    }

    /**
     * @dataProvider invalidJsonProvider
     */
    public function test_real_decoder_refuses_invalid_json(
        string $bytes
    ): void {
        $calls = [];
        $updater = $this->updaterForBytes($bytes, $calls);
        $outcome = $updater->run('/owned/form.json', null, true);

        $this->assertSame(3, $outcome['status']);
        $this->assertSame('payload-json', $outcome['stage']);
        $this->assertSame(33, $outcome['form_id']);
        $this->assertNull($outcome['payload_form_id']);
        $this->assertNull($outcome['payload_version']);
        $this->assertNull($outcome['field_count']);
        $this->assertSame($this->emptyDownstreamCalls(), $calls);
    }

    public function invalidJsonProvider(): array
    {
        return [
            'empty' => [''],
            'truncated' => ['{"0":'],
            'trailing' => ['{"0":{}} trailing'],
            'invalid UTF-8' => ["{\"0\":\"\xB1\"}"],
        ];
    }

    /**
     * @dataProvider readFailureProvider
     */
    public function test_complete_read_failures_are_safe_and_terminal(
        string $mode
    ): void {
        $calls = ['destination' => 0, 'backup' => 0, 'vendor' => 0];
        $updater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            FormUpdateData::privateMetadata(),
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => static function () use ($mode) {
                    if ($mode === 'throw') {
                        throw new \RuntimeException(
                            'synthetic-secret-read-marker'
                        );
                    }
                    return false;
                },
                'get_form' => static function () use (&$calls) {
                    ++$calls['destination'];
                    return false;
                },
                'create_exclusive' => static function () use (&$calls) {
                    ++$calls['backup'];
                    return false;
                },
                'update_form' => static function () use (&$calls) {
                    ++$calls['vendor'];
                    return true;
                },
            ]
        );

        $outcome = $updater->run(
            '/owned/form.json',
            '/owned/backup.json',
            false
        );

        $this->assertSame('payload-json', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertNull($outcome['payload_form_id']);
        $this->assertNull($outcome['payload_version']);
        $this->assertNull($outcome['field_count']);
        $this->assertNull($outcome['backup_path']);
        $this->assertStringNotContainsString(
            'synthetic-secret-read-marker',
            $outcome['diagnostic']
        );
        $this->assertSame(
            ['destination' => 0, 'backup' => 0, 'vendor' => 0],
            $calls
        );
    }

    public function readFailureProvider(): array
    {
        return [
            'read false' => ['false'],
            'read exception' => ['throw'],
        ];
    }

    public function test_generated_fixture_provenance_is_pinned(): void
    {
        FormUpdateData::assertProvenance();

        $this->assertCount(123, FormUpdateData::privateMetadata());
        $this->assertStringContainsString(
            '"version": "3.1.2"',
            FormUpdateData::privateExportBytes()
        );
        $this->assertStringContainsString(
            '"version": "3.1.2"',
            FormUpdateData::groupExportBytes()
        );
    }

    public function test_product_rules_match_declared_discipline_choices(): void
    {
        FormUpdateData::assertProvenance();
        $artifacts = [
            'pinned generated payload' => FormUpdateData::privateExportBytes(),
        ];
        $expected = [
            136 => ['Alpine Skiing (Single-day Private)', 'Snowboarding (Single-day Private)'],
            137 => ['Alpine Skiing (Household Group)', 'Snowboarding (Household Group)'],
        ];
        $obsolete = [
            136 => 'Alpine Skiing (Single-day)',
            137 => 'Alpine Skiing (Multi-day)',
        ];

        foreach ($artifacts as $name => $bytes) {
            $this->assertIsString($bytes, $name);
            $envelope = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('3.1.2', $envelope['version'], $name);
            $this->assertSame(210, $envelope[0]['id'], $name);
            $this->assertCount(123, $envelope[0]['fields'], $name);
            $fields = array_column($envelope[0]['fields'], null, 'id');
            $this->assertSame('select', $fields[129]['type'], $name);
            $choices = array_column($fields[129]['choices'], 'value');

            foreach ($expected as $id => $expectedValues) {
                $context = $name . '/product ' . $id;
                $this->assertSame('product', $fields[$id]['type'], $context);
                $values = $this->disciplineRuleValues($fields[$id]);
                sort($values, SORT_STRING);
                $this->assertSame($expectedValues, $values, $context);
                $this->assertSame([], array_values(array_diff($values, $choices)), $context);

                foreach ($fields[$id]['conditionalLogic']['rules'] as $index => $rule) {
                    if ((string) $rule['fieldId'] !== '129') {
                        continue;
                    }
                    $changed = $fields[$id];
                    $changed['conditionalLogic']['rules'][$index]['value'] = $obsolete[$id];
                    $this->assertSame(
                        [$obsolete[$id]],
                        array_values(array_diff($this->disciplineRuleValues($changed), $choices)),
                        $context . '/obsolete rule ' . $index
                    );
                }
            }
        }
    }

    private function disciplineRuleValues(array $product): array
    {
        $values = [];
        foreach ($product['conditionalLogic']['rules'] as $rule) {
            if ((string) $rule['fieldId'] === '129') {
                $values[] = $rule['value'];
            }
        }
        return $values;
    }

    /**
     * @dataProvider invalidEnvelopeProvider
     */
    public function test_preserves_container_kinds_for_envelope(
        string $bytes,
        $payloadFormId,
        $version,
        $fieldCount
    ): void {
        $calls = [];
        $outcome = $this->updaterForBytes($bytes, $calls)
            ->run('/owned/form.json', null, true);

        $this->assertSame(3, $outcome['status']);
        $this->assertSame('payload-envelope', $outcome['stage']);
        $this->assertSame($payloadFormId, $outcome['payload_form_id']);
        $this->assertSame($version, $outcome['payload_version']);
        $this->assertSame($fieldCount, $outcome['field_count']);
        $this->assertSame($this->emptyDownstreamCalls(), $calls);
    }

    public function invalidEnvelopeProvider(): array
    {
        return [
            'top-level null' => ['null', null, null, null],
            'top-level list' => ['[]', null, null, null],
            'scalar' => ['1', null, null, null],
            'missing form zero' => [
                '{"version":"3.1.2"}',
                null,
                '3.1.2',
                null,
            ],
            'bare form' => [
                '{"id":210,"version":"3.1.2","fields":[]}',
                null,
                '3.1.2',
                null,
            ],
            'form list' => [
                '{"0":[],"version":"3.1.2"}',
                null,
                '3.1.2',
                null,
            ],
            'form scalar' => [
                '{"0":1,"version":"3.1.2"}',
                null,
                '3.1.2',
                null,
            ],
            'form null' => [
                '{"0":null,"version":"3.1.2"}',
                null,
                '3.1.2',
                null,
            ],
            'missing version' => [
                '{"0":{"id":210,"fields":[]}}',
                210,
                null,
                0,
            ],
            'numeric version' => [
                '{"0":{"id":210,"fields":[]},"version":312}',
                210,
                null,
                0,
            ],
            'empty version' => [
                '{"0":{"id":210,"fields":[]},"version":""}',
                210,
                null,
                0,
            ],
            'second form' => [
                '{"0":{"id":210,"fields":[]},"1":{},'
                    . '"version":"3.1.2"}',
                210,
                '3.1.2',
                0,
            ],
        ];
    }

    public function test_missing_fields_is_refused_before_destination(): void
    {
        $calls = ['destination' => 0, 'vendor' => 0];
        $bytes = '{"0":{"id":210},"version":"3.1.2"}';
        $updater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            FormUpdateData::privateMetadata(),
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => static function () use ($bytes): string {
                    return $bytes;
                },
                'get_form' => static function () use (&$calls) {
                    ++$calls['destination'];
                    return false;
                },
                'update_form' => static function () use (&$calls) {
                    ++$calls['vendor'];
                    return true;
                },
            ]
        );
        $outcome = $updater->run('/owned/form.json', null, true);

        $this->assertSame('payload-fields', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertSame(210, $outcome['payload_form_id']);
        $this->assertSame('3.1.2', $outcome['payload_version']);
        $this->assertNull($outcome['field_count']);
        $this->assertSame(['destination' => 0, 'vendor' => 0], $calls);
    }

    /**
     * @dataProvider invalidFieldsProvider
     */
    public function test_rejects_non_list_or_non_object_fields(
        string $fieldsJson,
        $expectedCount
    ): void {
        $bytes = '{"0":{"id":210,"fields":' . $fieldsJson
            . '},"version":"3.1.2"}';
        $calls = [];
        $outcome = $this->updaterForBytes($bytes, $calls)
            ->run('/owned/form.json', null, true);

        $this->assertSame(3, $outcome['status']);
        $this->assertSame('payload-fields', $outcome['stage']);
        $this->assertSame(210, $outcome['payload_form_id']);
        $this->assertSame('3.1.2', $outcome['payload_version']);
        $this->assertSame($expectedCount, $outcome['field_count']);
        $this->assertSame($this->emptyDownstreamCalls(), $calls);
    }

    public function invalidFieldsProvider(): array
    {
        return [
            'empty list' => ['[]', 0],
            'object' => ['{"0":{"id":1,"type":"text"}}', null],
            'scalar' => ['1', null],
            'null' => ['null', null],
            'list item list' => ['[[]]', 1],
            'list item scalar' => ['[1]', 1],
            'list item null' => ['[null]', 1],
        ];
    }

    /**
     * @dataProvider acceptedFieldIdProvider
     */
    public function test_accept_normalized_ids_and_extras(
        $replacementId
    ): void {
        $envelope = $this->validEnvelope();
        foreach ($envelope['0']['fields'] as &$field) {
            if ($field['id'] === 89) {
                $field['id'] = $replacementId;
                break;
            }
        }
        unset($field);
        $envelope['0']['fields'][] = [
            'id' => PHP_INT_MAX,
            'type' => 'future-vendor-type',
            'label' => 'Synthetic extra',
        ];
        $envelope['version'] = "3.1.2-\u{96ea}";

        $outcome = $this->updaterForEnvelope($envelope)
            ->run('/owned/form.json', null, true);

        $this->assertSame('destination-state', $outcome['stage']);
        $this->assertSame(4, $outcome['status']);
        $this->assertSame(210, $outcome['payload_form_id']);
        $this->assertSame("3.1.2-\u{96ea}", $outcome['payload_version']);
        $this->assertSame(
            count($envelope['0']['fields']),
            $outcome['field_count']
        );
    }

    public function acceptedFieldIdProvider(): array
    {
        return [
            'integer' => [89],
            'whole number' => [89.0],
            'canonical string' => ['89'],
        ];
    }

    /**
     * @dataProvider rawAcceptedFieldIdProvider
     */
    public function test_raw_ids_reach_vendor_without_rewriting(
        string $rawId,
        $expectedId,
        bool $append = false
    ): void {
        $bytes = json_encode($this->validEnvelope(), JSON_UNESCAPED_SLASHES);
        $count = 0;
        if ($append) {
            $bytes = preg_replace(
                '/\\]\\},"version":/',
                ',{"id":' . $rawId
                    . ',"type":"future-vendor-type"}]},"version":',
                $bytes,
                1,
                $count
            );
        } else {
            $bytes = preg_replace(
                '/"id":89(?![0-9])/',
                '"id":' . $rawId,
                $bytes,
                1,
                $count
            );
        }
        $this->assertSame(1, $count);
        $observed = null;
        $updater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            FormUpdateData::privateMetadata(),
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => static function () use ($bytes): string {
                    return $bytes;
                },
                'get_form' => function (): array {
                    return $this->validDestination();
                },
                'update_form' => static function (
                    array $payload,
                    int $formId
                ) use (&$observed): bool {
                    $observed = [$payload, $formId];
                    return true;
                },
            ]
        );

        $fixture = FormUpdateOwnedFixture::create('raw');
        $backup = $fixture->reserve('backup.json');
        try {
            $outcome = $updater->run('/owned/form.json', $backup, false);
            $this->assertSame('complete', $outcome['stage']);
            $this->assertSame(0, $outcome['status']);
            $this->assertSame(33, $observed[1]);
            $ids = array_column($observed[0]['fields'], 'id');
            $this->assertContains($expectedId, $ids, '', true);
        } finally {
            $fixture->cleanup();
        }
    }

    public function rawAcceptedFieldIdProvider(): array
    {
        return [
            'integer token' => ['89', 89, false],
            'whole-number token' => ['89.0', 89.0, false],
            'numeric-string token' => ['"89"', '89', false],
            'max integer token' => [
                (string) PHP_INT_MAX,
                PHP_INT_MAX,
                true,
            ],
            'positive-one token' => ['1', 1, true],
        ];
    }

    public function test_same_observers_reach_success_for_controls(): void
    {
        FormUpdateOwnedFixture::run(
            'controls',
            function (FormUpdateOwnedFixture $fixture): void {
                $controls = [
                    'valid full baseline' => json_encode(
                        $this->validEnvelope(),
                        JSON_UNESCAPED_SLASHES
                    ),
                    'valid nonduplicate extra' => preg_replace(
                        '/\]\},"version":/',
                        ',{"id":1,"type":"future-vendor-type"}]},"version":',
                        json_encode(
                            $this->validEnvelope(),
                            JSON_UNESCAPED_SLASHES
                        ),
                        1
                    ),
                ];
                foreach ($controls as $name => $bytes) {
                    $this->assertIsString($bytes);
                    $calls = $this->emptyDownstreamCalls();
                    $backup = $fixture->reserve(
                        str_replace(' ', '-', $name) . '.json'
                    );
                    $updater = new PrivateLessonFormUpdater(
                        $this->resolvedSession(),
                        FormUpdateData::privateMetadata(),
                        $this->countedPipelineSeams(
                            $bytes,
                            $backup,
                            $calls
                        )
                    );

                    $outcome = $updater->run(
                        '/owned/form.json',
                        $backup,
                        false
                    );
                    $fixture->recordCreatedFile($backup);

                    $this->assertSame('complete', $outcome['stage'], $name);
                    $this->assertSame(0, $outcome['status'], $name);
                    $this->assertSame('updated', $outcome['result'], $name);
                    $this->assertSame(
                        [
                            'destination' => 1,
                            'create' => 1,
                            'write' => 1,
                            'flush' => 1,
                            'readback' => 1,
                            'vendor' => 1,
                        ],
                        $calls,
                        $name
                    );
                }
            }
        );
    }

    /**
     * @dataProvider invalidFieldIdProvider
     */
    public function test_rejects_invalid_or_duplicate_field_ids(
        $invalidId,
        bool $append
    ): void {
        $envelope = $this->validEnvelope();
        if ($append) {
            $envelope['0']['fields'][] = [
                'id' => $invalidId,
                'type' => 'text',
            ];
        } else {
            $envelope['0']['fields'][0]['id'] = $invalidId;
        }

        $outcome = $this->updaterForEnvelope($envelope)
            ->run('/owned/form.json', null, true);

        $this->assertSame('payload-fields', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
    }

    public function invalidFieldIdProvider(): array
    {
        return [
            'missing' => [null, false],
            'boolean' => [true, false],
            'zero' => [0, false],
            'negative' => [-1, false],
            'fractional' => [1.5, false],
            'signed string' => ['+1', false],
            'padded string' => [' 1', false],
            'leading zero' => ['01', false],
            'overflow string' => [(string) PHP_INT_MAX . '0', false],
            'normalized duplicate' => ['56', true],
        ];
    }

    /**
     * @dataProvider rawInvalidFieldIdProvider
     */
    public function test_raw_invalid_field_ids_stop_before_downstream_work(
        string $rawId,
        bool $removeId
    ): void {
        $bytes = json_encode(
            $this->validEnvelope(),
            JSON_UNESCAPED_SLASHES
        );
        $this->assertIsString($bytes);

        $replacementCount = 0;
        if ($removeId) {
            $bytes = preg_replace(
                '/"id":89,/',
                '',
                $bytes,
                1,
                $replacementCount
            );
        } else {
            $bytes = preg_replace(
                '/"id":89(?![0-9])/',
                '"id":' . $rawId,
                $bytes,
                1,
                $replacementCount
            );
        }
        $this->assertIsString($bytes);
        $this->assertSame(1, $replacementCount);

        $calls = [
            'destination' => 0,
            'backup' => 0,
            'update' => 0,
        ];
        $updater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            require dirname(__DIR__, 2) . '/build/form/fields_meta.php',
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => static function () use ($bytes): string {
                    return $bytes;
                },
                'get_form' => static function () use (&$calls): array {
                    ++$calls['destination'];
                    return [];
                },
                'create_exclusive' => static function () use (&$calls) {
                    ++$calls['backup'];
                    return false;
                },
                'update_form' => static function () use (&$calls): bool {
                    ++$calls['update'];
                    return false;
                },
            ]
        );

        $outcome = $updater->run(
            '/owned/form.json',
            '/owned/backup.json',
            false
        );

        $this->assertSame('payload-fields', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertSame('refused', $outcome['result']);
        $this->assertSame(
            ['destination' => 0, 'backup' => 0, 'update' => 0],
            $calls
        );
    }

    public function rawInvalidFieldIdProvider(): array
    {
        return [
            'missing raw ID' => ['', true],
            'boolean raw ID' => ['true', false],
            'null raw ID' => ['null', false],
            'zero raw ID' => ['0', false],
            'negative raw ID' => ['-1', false],
            'fractional raw ID' => ['1.5', false],
            'signed raw string ID' => ['"+1"', false],
            'padded raw string ID' => ['" 1"', false],
            'leading-zero raw string ID' => ['"01"', false],
            'nonnumeric raw string ID' => ['"field-89"', false],
            'overflow raw string ID' => [
                '"' . PHP_INT_MAX . '0"',
                false,
            ],
            'overflow raw numeric ID' => [
                '9223372036854775808',
                false,
            ],
        ];
    }

    /**
     * @dataProvider rawDuplicateFieldIdProvider
     */
    public function test_raw_normalized_duplicates_are_terminal(
        string $rawId
    ): void {
        $bytes = json_encode($this->validEnvelope(), JSON_UNESCAPED_SLASHES);
        $this->assertIsString($bytes);
        $count = 0;
        $bytes = preg_replace(
            '/\\]\\},"version":/',
            ',{"id":' . $rawId . ',"type":"text"}]},"version":',
            $bytes,
            1,
            $count
        );
        $this->assertSame(1, $count);
        FormUpdateOwnedFixture::run(
            'duplicate',
            function (FormUpdateOwnedFixture $fixture) use ($bytes): void {
                $calls = $this->emptyDownstreamCalls();
                $backup = $fixture->reserve('backup.json');
                $updater = new PrivateLessonFormUpdater(
                    $this->resolvedSession(),
                    FormUpdateData::privateMetadata(),
                    $this->countedPipelineSeams($bytes, $backup, $calls)
                );
                $outcome = $updater->run(
                    '/owned/form.json',
                    $backup,
                    false
                );

                $this->assertSame('payload-fields', $outcome['stage']);
                $this->assertSame(3, $outcome['status']);
                $this->assertSame('refused', $outcome['result']);
                $this->assertSame(210, $outcome['payload_form_id']);
                $this->assertSame('3.1.2', $outcome['payload_version']);
                $this->assertSame(124, $outcome['field_count']);
                $this->assertSame($this->emptyDownstreamCalls(), $calls);
                $this->assertFileDoesNotExist($backup);
            }
        );
    }

    public function rawDuplicateFieldIdProvider(): array
    {
        return [
            'duplicate integer' => ['89'],
            'duplicate whole number' => ['89.0'],
            'duplicate numeric string' => ['"89"'],
        ];
    }

    /**
     * @dataProvider incompatibleStructureProvider
     */
    public function test_requires_every_declared_id_and_type(
        int $fieldId,
        string $mode
    ): void {
        $envelope = $this->validEnvelope();
        foreach ($envelope['0']['fields'] as $index => $field) {
            if ($field['id'] !== $fieldId) {
                continue;
            }
            if ($mode === 'remove') {
                array_splice($envelope['0']['fields'], $index, 1);
            } elseif ($mode === 'wrong') {
                $envelope['0']['fields'][$index]['type'] = 'wrong-type';
            } elseif ($mode === 'missing-type') {
                unset($envelope['0']['fields'][$index]['type']);
            } elseif ($mode === 'non-string') {
                $envelope['0']['fields'][$index]['type'] = false;
            } else {
                $envelope['0']['fields'][$index]['type'] = '';
            }
            break;
        }

        $calls = [];
        $outcome = $this->updaterForEnvelope($envelope, null, $calls)
            ->run('/owned/form.json', null, true);

        $this->assertSame('payload-structure', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertSame($this->emptyDownstreamCalls(), $calls);
    }

    public function incompatibleStructureProvider(): array
    {
        return [
            'missing field 89' => [89, 'remove'],
            'missing type 89' => [89, 'missing-type'],
            'non-string type 89' => [89, 'non-string'],
            'wrong type 129' => [129, 'wrong'],
            'empty type 136' => [136, 'empty'],
            'wrong type 138' => [138, 'wrong'],
        ];
    }

    /**
     * @dataProvider declaredFieldIntegrityProvider
     */
    public function test_checks_every_declared_field_identity_and_type(
        int $fieldId,
        string $declaredType,
        string $mode
    ): void {
        $envelope = $this->validEnvelope();
        foreach ($envelope['0']['fields'] as $index => $field) {
            if ($field['id'] !== $fieldId) {
                continue;
            }
            if ($mode === 'missing') {
                array_splice($envelope['0']['fields'], $index, 1);
            } else {
                $envelope['0']['fields'][$index]['type']
                    = $declaredType . '-wrong';
            }
            break;
        }

        $calls = [];
        $outcome = $this->updaterForEnvelope($envelope, null, $calls)
            ->run('/owned/form.json', null, true);

        $this->assertSame('payload-structure', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertSame(210, $outcome['payload_form_id']);
        $this->assertSame('3.1.2', $outcome['payload_version']);
        $this->assertSame(
            count($envelope['0']['fields']),
            $outcome['field_count']
        );
        $this->assertSame($this->emptyDownstreamCalls(), $calls);
    }

    public function declaredFieldIntegrityProvider(): array
    {
        $cases = [];
        foreach (FormUpdateData::privateMetadata() as $definition) {
            foreach (['missing', 'wrong-type'] as $mode) {
                $cases[
                    'field ' . $definition['field_id'] . ' ' . $mode
                ] = [
                    $definition['field_id'],
                    $definition['type'],
                    $mode,
                ];
            }
        }
        return $cases;
    }

    public function test_foreign_group_export_is_rejected_by_identity(): void
    {
        $destinationCalls = 0;
        $updater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            FormUpdateData::privateMetadata(),
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/group.json';
                },
                'read_file' => static function (): string {
                    return FormUpdateData::groupExportBytes();
                },
                'get_form' => static function () use (&$destinationCalls) {
                    ++$destinationCalls;
                    return false;
                },
            ]
        );

        $outcome = $updater->run('/owned/group.json', null, true);

        $this->assertSame('payload-structure', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertSame(209, $outcome['payload_form_id']);
        $this->assertSame('3.1.2', $outcome['payload_version']);
        $this->assertSame(230, $outcome['field_count']);
        $this->assertSame(0, $destinationCalls);
    }

    public function test_real_decoder_preserves_payload_values(): void
    {
        $fixture = FormUpdateOwnedFixture::create('values');
        $envelope = $this->validEnvelope();
        $envelope['version'] = "3.1.2-\u{96ea}";
        $envelope['vendor_metadata'] = [
            'revision' => 'release-candidate',
            'sequence' => 7,
        ];
        $envelope['0']['fields'][] = [
            'id' => 9999,
            'type' => 'future-vendor-type',
            'settings' => [
                'enabled' => true,
                'threshold' => 1.25,
                'labels' => ['first', 'second'],
                'emptyObject' => (object) [],
            ],
        ];
        $payload = $fixture->write(
            'payload.json',
            json_encode($envelope, JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->path('backup.json');
        $observed = null;

        try {
            $updater = new PrivateLessonFormUpdater(
                $this->resolvedSession(),
                FormUpdateData::privateMetadata(),
                [
                    'get_form' => function (): array {
                        return $this->validDestination();
                    },
                    'update_form' => static function (
                        array $form,
                        int $formId
                    ) use (&$observed): bool {
                        $observed = [$form, $formId];
                        return true;
                    },
                ]
            );

            $outcome = $updater->run($payload, $backup, false);
            $fixture->recordCreatedFile($backup);

            $this->assertSame('complete', $outcome['stage']);
            $this->assertSame('updated', $outcome['result']);
            $this->assertSame("3.1.2-\u{96ea}", $outcome['payload_version']);
            $this->assertSame(
                count($envelope['0']['fields']),
                $outcome['field_count']
            );
            $this->assertSame(33, $observed[1]);
            $this->assertArrayNotHasKey('vendor_metadata', $observed[0]);
            $settings = $observed[0]['fields'][
                count($observed[0]['fields']) - 1
            ]['settings'];
            $this->assertTrue($settings['enabled']);
            $this->assertSame(1.25, $settings['threshold']);
            $this->assertSame(['first', 'second'], $settings['labels']);
            $this->assertSame([], $settings['emptyObject']);
        } finally {
            $fixture->cleanup();
        }
    }

    /**
     * @dataProvider malformedMetadataProvider
     */
    public function test_malformed_declaration_fails_closed(
        string $mode
    ): void {
        $metadata = FormUpdateData::privateMetadata();
        $key = array_key_first($metadata);
        if ($mode === 'empty') {
            $metadata = [];
        } elseif ($mode === 'nonarray') {
            $metadata[$key] = 'bad';
        } elseif ($mode === 'id-zero') {
            $metadata[$key]['field_id'] = 0;
        } elseif ($mode === 'missing-type') {
            unset($metadata[$key]['type']);
        } elseif ($mode === 'empty-type') {
            $metadata[$key]['type'] = '';
        } elseif ($mode === 'non-string-type') {
            $metadata[$key]['type'] = false;
        } elseif ($mode === 'duplicate') {
            $metadata['duplicate'] = $metadata[$key];
        }
        $calls = ['destination' => 0, 'vendor' => 0];
        $bytes = json_encode($this->validEnvelope(), JSON_UNESCAPED_SLASHES);
        $updater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            $metadata,
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => static function () use ($bytes): string {
                    return $bytes;
                },
                'get_form' => static function () use (&$calls) {
                    ++$calls['destination'];
                    return false;
                },
                'update_form' => static function () use (&$calls) {
                    ++$calls['vendor'];
                    return true;
                },
            ]
        );
        $outcome = $updater->run('/owned/form.json', null, true);

        $this->assertSame('payload-structure', $outcome['stage']);
        $this->assertSame(3, $outcome['status']);
        $this->assertSame(['destination' => 0, 'vendor' => 0], $calls);
    }

    public function malformedMetadataProvider(): array
    {
        return [
            'empty declaration' => ['empty'],
            'nonarray present entry' => ['nonarray'],
            'unusable present ID' => ['id-zero'],
            'missing present type' => ['missing-type'],
            'empty present type' => ['empty-type'],
            'non-string present type' => ['non-string-type'],
            'duplicate present declaration' => ['duplicate'],
        ];
    }

    /**
     * @dataProvider destinationRefusalProvider
     */
    public function test_refuse_missing_or_trashed_destination(
        $storedForm
    ): void {
        \GFAPI::reset();
        $backupCalls = [];
        if ($storedForm !== null) {
            \GFAPI::$forms_by_id[33] = $storedForm;
        }

        $outcome = $this->updaterWithDefaultGf(
            $this->validEnvelope(),
            $this->recordingBackupSeams($backupCalls)
        )->run('/owned/form.json', '/owned/unused-backup.json', false);

        $this->assertSame('destination-state', $outcome['stage']);
        $this->assertSame(4, $outcome['status']);
        $this->assertSame([33], \GFAPI::$get_form_calls);
        $this->assertSame([], \GFAPI::$write_calls);
        $this->assertSame([], $backupCalls);
        $this->assertNull($outcome['backup_path']);
    }

    public function destinationRefusalProvider(): array
    {
        return [
            'absent' => [null],
            'trash boolean' => [
                ['id' => 33, 'is_trash' => true],
            ],
            'trash integer' => [
                ['id' => 33, 'is_trash' => 1],
            ],
            'trash string' => [
                ['id' => 33, 'is_trash' => '1'],
            ],
        ];
    }

    /**
     * @dataProvider destinationReadFailureProvider
     */
    public function test_destination_read_failures_are_terminal(
        string $mode
    ): void {
        $calls = ['destination' => 0, 'backup' => 0, 'vendor' => 0];
        $updater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            FormUpdateData::privateMetadata(),
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => function (): string {
                    return json_encode(
                        $this->validEnvelope(),
                        JSON_UNESCAPED_SLASHES
                    );
                },
                'get_form' => static function () use ($mode, &$calls) {
                    ++$calls['destination'];
                    if ($mode === 'throw') {
                        throw new \RuntimeException(
                            'synthetic-secret-destination-marker'
                        );
                    }
                    if ($mode === 'wp-error') {
                        return new \WP_Error('synthetic', 'secret marker');
                    }
                    if ($mode === 'string') {
                        return 'not-a-form';
                    }
                    if ($mode === 'false') {
                        return false;
                    }
                    return null;
                },
                'create_exclusive' => static function () use (&$calls) {
                    ++$calls['backup'];
                    return false;
                },
                'update_form' => static function () use (&$calls): bool {
                    ++$calls['vendor'];
                    return true;
                },
            ]
        );
        $outcome = $updater->run(
            '/owned/form.json',
            '/owned/backup.json',
            false
        );

        $this->assertSame('destination-state', $outcome['stage']);
        $this->assertSame(4, $outcome['status']);
        $this->assertSame('refused', $outcome['result']);
        $this->assertSame(210, $outcome['payload_form_id']);
        $this->assertSame('3.1.2', $outcome['payload_version']);
        $this->assertSame(123, $outcome['field_count']);
        $this->assertNull($outcome['backup_path']);
        $this->assertStringNotContainsString(
            'synthetic-secret',
            $outcome['diagnostic']
        );
        $this->assertSame(
            ['destination' => 1, 'backup' => 0, 'vendor' => 0],
            $calls
        );
    }

    public function destinationReadFailureProvider(): array
    {
        return [
            'false' => ['false'],
            'null' => ['null'],
            'non-array' => ['string'],
            'WP_Error' => ['wp-error'],
            'exception' => ['throw'],
        ];
    }

    public function test_inactive_dry_run_is_validated_without_writes(): void
    {
        \GFAPI::reset();
        $fixture = FormUpdateOwnedFixture::create('dry-run');
        $backup = $fixture->write('existing-backup.json', 'sentinel');
        \GFAPI::$forms_by_id[33] = [
            'id' => 33,
            'is_active' => false,
            'is_trash' => false,
            'title' => 'Current destination',
            'fields' => [],
        ];
        $storedBefore = unserialize(serialize(\GFAPI::$forms_by_id));
        $backupCalls = [];
        $updater = $this->updaterWithDefaultGf(
            $this->validEnvelope(),
            $this->recordingBackupSeams($backupCalls)
        );

        try {
            $outcome = $updater->run('/owned/form.json', $backup, true);

            $this->assertSame(0, $outcome['status']);
            $this->assertSame('complete', $outcome['stage']);
            $this->assertSame('validated', $outcome['result']);
            $this->assertSame(33, $outcome['form_id']);
            $this->assertNull($outcome['backup_path']);
            $this->assertTrue($outcome['dry_run']);
            $this->assertSame([33], \GFAPI::$get_form_calls);
            $this->assertSame([], \GFAPI::$write_calls);
            $this->assertSame([], $backupCalls);
            $this->assertSame('sentinel', file_get_contents($backup));
            $this->assertSame($storedBefore, \GFAPI::$forms_by_id);
        } finally {
            $fixture->cleanup();
        }
    }

    /**
     * @dataProvider inertDryRunBackupProvider
     */
    public function test_inactive_states_ignore_backup_inputs(
        $inactiveValue,
        string $backupMode
    ): void {
        \GFAPI::reset();
        $fixture = FormUpdateOwnedFixture::create('matrix');
        $backup = null;
        if ($backupMode === 'empty') {
            $backup = '';
        } elseif ($backupMode === 'existing') {
            $backup = $fixture->write('existing.json', 'sentinel');
        } elseif ($backupMode === 'url') {
            $backup = 'https://example.invalid/backup.json';
        }
        \GFAPI::$forms_by_id[33] = [
            'id' => 33,
            'is_active' => $inactiveValue,
            'is_trash' => 0,
            'title' => 'Inactive destination',
            'fields' => [],
        ];
        $before = unserialize(serialize(\GFAPI::$forms_by_id));
        $backupCalls = [];

        try {
            $outcome = $this->updaterWithDefaultGf(
                $this->validEnvelope(),
                $this->recordingBackupSeams($backupCalls)
            )->run('/owned/form.json', $backup, true);

            $this->assertSame('complete', $outcome['stage']);
            $this->assertSame(0, $outcome['status']);
            $this->assertSame('validated', $outcome['result']);
            $this->assertNull($outcome['backup_path']);
            $this->assertTrue($outcome['dry_run']);
            $this->assertSame([33], \GFAPI::$get_form_calls);
            $this->assertSame([], \GFAPI::$write_calls);
            $this->assertSame([], $backupCalls);
            $this->assertSame($before, \GFAPI::$forms_by_id);
            if ($backupMode === 'existing') {
                $this->assertSame('sentinel', file_get_contents($backup));
            }
        } finally {
            $fixture->cleanup();
        }
    }

    public function inertDryRunBackupProvider(): array
    {
        $cases = [];
        foreach ([false, 0] as $inactiveValue) {
            foreach (['absent', 'empty', 'existing', 'url'] as $mode) {
                $cases[
                    'inactive ' . var_export($inactiveValue, true)
                        . ' backup ' . $mode
                ] = [$inactiveValue, $mode];
            }
        }
        return $cases;
    }

    public function test_unit_gfapi_double_returns_copies_and_resets(): void
    {
        \GFAPI::reset();
        \GFAPI::$forms_by_id[33] = [
            'id' => 33,
            'title' => 'Original',
        ];
        \GFAPI::$forms_by_id[41] = [
            'id' => 41,
            'title' => 'Second store entry',
        ];

        $copy = \GFAPI::get_form(33);
        $copy['title'] = 'Changed locally';

        $this->assertSame('Original', \GFAPI::$forms_by_id[33]['title']);
        $this->assertSame([33], \GFAPI::$get_form_calls);

        \GFAPI::$update_form_result = false;
        \GFAPI::$partial_update_form = [
            'id' => 33,
            'title' => 'Partial calibration',
        ];
        $this->assertFalse(\GFAPI::update_form(['id' => 210], 33));
        $this->assertSame(
            'Partial calibration',
            \GFAPI::$forms_by_id[33]['title']
        );
        $this->assertSame(
            'Second store entry',
            \GFAPI::$forms_by_id[41]['title']
        );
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

    /**
     * @dataProvider invalidBackupProvider
     */
    public function test_preimage_create_refuses_unusable_paths(
        string $backupPath
    ): void {
        $updates = 0;
        $updater = $this->mutatingUpdater(
            $this->validDestination(),
            [
                'update_form' => static function () use (&$updates) {
                    ++$updates;
                    return true;
                },
            ]
        );

        $outcome = $updater->run(
            '/owned/form.json',
            $backupPath,
            false
        );

        $this->assertSame('preimage-create', $outcome['stage']);
        $this->assertSame(4, $outcome['status']);
        $this->assertNull($outcome['backup_path']);
        $this->assertSame(0, $updates);
    }

    public function invalidBackupProvider(): array
    {
        return [
            'empty' => [''],
            'URL' => ['https://example.invalid/backup.json'],
            'wrapper' => ['php://temp'],
            'missing parent' => [
                '/definitely/missing/private-form/backup.json',
            ],
        ];
    }

    public function test_existing_backup_is_not_overwritten(): void
    {
        $path = $this->ownedPath('existing-backup.json');
        file_put_contents($path, 'sentinel');
        try {
            $outcome = $this->mutatingUpdater($this->validDestination())
                ->run('/owned/form.json', $path, false);

            $this->assertSame('preimage-create', $outcome['stage']);
            $this->assertSame('sentinel', file_get_contents($path));
            $this->assertNull($outcome['backup_path']);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function test_directories_and_symlinks_are_not_overwritten(): void
    {
        FormUpdateOwnedFixture::run(
            'path-kinds',
            function (FormUpdateOwnedFixture $fixture): void {
                $directory = $fixture->directory('existing-directory');
                $sentinel = $fixture->write('sentinel.json', 'sentinel');
                $symlink = $fixture->symlink(
                    'sentinel-link.json',
                    $sentinel
                );
                $danglingTarget = $fixture->path('missing-target.json');
                $dangling = $fixture->symlink(
                    'dangling-link.json',
                    $danglingTarget
                );
                $updates = 0;
                foreach ([
                    'directory' => $directory,
                    'symlink' => $symlink,
                    'dangling-symlink' => $dangling,
                ] as $name => $path) {
                    $outcome = $this->mutatingUpdater(
                        $this->validDestination(),
                        [
                            'update_form' => static function () use (
                                &$updates
                            ): bool {
                                ++$updates;
                                return true;
                            },
                        ]
                    )->run('/owned/form.json', $path, false);

                    $this->assertSame(
                        'preimage-create',
                        $outcome['stage'],
                        $name
                    );
                    $this->assertSame(4, $outcome['status'], $name);
                    $this->assertNull($outcome['backup_path'], $name);
                }
                $this->assertDirectoryExists($directory);
                $this->assertTrue(is_link($symlink));
                $this->assertTrue(is_link($dangling));
                $this->assertSame('sentinel', file_get_contents($sentinel));
                $this->assertFileDoesNotExist($danglingTarget);
                $this->assertSame(0, $updates);
            }
        );
    }

    public function test_competing_creator_wins_exclusive_open(): void
    {
        $path = $this->ownedPath('raced-backup.json');
        $updates = 0;
        $updater = $this->mutatingUpdater(
            $this->validDestination(),
            [
                'create_exclusive' => static function () use ($path) {
                    file_put_contents($path, 'competitor');
                    return @fopen($path, 'xb');
                },
                'update_form' => static function () use (&$updates): bool {
                    ++$updates;
                    return true;
                },
            ]
        );

        $outcome = $updater->run('/owned/form.json', $path, false);

        try {
            $this->assertSame('preimage-create', $outcome['stage']);
            $this->assertSame(4, $outcome['status']);
            $this->assertNull($outcome['backup_path']);
            $this->assertSame('competitor', file_get_contents($path));
            $this->assertSame(0, $updates);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function test_create_precedes_unencodable_preimage(): void
    {
        $fixture = FormUpdateOwnedFixture::create('precedence');
        $path = $fixture->write('existing.json', 'competitor');
        $destination = $this->validDestination();
        $destination['title'] = "\xB1";
        $updates = 0;

        try {
            $outcome = $this->mutatingUpdater(
                $destination,
                [
                    'update_form' => static function () use (&$updates): bool {
                        ++$updates;
                        return true;
                    },
                ]
            )->run('/owned/form.json', $path, false);

            $this->assertSame('preimage-create', $outcome['stage']);
            $this->assertSame(4, $outcome['status']);
            $this->assertNull($outcome['backup_path']);
            $this->assertSame('competitor', file_get_contents($path));
            $this->assertSame(0, $updates);
        } finally {
            $fixture->cleanup();
        }
    }

    /**
     * @dataProvider encodingFailureProvider
     */
    public function test_encoding_failure_retains_incomplete_file(
        string $mode
    ): void
    {
        $path = $this->ownedPath('encoding-failure.json');
        $destination = $this->validDestination();
        if ($mode === 'invalid-utf8') {
            $destination['title'] = "\xB1";
        } elseif ($mode === 'nonfinite') {
            $destination['synthetic_nonfinite'] = INF;
        } else {
            $recursive = ['marker' => 'recursive'];
            $recursive['self'] = &$recursive;
            $destination['synthetic_recursive'] = &$recursive;
        }
        $updates = 0;
        $outcome = $this->mutatingUpdater(
            $destination,
            [
                'update_form' => static function () use (&$updates): bool {
                    ++$updates;
                    return true;
                },
            ]
        )
            ->run('/owned/form.json', $path, false);

        try {
            $this->assertSame('preimage-write', $outcome['stage']);
            $this->assertSame(4, $outcome['status']);
            $this->assertNull($outcome['backup_path']);
            $this->assertFileExists($path);
            $this->assertSame('', file_get_contents($path));
            $this->assertSame(0, $updates);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function encodingFailureProvider(): array
    {
        return [
            'invalid UTF-8' => ['invalid-utf8'],
            'nonfinite value' => ['nonfinite'],
            'recursive value' => ['recursive'],
        ];
    }

    /**
     * @dataProvider writeBarrierFailureProvider
     */
    public function test_write_and_close_failures_stop_pipeline(
        string $failedSeam
    ): void {
        FormUpdateOwnedFixture::run(
            'seam-' . $failedSeam,
            function (FormUpdateOwnedFixture $fixture) use (
                $failedSeam
            ): void {
                $calls = [];
                $handle = null;
                $backup = $fixture->reserve('backup.json');
                $expected = FormUpdateData::preimageABytes();
                $seams = [
                    'create_exclusive' => static function (
                        string $path
                    ) use (&$handle, &$calls) {
                        $calls[] = 'create';
                        $handle = fopen($path, 'xb');
                        return $handle;
                    },
                    'write_all' => static function (
                        $stream,
                        string $bytes
                    ) use ($failedSeam, &$calls): bool {
                        $calls[] = 'write';
                        if ($failedSeam === 'write_all') {
                            return false;
                        }
                        return fwrite($stream, $bytes) === strlen($bytes);
                    },
                    'flush_close' => static function (
                        $stream
                    ) use ($failedSeam, &$calls): bool {
                        $calls[] = 'flush_close';
                        if ($failedSeam === 'flush-false') {
                            return false;
                        }
                        if ($failedSeam === 'flush-throw') {
                            throw new \RuntimeException(
                                'Synthetic flush failure.'
                            );
                        }
                        $flushed = fflush($stream);
                        $closed = fclose($stream);
                        if ($failedSeam === 'close-throw') {
                            throw new \RuntimeException(
                                'Synthetic close failure.'
                            );
                        }
                        if ($failedSeam === 'close-false') {
                            return false;
                        }
                        return $flushed && $closed;
                    },
                    'read_back' => static function () use (&$calls): string {
                        $calls[] = 'read_back';
                        return '';
                    },
                    'update_form' => static function () use (&$calls) {
                        $calls[] = 'update';
                        return true;
                    },
                ];

                $outcome = $this->mutatingUpdater(
                    $this->validDestination(),
                    $seams
                )->run('/owned/form.json', $backup, false);
                $fixture->recordCreatedFile($backup);
                if (is_resource($handle)) {
                    fclose($handle);
                }

                $this->assertSame('preimage-write', $outcome['stage']);
                $this->assertSame(4, $outcome['status']);
                $this->assertNull($outcome['backup_path']);
                $this->assertNotContains('read_back', $calls);
                $this->assertNotContains('update', $calls);
                if ($failedSeam !== 'write_all') {
                    $this->assertSame($expected, file_get_contents($backup));
                }
            }
        );
    }

    public function writeBarrierFailureProvider(): array
    {
        return [
            'write failure' => ['write_all'],
            'flush false' => ['flush-false'],
            'flush throw' => ['flush-throw'],
            'close false substitution' => ['close-false'],
            'close throw substitution' => ['close-throw'],
        ];
    }

    /**
     * @dataProvider readbackFailureProvider
     */
    public function test_readback_requires_exact_bytes(
        string $mode
    ): void
    {
        $fixture = FormUpdateOwnedFixture::create('readback');
        $backup = $fixture->reserve('backup.json');
        $expected = FormUpdateData::preimageABytes();
        $updates = 0;
        try {
            $outcome = $this->mutatingUpdater(
                $this->validDestination(),
                [
                    'read_back' => static function () use (
                        $mode,
                        $expected
                    ) {
                        if ($mode === 'failure') {
                            return false;
                        }
                        if ($mode === 'throw') {
                            throw new \RuntimeException(
                                'Synthetic readback failure.'
                            );
                        }
                        if ($mode === 'short') {
                            return substr($expected, 0, -1);
                        }
                        if ($mode === 'mismatch') {
                            return 'X' . substr($expected, 1);
                        }
                        return $expected;
                    },
                    'update_form' => static function () use (
                        &$updates
                    ): bool {
                        ++$updates;
                        return false;
                    },
                ]
            )->run('/owned/form.json', $backup, false);

            $this->assertFileExists($backup);
            $this->assertSame($expected, file_get_contents($backup));
            if ($mode === 'match') {
                $this->assertSame('vendor-update', $outcome['stage']);
                $this->assertSame(5, $outcome['status']);
                $this->assertSame($backup, $outcome['backup_path']);
                $this->assertSame(1, $updates);
            } else {
                $this->assertSame('preimage-readback', $outcome['stage']);
                $this->assertSame(4, $outcome['status']);
                $this->assertNull($outcome['backup_path']);
                $this->assertSame(0, $updates);
            }
        } finally {
            $fixture->cleanup();
        }
    }

    public function readbackFailureProvider(): array
    {
        return [
            'readback failure' => ['failure'],
            'readback throw' => ['throw'],
            'shortened bytes' => ['short'],
            'one-byte mismatch' => ['mismatch'],
            'exact match control' => ['match'],
        ];
    }

    /**
     * @dataProvider preimageValidationProvider
     */
    public function test_preimage_is_revalidated_structurally(
        string $mode
    ): void
    {
        $path = $this->ownedPath('invalid-preimage.json');
        $destination = $this->validDestination();
        if ($mode === 'missing-field') {
            array_pop($destination['fields']);
        } elseif ($mode === 'conflicting-type') {
            $destination['fields'][0]['type'] = 'conflicting-type';
        } else {
            $destination['fields'] = ['invalid-shape'];
        }
        $updates = 0;
        $outcome = $this->mutatingUpdater(
            $destination,
            [
                'update_form' => static function () use (&$updates): bool {
                    ++$updates;
                    return true;
                },
            ]
        )
            ->run('/owned/form.json', $path, false);

        try {
            $this->assertSame('preimage-validation', $outcome['stage']);
            $this->assertSame(4, $outcome['status']);
            $this->assertNull($outcome['backup_path']);
            $this->assertFileExists($path);
            $this->assertSame(0, $updates);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function preimageValidationProvider(): array
    {
        return [
            'missing declared field' => ['missing-field'],
            'conflicting declared type' => ['conflicting-type'],
            'invalid fields shape' => ['invalid-fields-shape'],
        ];
    }

    public function test_verified_preimage_precedes_vendor_attempt(): void
    {
        $path = $this->ownedPath('verified-preimage.json');
        $observed = null;
        $destination = $this->validDestination();
        $outcome = $this->mutatingUpdater(
            $destination,
            [
                'update_form' => static function (
                    array $form,
                    int $formId
                ) use ($path, &$observed) {
                    $observed = [
                        'form' => $form,
                        'form_id' => $formId,
                        'backup' => file_get_contents($path),
                    ];
                    return false;
                },
            ]
        )->run('/owned/form.json', $path, false);

        try {
            $expected = FormUpdateData::preimageABytes();
            $this->assertSame($expected, $observed['backup']);
            $this->assertSame(33, $observed['form_id']);
            $this->assertSame('vendor-update', $outcome['stage']);
            $this->assertSame($path, $outcome['backup_path']);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    /**
     * @dataProvider defaultWriterProvider
     */
    public function test_default_writer_handles_short_and_failed_writes(
        string $mode,
        int $expectedStatus
    ): void {
        $fixture = FormUpdateOwnedFixture::create('writer');
        $backup = $fixture->path('backup.json');
        $updates = 0;
        $updater = $this->mutatingUpdater(
            $this->validDestination(),
            [
                'create_exclusive' => static function () use (
                    $backup,
                    $mode
                ) {
                    return FormUpdateChunkedStream::open($backup, $mode);
                },
                'update_form' => static function () use (&$updates): bool {
                    ++$updates;
                    return true;
                },
            ]
        );

        try {
            $outcome = $updater->run('/owned/form.json', $backup, false);
            $fixture->recordCreatedFile($backup);

            $this->assertSame($expectedStatus, $outcome['status']);
            $this->assertSame(
                $expectedStatus === 0 ? 'complete' : 'preimage-write',
                $outcome['stage']
            );
            $this->assertSame(
                $expectedStatus === 0 ? $backup : null,
                $outcome['backup_path']
            );
            $this->assertSame($expectedStatus === 0 ? 1 : 0, $updates);
            $backupBytes = file_get_contents($backup);
            if ($expectedStatus === 0) {
                $this->assertSame(
                    FormUpdateData::preimageABytes(),
                    $backupBytes
                );
            } else {
                $this->assertNotSame('', $backupBytes);
                $this->assertSame(
                    $backupBytes,
                    substr(
                        FormUpdateData::preimageABytes(),
                        0,
                        strlen($backupBytes)
                    )
                );
            }
            $this->assertSame('create', FormUpdateChunkedStream::events()[0]);
            $this->assertGreaterThan(
                1,
                count(array_filter(
                    FormUpdateChunkedStream::events(),
                    static function (string $event): bool {
                        return $event === 'write';
                    }
                ))
            );
        } finally {
            $fixture->cleanup();
        }
    }

    public function defaultWriterProvider(): array
    {
        return [
            'short writes complete' => ['short', 0],
            'zero after prefix' => ['zero', 4],
            'false after prefix' => ['false', 4],
            'throw after prefix' => ['throw', 4],
        ];
    }

    public function test_update_explicit_resolved_destination_once(): void
    {
        \GFAPI::reset();
        \GFAPI::$forms_by_id[33] = $this->validDestination();
        \GFAPI::$forms_by_id[210] = [
            'id' => 210,
            'title' => 'Unrelated embedded-ID form',
        ];
        $path = $this->ownedPath('successful-update.json');
        $updater = $this->updaterWithDefaultGf($this->validEnvelope());

        $outcome = $updater->run('/owned/form.json', $path, false);

        try {
            $this->assertSame(0, $outcome['status']);
            $this->assertSame('complete', $outcome['stage']);
            $this->assertSame('updated', $outcome['result']);
            $this->assertSame(33, $outcome['form_id']);
            $this->assertSame(210, $outcome['payload_form_id']);
            $this->assertSame($path, $outcome['backup_path']);
            $this->assertSame([33], \GFAPI::$get_form_calls);
            $this->assertCount(1, \GFAPI::$write_calls);
            $this->assertSame(
                33,
                \GFAPI::$write_calls[0]['args'][1]
            );
            $this->assertSame(
                210,
                \GFAPI::$write_calls[0]['args'][0]['id']
            );
            $this->assertSame(33, \GFAPI::$forms_by_id[33]['id']);
            $this->assertSame(
                'Unrelated embedded-ID form',
                \GFAPI::$forms_by_id[210]['title']
            );
            $this->assertCount(1, \GFAPI::$get_form_calls);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    /**
     * @dataProvider payloadIdentityProvider
     */
    public function test_payload_identity_never_selects_destination(
        int $resolvedId,
        string $embeddedMode,
        $expectedPayloadId
    ): void {
        \GFAPI::reset();
        $fixture = FormUpdateOwnedFixture::create('identity');
        $envelope = $this->validEnvelope();
        if ($embeddedMode === 'missing') {
            unset($envelope['0']['id']);
        } elseif ($embeddedMode === 'invalid') {
            $envelope['0']['id'] = 'not-an-id';
        } elseif ($embeddedMode === 'equal') {
            $envelope['0']['id'] = $resolvedId;
        }
        $expectedPayload = $envelope['0'];
        $payload = $fixture->write(
            'payload.json',
            json_encode($envelope, JSON_UNESCAPED_SLASHES)
        );
        $backup = $fixture->path('backup.json');
        $session = new FormUpdaterSession([
            'form_id' => $resolvedId,
            'source' => 'saved-option',
        ]);
        \GFAPI::$forms_by_id[$resolvedId] = $this->validDestination();
        \GFAPI::$forms_by_id[$resolvedId]['id'] = $resolvedId;
        \GFAPI::$forms_by_id[210] = [
            'id' => 210,
            'title' => 'Embedded-ID sentinel',
        ];
        $updater = new PrivateLessonFormUpdater(
            $session,
            FormUpdateData::privateMetadata()
        );

        try {
            $outcome = $updater->run($payload, $backup, false);
            $fixture->recordCreatedFile($backup);

            $this->assertSame(0, $outcome['status']);
            $this->assertSame($resolvedId, $outcome['form_id']);
            $this->assertSame($expectedPayloadId, $outcome['payload_form_id']);
            $this->assertSame(1, $session->calls);
            $this->assertSame([$resolvedId], \GFAPI::$get_form_calls);
            $this->assertCount(1, \GFAPI::$write_calls);
            $this->assertSame(
                $expectedPayload,
                \GFAPI::$write_calls[0]['args'][0]
            );
            $this->assertSame(
                array_key_exists('id', $expectedPayload),
                array_key_exists('id', \GFAPI::$write_calls[0]['args'][0])
            );
            $this->assertSame(
                $resolvedId,
                \GFAPI::$write_calls[0]['args'][1]
            );
            $this->assertSame(
                $resolvedId,
                \GFAPI::$forms_by_id[$resolvedId]['id']
            );
            if ($resolvedId !== 210) {
                $this->assertSame(
                    'Embedded-ID sentinel',
                    \GFAPI::$forms_by_id[210]['title']
                );
            }
        } finally {
            $fixture->cleanup();
        }
    }

    public function payloadIdentityProvider(): array
    {
        return [
            'embedded differs' => [33, 'different', 210],
            'embedded equals' => [33, 'equal', 33],
            'embedded missing' => [33, 'missing', null],
            'embedded invalid' => [33, 'invalid', null],
            'alternate resolved destination' => [41, 'different', 210],
        ];
    }

    /**
     * @dataProvider vendorFailureProvider
     */
    public function test_non_true_or_throwing_vendor_result_fails_once(
        string $mode,
        $value
    ): void {
        $path = $this->ownedPath('vendor-failure.json');
        $calls = 0;
        $updater = $this->mutatingUpdater(
            $this->validDestination(),
            [
                'update_form' => static function () use (
                    $mode,
                    $value,
                    &$calls
                ) {
                    ++$calls;
                    if ($mode === 'throw') {
                        throw $value;
                    }
                    return $value;
                },
            ]
        );

        $outcome = $updater->run('/owned/form.json', $path, false);

        try {
            $this->assertSame(5, $outcome['status']);
            $this->assertSame('vendor-update', $outcome['stage']);
            $this->assertSame('failed', $outcome['result']);
            $this->assertSame($path, $outcome['backup_path']);
            $this->assertSame(1, $calls);
            $this->assertFileExists($path);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function vendorFailureProvider(): array
    {
        return [
            'false' => ['return', false],
            'null' => ['return', null],
            'zero' => ['return', 0],
            'one is not true' => ['return', 1],
            'string true' => ['return', 'true'],
            'array' => ['return', []],
            'WP_Error' => [
                'return',
                new \WP_Error('synthetic', 'synthetic-leak-marker'),
            ],
            'exception' => [
                'throw',
                new \RuntimeException('synthetic-leak-marker'),
            ],
            'error' => [
                'throw',
                new \Error('synthetic-leak-marker'),
            ],
        ];
    }

    public function test_partial_vendor_failure_is_not_corrected(): void
    {
        \GFAPI::reset();
        \GFAPI::$forms_by_id[33] = $this->validDestination();
        \GFAPI::$partial_update_form = [
            'id' => 33,
            'title' => 'Partially modified',
            'fields' => $this->validDestination()['fields'],
        ];
        \GFAPI::$update_form_result = new \WP_Error(
            'partial',
            'synthetic-leak-marker'
        );
        $path = $this->ownedPath('partial-failure.json');
        $outcome = $this->updaterWithDefaultGf($this->validEnvelope())
            ->run('/owned/form.json', $path, false);

        try {
            $this->assertSame(5, $outcome['status']);
            $this->assertSame('failed', $outcome['result']);
            $this->assertSame(
                'Partially modified',
                \GFAPI::$forms_by_id[33]['title']
            );
            $this->assertCount(1, \GFAPI::$write_calls);
            $this->assertCount(1, \GFAPI::$get_form_calls);
            $this->assertFileExists($path);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function test_same_backup_path_refuses_second_attempt(): void
    {
        \GFAPI::reset();
        \GFAPI::$forms_by_id[33] = $this->validDestination();
        $path = $this->ownedPath('single-use-backup.json');
        $updater = $this->updaterWithDefaultGf($this->validEnvelope());

        $first = $updater->run('/owned/form.json', $path, false);
        $digest = hash_file('sha256', $path);
        $afterFirst = unserialize(serialize(\GFAPI::$forms_by_id));
        $attemptsAfterFirst = count(\GFAPI::$write_calls);
        $second = $updater->run('/owned/form.json', $path, false);

        try {
            $this->assertSame(0, $first['status']);
            $this->assertSame('preimage-create', $second['stage']);
            $this->assertSame(4, $second['status']);
            $this->assertSame('refused', $second['result']);
            $this->assertNull($second['backup_path']);
            $this->assertSame($digest, hash_file('sha256', $path));
            $this->assertSame($afterFirst, \GFAPI::$forms_by_id);
            $this->assertSame($attemptsAfterFirst, count(\GFAPI::$write_calls));
            $this->assertSame(1, $attemptsAfterFirst);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function test_fresh_backups_preserve_canonical_idempotency(): void
    {
        \GFAPI::reset();
        \GFAPI::$forms_by_id[33] = $this->validDestination();
        $firstPath = $this->ownedPath('first-idempotent.json');
        $secondPath = $this->ownedPath('second-idempotent.json');
        $updater = $this->updaterWithDefaultGf($this->validEnvelope());

        $first = $updater->run('/owned/form.json', $firstPath, false);
        $afterFirst = unserialize(serialize(\GFAPI::$forms_by_id[33]));
        $second = $updater->run('/owned/form.json', $secondPath, false);
        $afterSecond = unserialize(serialize(\GFAPI::$forms_by_id[33]));
        $expected = $this->validEnvelope()['0'];
        $expected['id'] = 33;

        try {
            $this->assertSame(0, $first['status']);
            $this->assertSame(0, $second['status']);
            $this->assertSame(
                $this->canonicalForm($expected),
                $this->canonicalForm($afterFirst)
            );
            $this->assertSame(
                $this->canonicalForm($expected),
                $this->canonicalForm($afterSecond)
            );
            $this->assertSame(
                $this->canonicalForm($afterFirst),
                $this->canonicalForm($afterSecond)
            );
            $this->assertCount(2, \GFAPI::$write_calls);
            $reorderedMap = array_reverse($afterSecond, true);
            $this->assertSame(
                $this->canonicalForm($afterSecond),
                $this->canonicalForm($reorderedMap)
            );
            $changedList = $afterSecond;
            $changedList['fields'] = array_reverse($changedList['fields']);
            $this->assertNotSame(
                $this->canonicalForm($afterSecond),
                $this->canonicalForm($changedList)
            );
            foreach (['id', 'title', 'fields'] as $key) {
                $changed = $afterSecond;
                $changed[$key] = $key === 'id'
                    ? (string) $changed[$key]
                    : ($key === 'fields' ? [] : 'Changed title');
                $this->assertNotSame(
                    $this->canonicalForm($afterSecond),
                    $this->canonicalForm($changed)
                );
            }
            $notificationChanged = $afterSecond;
            $notificationChanged['notifications'] = [
                ['id' => 'n1', 'to' => 'changed@example.invalid'],
            ];
            $this->assertNotSame(
                $this->canonicalForm($afterSecond),
                $this->canonicalForm($notificationChanged)
            );
            $nestedLeft = $afterSecond;
            $nestedLeft['notifications'] = [
                ['id' => 'n1', 'date_updated' => 'left'],
            ];
            $nestedRight = $afterSecond;
            $nestedRight['notifications'] = [
                ['id' => 'n1', 'date_updated' => 'right'],
            ];
            $this->assertNotSame(
                $this->canonicalForm($nestedLeft),
                $this->canonicalForm($nestedRight)
            );
            $changedExcluded = $afterSecond;
            $changedExcluded['date_updated'] = 'later';
            $changedExcluded['date_created'] = 'earlier';
            $changedExcluded['version'] = 'vendor-transient';
            $this->assertSame(
                $this->canonicalForm($afterSecond),
                $this->canonicalForm($changedExcluded)
            );
        } finally {
            unlink($firstPath);
            unlink($secondPath);
            $this->removeOwnedDirectory();
        }
    }

    public function test_verified_backup_can_restore_with_fresh_preimage(): void
    {
        \GFAPI::reset();
        $original = $this->validDestination();
        $original['title'] = 'Original';
        \GFAPI::$forms_by_id[33] = $original;
        $firstPath = $this->ownedPath('before-update.json');
        $restorePath = $this->ownedPath('before-restore.json');
        $updater = $this->updaterWithDefaultGf($this->validEnvelope());

        $first = $updater->run('/owned/form.json', $firstPath, false);
        $restoreUpdater = new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            require dirname(__DIR__, 2) . '/build/form/fields_meta.php'
        );
        $restored = $restoreUpdater->run($firstPath, $restorePath, false);

        try {
            $this->assertSame(0, $first['status']);
            $this->assertSame(0, $restored['status']);
            $this->assertSame(
                $this->canonicalForm($original),
                $this->canonicalForm(\GFAPI::$forms_by_id[33])
            );
            $this->assertCount(2, \GFAPI::$write_calls);
        } finally {
            unlink($firstPath);
            unlink($restorePath);
            $this->removeOwnedDirectory();
        }
    }

    public function test_only_resolved_form_changes_and_required_types_persist(): void
    {
        \GFAPI::reset();
        \GFAPI::$forms_by_id[33] = $this->validDestination();
        \GFAPI::$forms_by_id[41] = [
            'id' => 41,
            'title' => 'Unrelated',
        ];
        $path = $this->ownedPath('preservation.json');
        $outcome = $this->updaterWithDefaultGf($this->validEnvelope())
            ->run('/owned/form.json', $path, false);

        try {
            $this->assertSame(0, $outcome['status']);
            $this->assertSame('Unrelated', \GFAPI::$forms_by_id[41]['title']);
            $types = [];
            foreach (\GFAPI::$forms_by_id[33]['fields'] as $field) {
                $types[$field['id']] = $field['type'];
            }
            foreach ([89, 129, 130, 131, 132, 133, 136, 137, 138] as $id) {
                $this->assertArrayHasKey($id, $types);
            }
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    public function test_failed_update_then_same_backup_does_not_retry(): void
    {
        \GFAPI::reset();
        \GFAPI::$forms_by_id[33] = $this->validDestination();
        \GFAPI::$partial_update_form = [
            'id' => 33,
            'title' => 'Partial',
            'fields' => $this->validDestination()['fields'],
        ];
        \GFAPI::$update_form_result = false;
        $path = $this->ownedPath('failed-single-use.json');
        $updater = $this->updaterWithDefaultGf($this->validEnvelope());

        $first = $updater->run('/owned/form.json', $path, false);
        $digest = hash_file('sha256', $path);
        $second = $updater->run('/owned/form.json', $path, false);

        try {
            $this->assertSame(5, $first['status']);
            $this->assertSame(4, $second['status']);
            $this->assertSame('preimage-create', $second['stage']);
            $this->assertSame($digest, hash_file('sha256', $path));
            $this->assertSame('Partial', \GFAPI::$forms_by_id[33]['title']);
            $this->assertCount(1, \GFAPI::$write_calls);
        } finally {
            unlink($path);
            $this->removeOwnedDirectory();
        }
    }

    private function resolvedSession(): FormUpdaterSession
    {
        return new FormUpdaterSession([
            'form_id' => 33,
            'source' => 'environment-default',
        ]);
    }

    private function updaterForBytes(
        string $bytes,
        ?array &$calls = null
    ): PrivateLessonFormUpdater
    {
        $calls = $this->emptyDownstreamCalls();
        return new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            [],
            [
                'resolve_local_regular' => static function (): ?string {
                    return '/owned/form.json';
                },
                'read_file' => static function () use ($bytes): string {
                    return $bytes;
                },
                'get_form' => static function () use (&$calls) {
                    ++$calls['destination'];
                    return false;
                },
                'create_exclusive' => static function () use (&$calls) {
                    ++$calls['create'];
                    return false;
                },
                'write_all' => static function () use (&$calls): bool {
                    ++$calls['write'];
                    return false;
                },
                'flush_close' => static function () use (&$calls): bool {
                    ++$calls['flush'];
                    return false;
                },
                'read_back' => static function () use (&$calls): string {
                    ++$calls['readback'];
                    return '';
                },
                'update_form' => static function () use (&$calls): bool {
                    ++$calls['vendor'];
                    return false;
                },
            ]
        );
    }

    private function updaterForEnvelope(
        array $envelope,
        array $metadata = null,
        ?array &$calls = null
    ): PrivateLessonFormUpdater {
        $metadata = $metadata ?? require dirname(__DIR__, 2)
            . '/build/form/fields_meta.php';
        $bytes = json_encode($envelope, JSON_UNESCAPED_SLASHES);
        $this->assertIsString($bytes);
        $calls = $this->emptyDownstreamCalls();
        return new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            $metadata,
            $this->observedRefusalSeams($bytes, $calls)
        );
    }

    private function emptyDownstreamCalls(): array
    {
        return [
            'destination' => 0,
            'create' => 0,
            'write' => 0,
            'flush' => 0,
            'readback' => 0,
            'vendor' => 0,
        ];
    }

    private function observedRefusalSeams(
        string $bytes,
        array &$calls
    ): array {
        $calls = $this->emptyDownstreamCalls();
        return [
            'resolve_local_regular' => static function (): ?string {
                return '/owned/form.json';
            },
            'read_file' => static function () use ($bytes): string {
                return $bytes;
            },
            'get_form' => static function () use (&$calls) {
                ++$calls['destination'];
                return false;
            },
            'create_exclusive' => static function () use (&$calls) {
                ++$calls['create'];
                return false;
            },
            'write_all' => static function () use (&$calls): bool {
                ++$calls['write'];
                return false;
            },
            'flush_close' => static function () use (&$calls): bool {
                ++$calls['flush'];
                return false;
            },
            'read_back' => static function () use (&$calls): string {
                ++$calls['readback'];
                return '';
            },
            'update_form' => static function () use (&$calls): bool {
                ++$calls['vendor'];
                return false;
            },
        ];
    }

    private function countedPipelineSeams(
        string $bytes,
        string $backup,
        array &$calls
    ): array {
        return [
            'resolve_local_regular' => static function (): ?string {
                return '/owned/form.json';
            },
            'read_file' => static function () use ($bytes): string {
                return $bytes;
            },
            'get_form' => function () use (&$calls): array {
                ++$calls['destination'];
                return $this->validDestination();
            },
            'create_exclusive' => static function (
                string $path
            ) use (&$calls, $backup) {
                ++$calls['create'];
                if ($path !== $backup) {
                    return false;
                }
                return fopen($path, 'xb');
            },
            'write_all' => static function (
                $handle,
                string $contents
            ) use (&$calls): bool {
                ++$calls['write'];
                return fwrite($handle, $contents) === strlen($contents);
            },
            'flush_close' => static function ($handle) use (&$calls): bool {
                ++$calls['flush'];
                return fflush($handle) && fclose($handle);
            },
            'read_back' => static function (
                string $path
            ) use (&$calls): string {
                ++$calls['readback'];
                return file_get_contents($path);
            },
            'update_form' => static function () use (&$calls): bool {
                ++$calls['vendor'];
                return true;
            },
        ];
    }

    private function updaterWithDefaultGf(
        array $envelope,
        array $extraSeams = []
    ): PrivateLessonFormUpdater {
        $bytes = json_encode($envelope, JSON_UNESCAPED_SLASHES);
        $this->assertIsString($bytes);
        $seams = [
            'resolve_local_regular' => static function (): ?string {
                return '/owned/form.json';
            },
            'read_file' => static function () use ($bytes): string {
                return $bytes;
            },
        ];
        foreach ($extraSeams as $name => $seam) {
            $seams[$name] = $seam;
        }

        return new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            require dirname(__DIR__, 2) . '/build/form/fields_meta.php',
            $seams
        );
    }

    private function recordingBackupSeams(array &$calls): array
    {
        return [
            'create_exclusive' => static function () use (&$calls) {
                $calls[] = 'create_exclusive';
                return false;
            },
            'write_all' => static function () use (&$calls): bool {
                $calls[] = 'write_all';
                return false;
            },
            'flush_close' => static function () use (&$calls): bool {
                $calls[] = 'flush_close';
                return false;
            },
            'read_back' => static function () use (&$calls): string {
                $calls[] = 'read_back';
                return '';
            },
        ];
    }

    private function mutatingUpdater(
        array $destination,
        array $extraSeams = []
    ): PrivateLessonFormUpdater {
        $bytes = json_encode($this->validEnvelope(), JSON_UNESCAPED_SLASHES);
        $this->assertIsString($bytes);
        $seams = [
            'resolve_local_regular' => static function (): ?string {
                return '/owned/form.json';
            },
            'read_file' => static function () use ($bytes): string {
                return $bytes;
            },
            'get_form' => static function () use ($destination): array {
                return unserialize(serialize($destination));
            },
            'update_form' => static function (): bool {
                return false;
            },
        ];
        foreach ($extraSeams as $name => $seam) {
            $seams[$name] = $seam;
        }
        return new PrivateLessonFormUpdater(
            $this->resolvedSession(),
            require dirname(__DIR__, 2) . '/build/form/fields_meta.php',
            $seams
        );
    }

    private function validDestination(): array
    {
        $form = $this->validEnvelope()['0'];
        $form['id'] = 33;
        $form['is_active'] = true;
        $form['is_trash'] = false;
        return $form;
    }

    private function ownedPath(string $name): string
    {
        $fixture = FormUpdateOwnedFixture::create('updater');
        $this->ownedFixtures[] = $fixture;
        return $fixture->reserve($name);
    }

    private function removeOwnedDirectory(): void
    {
        $errors = [];
        while ($this->ownedFixtures !== []) {
            $fixture = array_pop($this->ownedFixtures);
            try {
                $fixture->cleanup();
            } catch (\Throwable $failure) {
                $errors[] = $failure->getMessage();
            }
        }
        if ($errors !== []) {
            throw new \RuntimeException(implode('; ', $errors));
        }
    }

    private function canonicalForm(array $form): array
    {
        return FormUpdateData::canonicalForm($form);
    }

    private function validEnvelope(): array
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
}
