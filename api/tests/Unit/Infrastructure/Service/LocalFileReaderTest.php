<?php

namespace Test\Unit\Infrastructure\Service;

use App\Infrastructure\Service\LocalFileReader;
use PHPUnit\Framework\TestCase;

class LocalFileReaderTest extends TestCase
{
    private const TEST_BASE_PATH = 'tmp/';
    private const FILE = 'local-file-reader-test.txt';

    public function test_reads_existing_file(): void
    {
        file_put_contents(self::TEST_BASE_PATH . self::FILE, "hello");

        $content = (new LocalFileReader(self::TEST_BASE_PATH))(self::FILE);

        $this->assertSame("hello", $content);
    }

    public function test_returns_null_when_file_does_not_exist(): void
    {
        $this->assertNull((new LocalFileReader(self::TEST_BASE_PATH))('does-not-exist.pdf'));
    }

    public function test_does_not_read_outside_its_directory(): void
    {
        file_put_contents(self::TEST_BASE_PATH . self::FILE, "hello");

        // resolves to tmp/local-file-reader-test.txt, never ../
        $content = (new LocalFileReader(self::TEST_BASE_PATH))('../tmp/../' . self::FILE);

        $this->assertSame("hello", $content);
        $this->assertNull((new LocalFileReader(self::TEST_BASE_PATH))('../composer.json'));
    }

    public function tearDown(): void
    {
        @unlink(self::TEST_BASE_PATH . self::FILE);
    }
}
