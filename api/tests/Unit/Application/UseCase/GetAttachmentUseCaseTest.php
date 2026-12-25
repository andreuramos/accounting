<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetAttachment\GetAttachmentCommand;
use App\Application\UseCase\GetAttachment\GetAttachmentUseCase;
use App\Domain\Entities\Attachment;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\AttachmentNotFoundException;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\Service\AttachmentStorageInterface;
use App\Domain\ValueObject\AttachmentType;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Fixtures\Image;

class GetAttachmentUseCaseTest extends TestCase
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

    public function test_returns_the_attachment_with_its_content(): void
    {
        $this->givenTheTransaction(TransactionDirection::Income);
        $attachment = new Attachment(new Id(31), new Id(2), new Id(7), 'ticket.png', AttachmentType::Png, 120);
        $this->attachmentRepository->findById(new Id(2), new Id(7), new Id(31))->willReturn($attachment);
        $this->attachmentStorage->read($attachment)->willReturn(Image::png());

        $file = $this->buildUseCase()($this->command(TransactionDirection::Income));

        $this->assertSame($attachment, $file->attachment);
        $this->assertSame(Image::png(), $file->content);
    }

    public function test_fails_when_the_transaction_has_no_such_attachment(): void
    {
        $this->givenTheTransaction(TransactionDirection::Expense);
        $this->attachmentRepository->findById(new Id(2), new Id(7), new Id(31))->willReturn(null);

        $this->expectException(AttachmentNotFoundException::class);

        $this->buildUseCase()($this->command(TransactionDirection::Expense));
    }

    public function test_fails_when_the_account_has_no_such_transaction(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(null);

        $this->expectException(TransactionNotFoundException::class);

        $this->buildUseCase()($this->command(TransactionDirection::Expense));
    }

    public function test_fails_when_the_transaction_goes_the_other_way(): void
    {
        $this->givenTheTransaction(TransactionDirection::Income);
        $this->attachmentRepository->findById(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TransactionNotFoundException::class);
        $this->expectExceptionMessage('Expense 7 not found');

        $this->buildUseCase()($this->command(TransactionDirection::Expense));
    }

    private function givenTheTransaction(TransactionDirection $direction): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(
            new Transaction(new Id(7), new Id(2), $direction, new Money(1250), 'Rent', new \DateTime('2026-12-01'))
        );
    }

    private function command(TransactionDirection $direction): GetAttachmentCommand
    {
        return new GetAttachmentCommand(new Id(2), $direction, new Id(7), new Id(31));
    }

    private function buildUseCase(): GetAttachmentUseCase
    {
        return new GetAttachmentUseCase(
            $this->transactionRepository->reveal(),
            $this->attachmentRepository->reveal(),
            $this->attachmentStorage->reveal(),
        );
    }
}
