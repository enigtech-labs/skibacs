<?php

namespace Tests\Fixtures\FormIdCommand;

final class FormUpdateOwnedFixture
{
    private $root;
    private $owned = [];
    private $cleanupFailure;

    private function __construct(string $root)
    {
        $this->root = $root;
        $this->owned[$root] = 'directory';
    }

    public static function create(string $label): self
    {
        $parent = dirname(__DIR__, 3) . '/build/test-runtime/form-update-owned';
        if (!is_dir($parent)
            && !@mkdir($parent, 0777, true)
            && !is_dir($parent)
        ) {
            throw new \RuntimeException('Unable to create test-runtime parent.');
        }

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $root = $parent . '/' . $label . '-'
                . bin2hex(random_bytes(8));
            if (@mkdir($root, 0700)) {
                return new self($root);
            }
        }

        throw new \RuntimeException('Unable to allocate an owned test directory.');
    }

    public function root(): string
    {
        return $this->root;
    }

    public function path(string $basename): string
    {
        if ($basename === '' || basename($basename) !== $basename) {
            throw new \InvalidArgumentException('Owned path requires a basename.');
        }
        return $this->root . '/' . $basename;
    }

    public function write(string $basename, string $bytes): string
    {
        $path = $this->path($basename);
        if (file_put_contents($path, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Unable to write owned test file.');
        }
        $this->owned[$path] = 'file';
        return $path;
    }

    public function writeRelative(string $relative, string $bytes): string
    {
        if ($relative === ''
            || $relative[0] === '/'
            || strpos($relative, '..') !== false
        ) {
            throw new \InvalidArgumentException(
                'Owned relative file requires a contained path.'
            );
        }
        $path = $this->root . '/' . $relative;
        $this->assertContained($path);
        if (file_put_contents($path, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Unable to write owned test file.');
        }
        $this->owned[$path] = 'file';
        return $path;
    }

    public function reserve(string $basename): string
    {
        $path = $this->path($basename);
        $this->owned[$path] = 'file';
        return $path;
    }

    public function recordCreatedFile(string $path): void
    {
        $this->assertContained($path);
        if (!is_file($path) || is_link($path)) {
            throw new \RuntimeException('Owned file was not created as expected.');
        }
        $this->owned[$path] = 'file';
    }

    public function recordCreatedDirectory(string $path): void
    {
        $this->assertContained($path);
        if (!is_dir($path) || is_link($path)) {
            throw new \RuntimeException(
                'Owned directory was not created as expected.'
            );
        }
        $this->owned[$path] = 'directory';
    }

    public function symlink(string $basename, string $target): string
    {
        $path = $this->path($basename);
        if (!symlink($target, $path)) {
            throw new \RuntimeException('Unable to create owned symlink.');
        }
        $this->owned[$path] = 'link';
        return $path;
    }

    public function directory(string $basename): string
    {
        $path = $this->path($basename);
        if (!mkdir($path, 0700)) {
            throw new \RuntimeException('Unable to create owned directory.');
        }
        $this->owned[$path] = 'directory';
        return $path;
    }

    public function symlinkRelative(string $relative, string $target): string
    {
        if ($relative === ''
            || $relative[0] === '/'
            || strpos($relative, '..') !== false
        ) {
            throw new \InvalidArgumentException(
                'Owned relative link requires a contained path.'
            );
        }
        $path = $this->root . '/' . $relative;
        $this->assertContained($path);
        if (!symlink($target, $path)) {
            throw new \RuntimeException('Unable to create owned symlink.');
        }
        $this->owned[$path] = 'link';
        return $path;
    }

    public function failCleanupWith(string $message): void
    {
        $this->cleanupFailure = $message;
    }

    public function cleanup(): void
    {
        $errors = [];
        $paths = array_keys($this->owned);
        usort($paths, static function (string $left, string $right): int {
            return strlen($right) <=> strlen($left);
        });

        foreach ($paths as $path) {
            try {
                $this->assertContained($path);
                $type = $this->owned[$path];
                if ($type === 'directory') {
                    if (is_dir($path) && !is_link($path) && !rmdir($path)) {
                        throw new \RuntimeException('Unable to remove owned directory.');
                    }
                    continue;
                }
                if (($type === 'link' && is_link($path))
                    || ($type === 'file' && is_file($path) && !is_link($path))
                ) {
                    if (!unlink($path)) {
                        throw new \RuntimeException('Unable to remove owned entry.');
                    }
                }
            } catch (\Throwable $failure) {
                $errors[] = $failure->getMessage() . ' ' . $path;
            }
        }

        $parent = dirname($this->root);
        if (is_dir($parent) && glob($parent . '/*') === []) {
            @rmdir($parent);
        }
        if ($errors !== []) {
            throw new \RuntimeException(implode('; ', $errors));
        }
        if ($this->cleanupFailure !== null) {
            $message = $this->cleanupFailure;
            $this->cleanupFailure = null;
            throw new \RuntimeException($message);
        }
    }

    public static function run(string $label, callable $callback)
    {
        $fixture = self::create($label);
        $primary = null;
        $result = null;
        try {
            $result = $callback($fixture);
        } catch (\Throwable $failure) {
            $primary = $failure;
        }

        try {
            $fixture->cleanup();
        } catch (\Throwable $cleanupFailure) {
            if ($primary !== null) {
                throw new \RuntimeException(
                    'Test action failed and owned cleanup also failed: '
                        . $cleanupFailure->getMessage(),
                    0,
                    $primary
                );
            }
            throw $cleanupFailure;
        }

        if ($primary !== null) {
            throw $primary;
        }
        return $result;
    }

    private function assertContained(string $path): void
    {
        if ($path !== $this->root
            && strncmp($path, $this->root . '/', strlen($this->root) + 1) !== 0
        ) {
            throw new \RuntimeException('Refusing cleanup outside owned root.');
        }
    }
}

final class FormUpdateChunkedStream
{
    public $context;
    private static $target;
    private static $mode = 'short';
    private static $writes = 0;
    private static $events = [];

    public static function open(string $target, string $mode)
    {
        $handle = @fopen($target, 'xb');
        if (!is_resource($handle)) {
            return false;
        }
        fclose($handle);

        self::$target = $target;
        self::$mode = $mode;
        self::$writes = 0;
        self::$events = ['create'];
        if (!in_array('form-update-chunk', stream_get_wrappers(), true)) {
            stream_wrapper_register('form-update-chunk', self::class);
        }
        return fopen('form-update-chunk://stream', 'wb');
    }

    public static function events(): array
    {
        return self::$events;
    }

    public function stream_open($path, $mode, $options, &$openedPath): bool
    {
        return is_string(self::$target) && self::$target !== '';
    }

    public function stream_write($data)
    {
        ++self::$writes;
        self::$events[] = 'write';
        if (self::$writes > 1) {
            if (self::$mode === 'zero') {
                return 0;
            }
            if (self::$mode === 'false') {
                return false;
            }
            if (self::$mode === 'throw') {
                throw new \RuntimeException('Synthetic stream write failure.');
            }
        }

        $length = min(7, strlen($data));
        $written = file_put_contents(
            self::$target,
            substr($data, 0, $length),
            FILE_APPEND
        );
        return $written === false ? 0 : $written;
    }

    public function stream_flush(): bool
    {
        self::$events[] = 'flush';
        return true;
    }

    public function stream_close(): void
    {
        self::$events[] = 'close';
    }

    public function stream_stat(): array
    {
        return [];
    }
}
