<?php

final class GroupFormCommandHalt extends \RuntimeException
{
    public $status;

    public function __construct(int $status)
    {
        parent::__construct('WP-CLI halt');
        $this->status = $status;
    }
}

final class WP_CLI
{
    public static $stdout = '';
    public static $stderr = '';

    public static function reset(): void
    {
        self::$stdout = '';
        self::$stderr = '';
    }

    public static function line(string $message): void
    {
        self::$stdout .= $message . "\n";
    }

    public static function error(string $message, bool $exit = true): void
    {
        self::$stderr .= 'Error: ' . $message . "\n";
        if ($exit) {
            throw new GroupFormCommandHalt(1);
        }
    }

    public static function halt(int $status): void
    {
        throw new GroupFormCommandHalt($status);
    }
}
