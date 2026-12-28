<?php

namespace Tests\Integration;

use skibacs\lesson\GroupLessonFormUpdater;
use skibacs\lesson\RegistrationSession;

require_once dirname(__DIR__, 2) . '/include/cli-form-update.php';

final class GroupFormIntegrationSession extends RegistrationSession
{
    public function __construct()
    {
    }

    public function get_form_id_resolution(): array
    {
        return ['form_id' => 27, 'source' => 'saved-option'];
    }
}

final class FormUpdateCommandIntegrationTest extends \PHPUnit\Framework\TestCase
{
    private $runtimeDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        \GFAPI::reset();
        $this->runtimeDirectory = dirname(__DIR__, 2)
            . '/build/test-runtime/group-form-update';
        if (!is_dir($this->runtimeDirectory)) {
            mkdir($this->runtimeDirectory, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->runtimeDirectory . '/*') as $path) {
            unlink($path);
        }
        if (is_dir($this->runtimeDirectory)) {
            rmdir($this->runtimeDirectory);
        }
        parent::tearDown();
    }

    public function test_real_file_pipeline_updates_only_resolved_destination(): void
    {
        $payloadPath = $this->runtimeDirectory . '/payload.json';
        $backupPath = $this->runtimeDirectory . '/preimage.json';
        file_put_contents($payloadPath, json_encode([
            '0' => [
                'id' => 158,
                'fields' => [['id' => 1, 'type' => 'text']],
            ],
            'version' => '2.9',
        ]));
        \GFAPI::$forms_by_id[27] = [
            'id' => 27,
            'fields' => [['id' => 1, 'type' => 'text']],
        ];

        $updater = new GroupLessonFormUpdater(
            new GroupFormIntegrationSession(),
            ['field' => ['field_id' => 1, 'type' => 'text']]
        );
        $outcome = $updater->run($payloadPath, $backupPath, false);

        $this->assertSame('updated', $outcome['result']);
        $this->assertSame([27], \GFAPI::$get_form_calls);
        $this->assertCount(1, \GFAPI::$write_calls);
        $this->assertSame(27, \GFAPI::$write_calls[0]['form_id']);
        $this->assertSame(158, \GFAPI::$write_calls[0]['payload_id']);
        $this->assertSame(27, \GFAPI::$forms_by_id[27]['id']);
        $this->assertFileExists($backupPath);
    }
}
