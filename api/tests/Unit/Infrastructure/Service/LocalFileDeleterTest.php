<?php

namespace Test\Unit\Infrastructure\Service;

use App\Infrastructure\Service\LocalFileDeleter;
use PHPUnit\Framework\TestCase;

class LocalFileDeleterTest extends TestCase
{
    private string $basePath;

    public function setUp(): void
    {
        parent::setUp();
        $this->basePath = $this->createFreshTemporaryDirectory();
    }

    private function createFreshTemporaryDirectory(): string
    {
        $path = sys_get_temp_dir() . '/' . uniqid('local-file-deleter-', true) . '/';
        mkdir($path);

        return $path;
    }

    public function test_deletes_the_file(): void
    {
        file_put_contents($this->basePath . 'logo', 'content');

        (new LocalFileDeleter($this->basePath))('logo');

        $this->assertFileDoesNotExist($this->basePath . 'logo');
    }

    public function test_does_nothing_when_the_file_does_not_exist(): void
    {
        (new LocalFileDeleter($this->basePath))('does-not-exist');

        $this->assertDirectoryExists($this->basePath);
    }

    public function test_does_not_delete_outside_its_directory(): void
    {
        $outside = dirname($this->basePath) . '/' . basename($this->basePath) . '-outside';
        file_put_contents($outside, 'content');

        (new LocalFileDeleter($this->basePath))('../' . basename($outside));

        $this->assertFileExists($outside);
        unlink($outside);
    }

    public function tearDown(): void
    {
        @unlink($this->basePath . 'logo');
        @rmdir($this->basePath);
        parent::tearDown();
    }
}
