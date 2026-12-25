<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\UploadAttachment\UploadAttachmentCommand;
use App\Application\UseCase\UploadAttachment\UploadAttachmentUseCase;
use App\Domain\Entities\Attachment;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\Service\AttachmentStorageInterface;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Fixtures\Document;
use Test\Fixtures\Image;

class UploadAttachmentUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $transactionRepository;
    private $attachmentRepository;
    private $attachmentStorage;

    public function setUp(): void
    {
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->attachmentRepository = $this->prophesize(AttachmentRepositoryInterface::class);
        $this->attachmentStorage = $this->prophesize(AttachmentStorageInterface::class);
    }

    public function test_saves_the_attachment_and_then_its_file_under_its_id(): void
    {
        $this->givenTheTransaction(TransactionDirection::Expense);
        $this->attachmentRepository->save(Argument::that(
            fn (Attachment $attachment) => $attachment->accountId == new Id(2)
                && $attachment->transactionId == new Id(7)
                && 'invoice.pdf' === $attachment->filename
        ))->shouldBeCalled()->willReturn(new Id(31));
        $this->attachmentStorage->save(
            Argument::that(fn (Attachment $attachment) => $attachment->id == new Id(31)),
            Document::pdf(),
        )->shouldBeCalled();

        $attachment = $this->buildUseCase()($this->command('invoice.pdf', Document::pdf()));

        $this->assertSame([
            'id' => 31,
            'filename' => 'invoice.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen(Document::pdf()),
        ], $attachment);
    }

    public function test_removes_the_attachment_again_when_its_file_cannot_be_saved(): void
    {
        $this->givenTheTransaction(TransactionDirection::Expense);
        $this->attachmentRepository->save(Argument::any())->willReturn(new Id(31));
        $this->attachmentStorage->save(Argument::cetera())->willThrow(new \RuntimeException('disk full'));
        $this->attachmentRepository->delete(Argument::that(fn (Attachment $attachment) => $attachment->id == new Id(31)))
            ->shouldBeCalled();

        $this->expectException(\RuntimeException::class);

        $this->buildUseCase()($this->command('photo.jpg', Image::jpeg()));
    }

    public function test_an_income_takes_attachments_too(): void
    {
        $this->givenTheTransaction(TransactionDirection::Income);
        $this->attachmentRepository->save(Argument::any())->shouldBeCalled()->willReturn(new Id(31));
        $this->attachmentStorage->save(Argument::cetera())->shouldBeCalled();

        $this->buildUseCase()($this->command('invoice.pdf', Document::pdf(), TransactionDirection::Income));
    }

    public function test_fails_when_the_account_has_no_such_transaction(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(null);
        $this->attachmentRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(TransactionNotFoundException::class);

        $this->buildUseCase()($this->command('invoice.pdf', Document::pdf()));
    }

    public function test_fails_when_the_transaction_goes_the_other_way(): void
    {
        $this->givenTheTransaction(TransactionDirection::Income);
        $this->attachmentRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(TransactionNotFoundException::class);
        $this->expectExceptionMessage('Expense 7 not found');

        $this->buildUseCase()($this->command('invoice.pdf', Document::pdf()));
    }

    public function test_saves_nothing_of_another_type(): void
    {
        $this->givenTheTransaction(TransactionDirection::Expense);
        $this->attachmentRepository->save(Argument::any())->shouldNotBeCalled();
        $this->attachmentStorage->save(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(InvalidArgumentException::class);

        $this->buildUseCase()($this->command('animation.gif', Image::gif()));
    }

    private function givenTheTransaction(TransactionDirection $direction): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(new Transaction(
            new Id(7),
            new Id(2),
            $direction,
            new Money(1250),
            "Rent",
            new \DateTime('2026-12-01'),
            category: TransactionDirection::Expense === $direction ? ExpenseCategory::Fixed : null,
        ));
    }

    private function command(
        string $filename,
        string $content,
        TransactionDirection $direction = TransactionDirection::Expense,
    ): UploadAttachmentCommand {
        return new UploadAttachmentCommand(new Id(2), $direction, new Id(7), $filename, $content);
    }

    private function buildUseCase(): UploadAttachmentUseCase
    {
        return new UploadAttachmentUseCase(
            $this->transactionRepository->reveal(),
            $this->attachmentRepository->reveal(),
            $this->attachmentStorage->reveal(),
        );
    }
}
