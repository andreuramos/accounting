<?php

namespace Test\Unit\Infrastructure;

use App\Infrastructure\PhpErrorHandler;
use PHPUnit\Framework\TestCase;

class PhpErrorHandlerTest extends TestCase
{
    /** @dataProvider warningsAndNotices */
    public function test_turns_warnings_and_notices_into_exceptions(int $severity): void
    {
        try {
            PhpErrorHandler::handle($severity, 'Undefined array key "vat"', '/api/src/Foo.php', 42);
            $this->fail('No exception thrown');
        } catch (\ErrorException $exception) {
            $this->assertSame('Undefined array key "vat"', $exception->getMessage());
            $this->assertSame($severity, $exception->getSeverity());
            $this->assertSame('/api/src/Foo.php', $exception->getFile());
            $this->assertSame(42, $exception->getLine());
            $this->assertSame(0, $exception->getCode());
        }
    }

    public function warningsAndNotices(): array
    {
        return [
            'warning' => [E_WARNING],
            'notice' => [E_NOTICE],
            'user warning' => [E_USER_WARNING],
        ];
    }

    /** @dataProvider deprecations */
    public function test_leaves_deprecations_to_php(int $severity): void
    {
        $this->assertFalse(PhpErrorHandler::handle($severity, 'Deprecated', '/api/vendor/Foo.php', 1));
    }

    public function deprecations(): array
    {
        return ['deprecated' => [E_DEPRECATED], 'user deprecated' => [E_USER_DEPRECATED]];
    }

    public function test_leaves_silenced_errors_to_php(): void
    {
        $previous = error_reporting(E_ALL & ~E_WARNING);
        try {
            $this->assertFalse(PhpErrorHandler::handle(E_WARNING, 'Silenced', '/api/src/Foo.php', 1));
        } finally {
            error_reporting($previous);
        }
    }

    public function test_once_registered_a_warning_throws(): void
    {
        PhpErrorHandler::register();
        try {
            $this->expectException(\ErrorException::class);
            $array = [];
            $array['missing'];
        } finally {
            restore_error_handler();
        }
    }
}
