<?php

namespace App\Infrastructure;

final class PhpErrorHandler
{
    private const LEFT_TO_PHP = E_DEPRECATED | E_USER_DEPRECATED;

    public static function register(): void
    {
        set_error_handler(self::handle(...));
    }

    public static function handle(int $severity, string $message, string $file, int $line): bool
    {
        // silenced with @, or deprecations: PHP's own handler logs them, and a vendor deprecation
        // must not break a request
        if (!(error_reporting() & $severity) || ($severity & self::LEFT_TO_PHP)) {
            return false;
        }

        throw new \ErrorException($message, 0, $severity, $file, $line);
    }
}
