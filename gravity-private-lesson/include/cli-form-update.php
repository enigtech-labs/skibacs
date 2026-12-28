<?php

namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

final class PrivateLessonFormUpdateCommand
{
    private const USAGE = '[stage=usage] invalid usage; expected: '
        . 'wp private-lesson form-update --from=<path> '
        . '[--backup-to=<path>] [--dry-run] [--format=human|json]';

    private $updater;

    public function __construct(PrivateLessonFormUpdater $updater)
    {
        $this->updater = $updater;
    }

    public function __invoke(array $args, array $assoc_args): void
    {
        $usageFailure = $this->validate_usage($args, $assoc_args);
        if ($usageFailure !== null) {
            \WP_CLI::error($usageFailure, false);
            \WP_CLI::halt(2);
            return;
        }

        $dryRun = array_key_exists('dry-run', $assoc_args);
        $format = array_key_exists('format', $assoc_args)
            ? $assoc_args['format']
            : 'human';
        $backupTo = array_key_exists('backup-to', $assoc_args)
            ? $assoc_args['backup-to']
            : null;
        $outcome = $this->updater->run(
            $assoc_args['from'],
            $backupTo,
            $dryRun
        );

        if ($format === 'json') {
            \WP_CLI::line($this->render_json($outcome));
        } elseif ($outcome['status'] === 0) {
            \WP_CLI::line($this->render_human($outcome));
        } else {
            \WP_CLI::error($this->render_human_failure($outcome), false);
        }

        if ($outcome['status'] !== 0) {
            \WP_CLI::halt($outcome['status']);
        }
    }

    private function validate_usage(array $args, array $assocArgs): ?string
    {
        if ($args !== [] || $this->has_unparseable_option($assocArgs)) {
            return self::USAGE;
        }

        $knownOptions = ['from', 'backup-to', 'dry-run', 'format'];
        if (array_diff(array_keys($assocArgs), $knownOptions) !== []) {
            return self::USAGE;
        }

        $dryRun = array_key_exists('dry-run', $assocArgs);
        if (
            !array_key_exists('from', $assocArgs)
            || (!$dryRun && !array_key_exists('backup-to', $assocArgs))
        ) {
            return self::USAGE;
        }

        $format = array_key_exists('format', $assocArgs)
            ? $assocArgs['format']
            : 'human';
        if (!in_array($format, ['human', 'json'], true)) {
            $encoded = json_encode(
                $format,
                JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            if ($encoded === false) {
                $encoded = '"\ufffd"';
            }
            return '[stage=usage] unsupported format '
                . $encoded
                . '; supported formats: human, json';
        }

        return null;
    }

    private function has_unparseable_option(array $assocArgs): bool
    {
        foreach (['from', 'backup-to', 'format'] as $option) {
            if (
                array_key_exists($option, $assocArgs)
                && !is_string($assocArgs[$option])
            ) {
                return true;
            }
        }

        return array_key_exists('dry-run', $assocArgs)
            && $assocArgs['dry-run'] !== true;
    }

    private function render_json(array $outcome): string
    {
        $encoded = json_encode(
            $this->public_fields($outcome),
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($encoded === false) {
            throw new \RuntimeException('Unable to encode form update outcome.');
        }
        return $encoded;
    }

    private function render_human(array $outcome): string
    {
        return 'stage=' . $outcome['stage']
            . ' result=' . $outcome['result']
            . ' form_id=' . $this->render_value($outcome['form_id'])
            . ' source=' . $this->render_value($outcome['source'])
            . ' payload_form_id='
            . $this->render_value($outcome['payload_form_id'])
            . ' payload_version='
            . $this->render_value($outcome['payload_version'])
            . ' field_count=' . $this->render_value($outcome['field_count'])
            . ' backup_path=' . $this->render_value($outcome['backup_path'])
            . ' dry_run=' . ($outcome['dry_run'] ? 'true' : 'false');
    }

    private function render_human_failure(array $outcome): string
    {
        return $this->render_human($outcome)
            . ' diagnostic=' . $this->render_value($outcome['diagnostic']);
    }

    private function render_value($value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }

        $encoded = json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($encoded === false) {
            throw new \RuntimeException('Unable to encode form update value.');
        }
        return $encoded;
    }

    private function public_fields(array $outcome): array
    {
        return [
            'stage' => $outcome['stage'],
            'form_id' => $outcome['form_id'],
            'source' => $outcome['source'],
            'payload_form_id' => $outcome['payload_form_id'],
            'payload_version' => $outcome['payload_version'],
            'field_count' => $outcome['field_count'],
            'backup_path' => $outcome['backup_path'],
            'dry_run' => $outcome['dry_run'],
            'result' => $outcome['result'],
        ];
    }
}

final class PrivateLessonFormUpdater
{
    private $session;
    private $fieldsMeta;
    private $seams;

    public function __construct(
        RegistrationSession $session,
        array $fieldsMeta,
        array $seams = []
    ) {
        $this->session = $session;
        $this->fieldsMeta = $fieldsMeta;
        $this->seams = $this->normalize_seams($seams);
    }

    public function run(
        string $from,
        ?string $backupTo,
        bool $dryRun
    ): array {
        $metadata = ['dry_run' => $dryRun];
        try {
            $resolution = $this->session->get_form_id_resolution();
        } catch (\Throwable $failure) {
            $resolution = [];
        }

        if (!$this->is_valid_resolution($resolution)) {
            return $this->build_outcome(
                1,
                'destination-resolution',
                'refused',
                $metadata + [
                    'diagnostic' =>
                        'effective Private Lesson form ID is unresolved.',
                ]
            );
        }

        $metadata['form_id'] = $resolution['form_id'];
        $metadata['source'] = $resolution['source'];
        try {
            $resolvedPath = ($this->seams['resolve_local_regular'])($from);
        } catch (\Throwable $failure) {
            $resolvedPath = null;
        }
        if ($resolvedPath === null) {
            return $this->build_outcome(
                3,
                'payload-path',
                'refused',
                $metadata + [
                    'diagnostic' =>
                        'payload path is not a readable local regular file.',
                ]
            );
        }

        try {
            $bytes = ($this->seams['read_file'])($resolvedPath);
        } catch (\Throwable $failure) {
            return $this->payload_refusal(
                'payload-json',
                'payload is not valid JSON.',
                $metadata
            );
        }
        $decoded = json_decode($bytes);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->payload_refusal(
                'payload-json',
                'payload is not valid JSON.',
                $metadata
            );
        }

        $this->extract_payload_metadata($decoded, $metadata);
        if (!$this->is_valid_envelope($decoded)) {
            return $this->payload_refusal(
                'payload-envelope',
                'payload is not a single Gravity Forms export envelope.',
                $metadata
            );
        }

        $formObject = $decoded->{'0'};
        if (!$this->has_valid_fields_container($formObject)) {
            return $this->payload_refusal(
                'payload-fields',
                'payload fields are invalid or ambiguous.',
                $metadata
            );
        }

        $indexedFields = $this->index_payload_fields($formObject->fields);
        if ($indexedFields === null) {
            return $this->payload_refusal(
                'payload-fields',
                'payload fields are invalid or ambiguous.',
                $metadata
            );
        }
        if (!$this->validate_declared_fields($indexedFields)) {
            return $this->payload_refusal(
                'payload-structure',
                'payload is structurally incompatible with Private Lesson.',
                $metadata
            );
        }

        $payloadForm = $this->convert_json_value($formObject);
        try {
            $destinationForm = ($this->seams['get_form'])(
                $metadata['form_id']
            );
        } catch (\Throwable $failure) {
            $destinationForm = false;
        }
        if (
            !is_array($destinationForm)
            || !empty($destinationForm['is_trash'])
        ) {
            return $this->build_outcome(
                4,
                'destination-state',
                'refused',
                $metadata + [
                    'diagnostic' =>
                        'resolved destination form is missing or trashed.',
                ]
            );
        }

        if ($dryRun) {
            return $this->build_outcome(
                0,
                'complete',
                'validated',
                $metadata
            );
        }

        try {
            $backupHandle = ($this->seams['create_exclusive'])(
                (string) $backupTo
            );
        } catch (\Throwable $failure) {
            $backupHandle = false;
        }
        if ($backupHandle === false) {
            return $this->preimage_refusal(
                'preimage-create',
                'pre-image path already exists or cannot be created exclusively.',
                $metadata
            );
        }

        $preimageBytes = json_encode(
            [
                '0' => $destinationForm,
                'version' => $metadata['payload_version'],
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );
        if ($preimageBytes === false) {
            return $this->preimage_refusal(
                'preimage-write',
                'pre-image could not be written, flushed, and closed completely.',
                $metadata
            );
        }
        $preimageBytes .= "\n";

        try {
            $written = ($this->seams['write_all'])(
                $backupHandle,
                $preimageBytes
            );
            if (!$written) {
                return $this->preimage_refusal(
                    'preimage-write',
                    'pre-image could not be written, flushed, and closed completely.',
                    $metadata
                );
            }
            $closed = ($this->seams['flush_close'])($backupHandle);
        } catch (\Throwable $failure) {
            $closed = false;
        }
        if (!$closed) {
            return $this->preimage_refusal(
                'preimage-write',
                'pre-image could not be written, flushed, and closed completely.',
                $metadata
            );
        }

        try {
            $readBack = ($this->seams['read_back'])((string) $backupTo);
        } catch (\Throwable $failure) {
            return $this->preimage_refusal(
                'preimage-readback',
                'pre-image read-back did not match the written bytes.',
                $metadata
            );
        }
        if ($readBack !== $preimageBytes) {
            return $this->preimage_refusal(
                'preimage-readback',
                'pre-image read-back did not match the written bytes.',
                $metadata
            );
        }
        if (!$this->is_valid_preimage($readBack)) {
            return $this->preimage_refusal(
                'preimage-validation',
                'pre-image failed envelope or structural validation.',
                $metadata
            );
        }

        $metadata['backup_path'] = $backupTo;
        $updateResult = $this->attempt_update(
            $payloadForm,
            $metadata['form_id']
        );
        if ($updateResult !== true) {
            $encodedPath = json_encode(
                $backupTo,
                JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            if ($encodedPath === false) {
                $encodedPath = '"\ufffd"';
            }
            return $this->build_outcome(
                5,
                'vendor-update',
                'failed',
                $metadata + [
                    'diagnostic' => 'Gravity Forms update failed; '
                        . 'destination may be partially modified; recover from '
                        . $encodedPath . '.',
                ]
            );
        }

        return $this->build_outcome(
            0,
            'complete',
            'updated',
            $metadata
        );
    }

    private function attempt_update(array $payloadForm, int $formId)
    {
        try {
            return ($this->seams['update_form'])($payloadForm, $formId);
        } catch (\Throwable $failure) {
            return false;
        }
    }

    private function preimage_refusal(
        string $stage,
        string $diagnostic,
        array $metadata
    ): array {
        unset($metadata['backup_path']);
        return $this->build_outcome(
            4,
            $stage,
            'refused',
            $metadata + ['diagnostic' => $diagnostic]
        );
    }

    private function is_valid_preimage(string $bytes): bool
    {
        $decoded = json_decode($bytes);
        if (
            json_last_error() !== JSON_ERROR_NONE
            || !$this->is_valid_envelope($decoded)
        ) {
            return false;
        }
        $form = $decoded->{'0'};
        if (!$this->has_valid_fields_container($form)) {
            return false;
        }
        $indexed = $this->index_payload_fields($form->fields);
        return $indexed !== null && $this->validate_declared_fields($indexed);
    }

    private function payload_refusal(
        string $stage,
        string $diagnostic,
        array $metadata
    ): array {
        return $this->build_outcome(
            3,
            $stage,
            'refused',
            $metadata + ['diagnostic' => $diagnostic]
        );
    }

    private function extract_payload_metadata($decoded, array &$metadata): void
    {
        if (!$decoded instanceof \stdClass) {
            return;
        }
        if (
            property_exists($decoded, 'version')
            && is_string($decoded->version)
            && $decoded->version !== ''
        ) {
            $metadata['payload_version'] = $decoded->version;
        }
        if (
            !property_exists($decoded, '0')
            || !$decoded->{'0'} instanceof \stdClass
        ) {
            return;
        }

        $form = $decoded->{'0'};
        if (property_exists($form, 'id')) {
            $embeddedId = $this->normalize_field_id($form->id);
            if ($embeddedId !== null) {
                $metadata['payload_form_id'] = $embeddedId;
            }
        }
        if (property_exists($form, 'fields') && is_array($form->fields)) {
            $metadata['field_count'] = count($form->fields);
        }
    }

    private function is_valid_envelope($decoded): bool
    {
        if (
            !$decoded instanceof \stdClass
            || !property_exists($decoded, '0')
            || !$decoded->{'0'} instanceof \stdClass
            || !property_exists($decoded, 'version')
            || !is_string($decoded->version)
            || $decoded->version === ''
        ) {
            return false;
        }

        foreach (array_keys(get_object_vars($decoded)) as $key) {
            $stringKey = (string) $key;
            if (
                $stringKey !== '0'
                && preg_match('/^[0-9]+$/D', $stringKey)
            ) {
                return false;
            }
        }
        return true;
    }

    private function has_valid_fields_container(\stdClass $form): bool
    {
        if (
            !property_exists($form, 'fields')
            || !is_array($form->fields)
            || $form->fields === []
        ) {
            return false;
        }
        foreach ($form->fields as $field) {
            if (!$field instanceof \stdClass) {
                return false;
            }
        }
        return true;
    }

    private function normalize_field_id($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_float($value)) {
            if (
                !is_finite($value)
                || $value <= 0
                || floor($value) !== $value
            ) {
                return null;
            }
            $integer = sprintf('%.0F', $value);
            $maximum = (string) PHP_INT_MAX;
            if (
                strlen($integer) > strlen($maximum)
                || strlen($integer) === strlen($maximum)
                && strcmp($integer, $maximum) > 0
            ) {
                return null;
            }
            return (int) $integer;
        }
        if (
            is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value)
            && strlen($value) <= strlen((string) PHP_INT_MAX)
        ) {
            $normalized = (int) $value;
            if ($normalized > 0 && (string) $normalized === $value) {
                return $normalized;
            }
        }
        return null;
    }

    private function index_payload_fields(array $fields): ?array
    {
        $indexed = [];
        foreach ($fields as $field) {
            if (
                !$field instanceof \stdClass
                || !property_exists($field, 'id')
            ) {
                return null;
            }
            $fieldId = $this->normalize_field_id($field->id);
            if ($fieldId === null || array_key_exists($fieldId, $indexed)) {
                return null;
            }
            $indexed[$fieldId] = $field;
        }
        return $indexed;
    }

    private function validate_declared_fields(array $indexedFields): bool
    {
        if ($this->fieldsMeta === []) {
            return false;
        }

        $declared = [];
        foreach ($this->fieldsMeta as $definition) {
            if (
                !is_array($definition)
                || !array_key_exists('field_id', $definition)
                || !array_key_exists('type', $definition)
                || !is_int($definition['field_id'])
                || $definition['field_id'] <= 0
                || !is_string($definition['type'])
                || $definition['type'] === ''
                || array_key_exists($definition['field_id'], $declared)
            ) {
                return false;
            }
            $declared[$definition['field_id']] = $definition['type'];
        }

        foreach ($declared as $fieldId => $type) {
            if (
                !array_key_exists($fieldId, $indexedFields)
                || !property_exists($indexedFields[$fieldId], 'type')
                || !is_string($indexedFields[$fieldId]->type)
                || $indexedFields[$fieldId]->type === ''
                || $indexedFields[$fieldId]->type !== $type
            ) {
                return false;
            }
        }
        return true;
    }

    private function convert_json_value($value)
    {
        if ($value instanceof \stdClass) {
            $converted = [];
            foreach (get_object_vars($value) as $key => $item) {
                $converted[$key] = $this->convert_json_value($item);
            }
            return $converted;
        }
        if (is_array($value)) {
            $converted = [];
            foreach ($value as $item) {
                $converted[] = $this->convert_json_value($item);
            }
            return $converted;
        }
        return $value;
    }

    private function is_valid_resolution(array $resolution): bool
    {
        return array_key_exists('form_id', $resolution)
            && array_key_exists('source', $resolution)
            && is_int($resolution['form_id'])
            && $resolution['form_id'] > 0
            && in_array(
                $resolution['source'],
                ['saved-option', 'environment-default'],
                true
            );
    }

    private function normalize_seams(array $provided): array
    {
        $defaults = [
            'get_form' => static function (int $formId) {
                return \GFAPI::get_form($formId);
            },
            'update_form' => static function (array $form, int $formId) {
                return \GFAPI::update_form($form, $formId);
            },
            'resolve_local_regular' => static function (
                string $path
            ): ?string {
                if (
                    $path === ''
                    || !\stream_is_local($path)
                    || \is_link($path) && \realpath($path) === false
                ) {
                    return null;
                }
                $resolved = \realpath($path);
                if (
                    $resolved === false
                    || !\is_file($resolved)
                    || !\is_readable($resolved)
                ) {
                    return null;
                }
                $handle = @\fopen($resolved, 'rb');
                if ($handle === false) {
                    return null;
                }
                $stat = \fstat($handle);
                \fclose($handle);
                if (
                    !is_array($stat)
                    || !array_key_exists('mode', $stat)
                    || ($stat['mode'] & 0170000) !== 0100000
                ) {
                    return null;
                }
                return $resolved;
            },
            'read_file' => static function (string $path): string {
                $bytes = @\file_get_contents($path);
                if ($bytes === false) {
                    throw new \RuntimeException('Unable to read file.');
                }
                return $bytes;
            },
            'create_exclusive' => static function (string $path) {
                if (
                    $path === ''
                    || preg_match(
                        '/^[A-Za-z][A-Za-z0-9+.-]*:\\/\\//D',
                        $path
                    )
                    || !\stream_is_local($path)
                    || \file_exists($path)
                    || \is_link($path)
                ) {
                    return false;
                }
                return @\fopen($path, 'xb');
            },
            'write_all' => static function ($handle, string $bytes): bool {
                $length = \strlen($bytes);
                $offset = 0;
                while ($offset < $length) {
                    $written = \fwrite(
                        $handle,
                        \substr($bytes, $offset)
                    );
                    if ($written === false || $written === 0) {
                        return false;
                    }
                    $offset += $written;
                }
                return true;
            },
            'flush_close' => static function ($handle): bool {
                $flushed = \fflush($handle);
                $closed = \fclose($handle);
                return $flushed && $closed;
            },
            'read_back' => static function (string $path): string {
                $bytes = @\file_get_contents($path);
                if ($bytes === false) {
                    throw new \RuntimeException('Unable to read file.');
                }
                return $bytes;
            },
        ];

        if (array_diff(array_keys($provided), array_keys($defaults)) !== []) {
            throw new \InvalidArgumentException('Unknown form update seam.');
        }
        foreach ($provided as $name => $callable) {
            if (!is_callable($callable)) {
                throw new \InvalidArgumentException('Invalid form update seam.');
            }
            $defaults[$name] = \Closure::fromCallable($callable);
        }
        foreach ($defaults as $name => $callable) {
            if (!$callable instanceof \Closure) {
                $defaults[$name] = \Closure::fromCallable($callable);
            }
        }
        return $defaults;
    }

    private function build_outcome(
        int $status,
        string $stage,
        string $result,
        array $metadata
    ): array {
        $allowed = [
            '0:complete:updated',
            '0:complete:validated',
            '1:destination-resolution:refused',
            '3:payload-path:refused',
            '3:payload-json:refused',
            '3:payload-envelope:refused',
            '3:payload-fields:refused',
            '3:payload-structure:refused',
            '4:destination-state:refused',
            '4:preimage-create:refused',
            '4:preimage-write:refused',
            '4:preimage-readback:refused',
            '4:preimage-validation:refused',
            '5:vendor-update:failed',
        ];
        if (!in_array($status . ':' . $stage . ':' . $result, $allowed, true)) {
            throw new \LogicException('Invalid form update outcome.');
        }

        return [
            'status' => $status,
            'stage' => $stage,
            'form_id' => $metadata['form_id'] ?? null,
            'source' => $metadata['source'] ?? null,
            'payload_form_id' => $metadata['payload_form_id'] ?? null,
            'payload_version' => $metadata['payload_version'] ?? null,
            'field_count' => $metadata['field_count'] ?? null,
            'backup_path' => $metadata['backup_path'] ?? null,
            'dry_run' => (bool) ($metadata['dry_run'] ?? false),
            'result' => $result,
            'diagnostic' => $metadata['diagnostic'] ?? null,
        ];
    }
}
