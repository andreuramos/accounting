<?php

namespace App\Application\UseCase\GetInvoices;

use App\Application\DTO\ExposableInvoice;
use App\Application\DTO\ExposableInvoices;
use App\Domain\Criteria\InvoiceCriteria;
use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\Invoice;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Id;

class GetInvoicesUseCase
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly BusinessRepositoryInterface $businessRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    public function __invoke(GetInvoicesCommand $command): ExposableInvoices
    {
        $invoices = $this->invoiceRepository->getByCriteria($this->buildCriteria($command));
        $businesses = $this->businessRepository->findByTaxIdentityIds(
            $command->accountId,
            $this->taxIdentityIds($invoices),
        );
        $bookings = $this->transactionRepository->findByInvoiceIds(
            $command->accountId,
            array_map(fn (Invoice $invoice) => $invoice->id, $invoices),
        );
        $ownBusinessId = $this->businessRepository->findOwn($command->accountId)?->id;

        return new ExposableInvoices(array_map(
            fn (Invoice $invoice) => ExposableInvoice::summary(
                $invoice,
                $this->counterparty($invoice, $businesses, $ownBusinessId),
                $bookings[$invoice->id->getInt()] ?? null,
            ),
            $invoices,
        ));
    }

    /**
     * @param Invoice[] $invoices
     * @return Id[]
     */
    private function taxIdentityIds(array $invoices): array
    {
        $ids = [];
        foreach ($invoices as $invoice) {
            $ids[] = $invoice->emitter->id;
            if ($invoice instanceof FullInvoice) {
                $ids[] = $invoice->receiver->id;
            }
        }

        return $ids;
    }

    /**
     * The side that is not the account's own business: the customer of an invoice it emitted, the
     * supplier of one it received, none on a simplified invoice.
     *
     * @param array<int, Business> $businesses by tax identity id
     */
    private function counterparty(Invoice $invoice, array $businesses, ?Id $ownBusinessId): ?Business
    {
        $emitter = $businesses[$invoice->emitter->id->getInt()] ?? null;
        if (null === $emitter || $emitter->id->getInt() !== $ownBusinessId?->getInt()) {
            return $emitter;
        }

        return $invoice instanceof FullInvoice ? $businesses[$invoice->receiver->id->getInt()] ?? null : null;
    }

    private function buildCriteria(GetInvoicesCommand $command): InvoiceCriteria
    {
        $criteria = new InvoiceCriteria();
        $criteria->filterByAccountId($command->accountId);
        if ($command->emitterTaxNumber !== null) {
            $criteria->filterByEmitterTaxNumber($command->emitterTaxNumber);
        }
        if ($command->receiverTaxNumber !== null) {
            $criteria->filterByReceiverTaxNumber($command->receiverTaxNumber);
        }
        if ($command->fromDate !== null) {
            $criteria->filterByFromDate($command->fromDate);
        }
        if ($command->toDate !== null) {
            $criteria->filterByToDate($command->toDate);
        }
        if ($command->paid !== null) {
            $criteria->filterByPaid($command->paid);
        }
        if ($command->direction !== null) {
            $criteria->filterByDirection($command->direction);
        }

        return $criteria;
    }
}
