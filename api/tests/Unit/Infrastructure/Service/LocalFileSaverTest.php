<?php

namespace Test\Unit\Infrastructure\Service;

use App\Infrastructure\Service\LocalFileSaver;
use PHPUnit\Framework\TestCase;

class LocalFileSaverTest extends TestCase
{
    private string $basePath;

    public function setUp(): void
    {
        parent::setUp();
        $this->basePath = $this->createFreshTemporaryDirectory();
    }

    private function createFreshTemporaryDirectory(): string
    {
        $path = sys_get_temp_dir() . '/' . uniqid('local-file-saver-', true) . '/';
        mkdir($path);

        return $path;
    }

    public function test_saves_file_with_contents(): void
    {
        $localFileSaver = new LocalFileSaver($this->basePath);

        $file_route = $localFileSaver("hello", "hello.txt");

        $this->assertFileExists($file_route);
        $this->assertEquals("hello", file_get_contents($file_route));
    }

    public function test_fails_when_the_file_cannot_be_written(): void
    {
        $localFileSaver = new LocalFileSaver($this->basePath . 'missing-directory/');

        $this->expectException(\RuntimeException::class);

        $localFileSaver("hello", "hello.txt");
    }

    public function tearDown(): void
    {
        @unlink($this->basePath . "hello.txt");
        @rmdir($this->basePath);
        parent::tearDown();
    }
}
