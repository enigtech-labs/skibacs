<?php

if (!class_exists('PrivateFormIdHalt', false)) {
    final class PrivateFormIdHalt extends RuntimeException
    {
        public $status;

        public function __construct(int $status)
        {
            parent::__construct('WP-CLI halt');
            $this->status = $status;
        }
    }
}

if (!class_exists('WP_CLI', false)) {
    final class WP_CLI
    {
        public static $stdout = '';
        public static $stderr = '';

        public static function reset(): void
        {
            self::$stdout = '';
            self::$stderr = '';
        }

        public static function line($message): void
        {
            self::$stdout .= $message . "\n";
        }

        public static function error($message, $exit = true): void
        {
            self::$stderr .= 'Error: ' . $message . "\n";
            if ($exit) {
                self::halt(1);
            }
        }

        public static function halt($status): void
        {
            throw new PrivateFormIdHalt((int) $status);
        }
    }
}
