<?php

namespace App\Application\UseCase\GetIncome;

use App\Application\DTO\ExposableInvoice;
use App\Application\DTO\ExposableTransaction;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Entities\FullInvoice;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;

class GetIncomeUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly BusinessRepositoryInterface $businessRepository,
    ) {
    }

    /**
     * The income, with the whole invoice when it has one: how a simplified invoice, which has no
     * number, is found.
     *
     * @throws TransactionNotFoundException when the account has no income with that id
     */
    public function __invoke(GetIncomeCommand $command): array
    {
        $income = $this->transactionRepository->findById($command->accountId, $command->incomeId);
        if (null === $income || TransactionDirection::Income !== $income->direction) {
            throw new TransactionNotFoundException(TransactionDirection::Income, $command->incomeId);
        }
        $invoice = null === $income->invoiceId
            ? null
            : $this->invoiceRepository->findById($command->accountId, $income->invoiceId);
        $customer = $invoice instanceof FullInvoice
            ? $this->businessRepository->findByTaxIdentityId($command->accountId, $invoice->receiver->id)
            : null;

        return array_merge(
            ExposableTransaction::from($income),
            null === $invoice ? [] : ['invoice' => ExposableInvoice::withLines($invoice, $customer, $income)],
        );
    }
}
