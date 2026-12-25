<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\DeleteAttachment\DeleteAttachmentCommand;
use App\Application\UseCase\DeleteAttachment\DeleteAttachmentUseCase;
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

class DeleteAttachmentUseCaseTest extends TestCase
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

    public function test_deletes_the_attachment_and_its_file(): void
    {
        $this->givenTheTransaction(TransactionDirection::Expense);
        $attachment = new Attachment(new Id(31), new Id(2), new Id(7), 'ticket.pdf', AttachmentType::Pdf, 120);
        $this->attachmentRepository->findById(new Id(2), new Id(7), new Id(31))->willReturn($attachment);
        $this->attachmentRepository->delete($attachment)->shouldBeCalled();
        $this->attachmentStorage->delete($attachment)->shouldBeCalled();

        $this->buildUseCase()($this->command(TransactionDirection::Expense));
    }

    public function test_fails_when_the_transaction_has_no_such_attachment(): void
    {
        $this->givenTheTransaction(TransactionDirection::Expense);
        $this->attachmentRepository->findById(new Id(2), new Id(7), new Id(31))->willReturn(null);
        $this->attachmentStorage->delete(Argument::any())->shouldNotBeCalled();

        $this->expectException(AttachmentNotFoundException::class);

        $this->buildUseCase()($this->command(TransactionDirection::Expense));
    }

    public function test_fails_when_the_transaction_goes_the_other_way(): void
    {
        $this->givenTheTransaction(TransactionDirection::Expense);
        $this->attachmentRepository->delete(Argument::any())->shouldNotBeCalled();

        $this->expectException(TransactionNotFoundException::class);
        $this->expectExceptionMessage('Income 7 not found');

        $this->buildUseCase()($this->command(TransactionDirection::Income));
    }

    private function givenTheTransaction(TransactionDirection $direction): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(
            new Transaction(new Id(7), new Id(2), $direction, new Money(1250), 'Rent', new \DateTime('2026-12-01'))
        );
    }

    private function command(TransactionDirection $direction): DeleteAttachmentCommand
    {
        return new DeleteAttachmentCommand(new Id(2), $direction, new Id(7), new Id(31));
    }

    private function buildUseCase(): DeleteAttachmentUseCase
    {
        return new DeleteAttachmentUseCase(
            $this->transactionRepository->reveal(),
            $this->attachmentRepository->reveal(),
            $this->attachmentStorage->reveal(),
        );
    }
}
