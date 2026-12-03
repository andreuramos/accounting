<?php

namespace Test\Unit\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\LogoTooLargeException;
use App\Domain\ValueObject\Logo;
use PHPUnit\Framework\TestCase;
use Test\Fixtures\Image;

class LogoTest extends TestCase
{
    public function test_accepts_png(): void
    {
        $this->assertSame('image/png', (new Logo(Image::png()))->mimeType);
    }

    public function test_accepts_jpeg(): void
    {
        $this->assertSame('image/jpeg', (new Logo(Image::jpeg()))->mimeType);
    }

    public function test_rejects_other_image_types(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Logo(Image::gif());
    }

    public function test_rejects_content_that_is_not_an_image(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Logo('%PDF-1.7 not an image');
    }

    public function test_rejects_images_over_1_mb(): void
    {
        $this->expectException(LogoTooLargeException::class);

        new Logo(Image::png() . str_repeat("\0", Logo::MAX_BYTES));
    }

    public function test_builds_a_data_uri(): void
    {
        $png = Image::png();

        $this->assertSame('data:image/png;base64,' . base64_encode($png), (new Logo($png))->dataUri());
    }
}
