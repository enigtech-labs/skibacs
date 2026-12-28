<?php

namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

final class PrivateLessonFormIdCommand
{
    private $session;

    public function __construct(RegistrationSession $session)
    {
        $this->session = $session;
    }

    public function __invoke(array $args, array $assoc_args): void
    {
        $output = null;
        $error = null;
        $status = 0;

        try {
            if ($args !== [] || array_diff(array_keys($assoc_args), ['format']) !== []) {
                $error = 'invalid usage; expected: wp private-lesson form-id [--format=json]';
                $status = 2;
            } else {
                $format = $assoc_args['format'] ?? null;
                if (array_key_exists('format', $assoc_args) && !is_string($format)) {
                    $error = 'invalid usage; expected: wp private-lesson form-id [--format=json]';
                    $status = 2;
                } elseif (is_string($format) && $format !== 'json') {
                    $encoded_format = json_encode($format);
                    if ($encoded_format === false) {
                        throw new \RuntimeException('Unable to encode output format.');
                    }
                    $error = 'unsupported format ' . $encoded_format . '; supported format: json';
                    $status = 2;
                } else {
                    $resolution = $this->session->get_form_id_resolution();
                    if (!$this->is_valid_resolution($resolution)) {
                        throw new \RuntimeException('Invalid form ID resolution.');
                    }

                    if ($format === 'json') {
                        $output = json_encode([
                            'form_id' => $resolution['form_id'],
                            'source' => $resolution['source'],
                        ]);
                        if ($output === false) {
                            throw new \RuntimeException('Unable to encode form ID resolution.');
                        }
                    } else {
                        $output = 'form_id=' . $resolution['form_id']
                            . ' source=' . $resolution['source'];
                    }

                    if ($resolution['source'] === 'unresolved') {
                        $error = 'effective Private Lesson form ID is unresolved.';
                        $status = 1;
                    }
                }
            }
        } catch (\Throwable $failure) {
            $output = null;
            $error = 'unable to resolve the effective Private Lesson form ID.';
            $status = 2;
        }

        if ($output !== null) {
            \WP_CLI::line($output);
        }
        if ($error !== null) {
            \WP_CLI::error($error, false);
        }
        if ($status !== 0) {
            \WP_CLI::halt($status);
        }
    }

    private function is_valid_resolution(array $resolution): bool
    {
        if (
            !array_key_exists('form_id', $resolution)
            || !array_key_exists('source', $resolution)
            || !is_int($resolution['form_id'])
            || !is_string($resolution['source'])
        ) {
            return false;
        }

        if ($resolution['form_id'] > 0) {
            return in_array(
                $resolution['source'],
                ['saved-option', 'environment-default'],
                true
            );
        }

        return $resolution['source'] === 'unresolved';
    }
}
