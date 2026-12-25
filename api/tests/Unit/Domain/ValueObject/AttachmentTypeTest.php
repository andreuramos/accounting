<?php

namespace Test\Unit\Domain\ValueObject;

use App\Domain\ValueObject\AttachmentType;
use PHPUnit\Framework\TestCase;
use Test\Fixtures\Document;
use Test\Fixtures\Image;

class AttachmentTypeTest extends TestCase
{
    public function test_tells_each_accepted_type_from_its_content(): void
    {
        $this->assertSame(AttachmentType::Pdf, AttachmentType::fromContent(Document::pdf()));
        $this->assertSame(AttachmentType::Jpeg, AttachmentType::fromContent(Image::jpeg()));
        $this->assertSame(AttachmentType::Png, AttachmentType::fromContent(Image::png()));
        $this->assertSame(AttachmentType::Heic, AttachmentType::fromContent(Image::heic()));
    }

    public function test_is_none_for_other_content(): void
    {
        $this->assertNull(AttachmentType::fromContent(Image::gif()));
        $this->assertNull(AttachmentType::fromContent('<html><body>invoice.pdf</body></html>'));
        $this->assertNull(AttachmentType::fromContent(''));
    }

    public function test_an_iso_media_file_other_than_heif_is_none(): void
    {
        $mp4 = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2";

        $this->assertNull(AttachmentType::fromContent($mp4));
    }
}
