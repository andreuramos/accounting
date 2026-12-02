<?php

namespace Test\Unit\Infrastructure\Service;

use App\Infrastructure\Service\LocalFileReader;
use PHPUnit\Framework\TestCase;

class LocalFileReaderTest extends TestCase
{
    private const FILE = 'local-file-reader-test.txt';

    private string $basePath;

    public function setUp(): void
    {
        parent::setUp();
        $this->basePath = $this->createFreshTemporaryDirectory();
    }

    private function createFreshTemporaryDirectory(): string
    {
        $path = sys_get_temp_dir() . '/' . uniqid('local-file-reader-', true) . '/';
        mkdir($path);

        return $path;
    }

    public function test_reads_existing_file(): void
    {
        file_put_contents($this->basePath . self::FILE, "hello");

        $content = (new LocalFileReader($this->basePath))(self::FILE);

        $this->assertSame("hello", $content);
    }

    public function test_returns_null_when_file_does_not_exist(): void
    {
        $this->assertNull((new LocalFileReader($this->basePath))('does-not-exist.pdf'));
    }

    public function test_does_not_read_outside_its_directory(): void
    {
        file_put_contents($this->basePath . self::FILE, "hello");
        file_put_contents(dirname($this->basePath) . '/outside.txt', "secret");

        $content = (new LocalFileReader($this->basePath))('../whatever/../' . self::FILE);

        $this->assertSame("hello", $content);
        $this->assertNull((new LocalFileReader($this->basePath))('../outside.txt'));
    }

    public function tearDown(): void
    {
        @unlink($this->basePath . self::FILE);
        @unlink(dirname($this->basePath) . '/outside.txt');
        @rmdir($this->basePath);
        parent::tearDown();
    }
}
