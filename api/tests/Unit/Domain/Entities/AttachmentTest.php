<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\Attachment;
use App\Domain\Exception\AttachmentTooLargeException;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\AttachmentType;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Test\Fixtures\Document;
use Test\Fixtures\Image;

class AttachmentTest extends TestCase
{
    public function test_an_upload_takes_its_type_and_size_from_the_content(): void
    {
        $attachment = Attachment::upload(new Id(2), new Id(7), 'ticket.pdf', Image::png());

        $this->assertNull($attachment->id->getInt());
        $this->assertSame(AttachmentType::Png, $attachment->type);
        $this->assertSame(strlen(Image::png()), $attachment->sizeBytes);
        $this->assertSame('ticket.pdf', $attachment->filename, 'the name is kept as given, never trusted');
    }

    public function test_keeps_only_the_name_of_a_path(): void
    {
        $this->assertSame('f.pdf', Attachment::upload(new Id(2), new Id(7), '../../etc/f.pdf', Document::pdf())->filename);
        $this->assertSame('f.pdf', Attachment::upload(new Id(2), new Id(7), 'C:\\Users\\me\\f.pdf', Document::pdf())->filename);
    }

    public function test_keeps_the_end_of_a_long_name_with_its_extension(): void
    {
        $attachment = Attachment::upload(new Id(2), new Id(7), str_repeat('a', 300) . '.pdf', Document::pdf());

        $this->assertSame(255, mb_strlen($attachment->filename));
        $this->assertStringEndsWith('.pdf', $attachment->filename);
    }

    public function test_rejects_a_file_without_a_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Attachment::upload(new Id(2), new Id(7), ' ', Document::pdf());
    }

    public function test_rejects_other_types(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('file: must be a PDF, JPEG, PNG or HEIC file');

        Attachment::upload(new Id(2), new Id(7), 'invoice.pdf', Image::gif());
    }

    public function test_rejects_more_than_10_mb(): void
    {
        $this->expectException(AttachmentTooLargeException::class);
        $this->expectExceptionMessage('file: must be at most 10 MB');

        Attachment::upload(new Id(2), new Id(7), 'big.pdf', Document::pdf() . str_repeat('x', Attachment::MAX_BYTES));
    }

    public function test_accepts_exactly_10_mb(): void
    {
        $content = Document::pdf() . str_repeat('x', Attachment::MAX_BYTES - strlen(Document::pdf()));

        $this->assertSame(Attachment::MAX_BYTES, Attachment::upload(new Id(2), new Id(7), 'f.pdf', $content)->sizeBytes);
    }
}
