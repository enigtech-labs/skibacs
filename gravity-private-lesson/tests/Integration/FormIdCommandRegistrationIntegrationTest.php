<?php

namespace Tests\Integration;

final class FormIdCommandRegistrationIntegrationTest extends \PHPUnit\Framework\TestCase
{
    public function test_composer_wp_lane_discovers_fresh_process_registration_contract(): void
    {
        $fixture = dirname(__DIR__)
            . '/Fixtures/FormIdCommand/composition-root.php';
        $result = $this->runProcess([PHP_BINARY, $fixture, 'true']);

        $this->assertSame(0, $result['exit']);
        $this->assertSame('', $result['stderr']);
        $this->assertTrue($result['payload']['class_declared']);
        $this->assertSame(0, $result['payload']['routes']);
        $this->assertSame(1, $result['payload']['session_source_reads']);
        $this->assertContains(
            realpath(dirname(__DIR__, 2) . '/include/cli-form-id.php'),
            $result['payload']['included_files']
        );
        $this->assertContains(
            realpath(dirname(__DIR__, 2) . '/include/cli-form-update.php'),
            $result['payload']['included_files']
        );
        $this->assertNull($result['payload']['uncaught']);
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
    }

    private function runProcess(array $command): array
    {
        $environment = [];
        foreach (array_merge($_ENV, $_SERVER) as $key => $value) {
            if (is_scalar($value)) {
                $environment[$key] = (string) $value;
            }
        }
        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            dirname(__DIR__, 2),
            $environment
        );
        if (!is_resource($process)) {
            $this->fail('Unable to start fresh registration process.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $payload = json_decode($stdout, true);
        $this->assertIsArray(
            $payload,
            'Fresh registration fixture did not produce JSON: ' . $stdout
        );
        return [
            'stdout' => $stdout,
            'stderr' => $stderr,
            'exit' => $exit,
            'payload' => $payload,
        ];
    }
}
