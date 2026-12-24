<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use DateTime;

class InvoiceAggregate
{
    private Money $baseAmount;
    private Money $vatAmount;
    private Money $equivalenceSurchargeAmount;

    public function __construct(
        private readonly Invoice $invoice,
        private readonly array $invoiceLines,
        private readonly TaxIdentity $emitterTaxIdentity,
        private readonly TaxIdentity $receiverTaxIdentity,
        private readonly ?string $counterpartyName = null,
        private readonly ?Id $counterpartyId = null,
    ) {
        $this->guardInvoiceLines($this->invoiceLines);
        [$this->baseAmount, $this->vatAmount, $this->equivalenceSurchargeAmount] =
            $this->aggregateLinesAmount($this->invoiceLines);
    }

    public function id(): Id
    {
        return $this->invoice->id;
    }

    public function invoiceNumber(): InvoiceNumber
    {
        return $this->invoice->invoiceNumber;
    }

    public function invoiceDate(): DateTime
    {
        return $this->invoice->dateTime;
    }

    public function paidOn(): ?DateTime
    {
        return $this->invoice->paidOn();
    }

    public function markPaidOn(DateTime $paidOn): void
    {
        $this->invoice->markPaidOn($paidOn);
    }

    public function markUnpaid(): void
    {
        $this->invoice->markUnpaid();
    }

    public function baseAmount(): Money
    {
        return $this->baseAmount;
    }

    public function vatAmount(): Money
    {
        return $this->vatAmount;
    }

    public function equivalenceSurchargeAmount(): Money
    {
        return $this->equivalenceSurchargeAmount;
    }

    public function totalAmount(): Money
    {
        return new Money(
            $this->baseAmount->amountCents +
            $this->vatAmount->amountCents +
            $this->equivalenceSurchargeAmount->amountCents
        );
    }

    public function emitterTaxName(): string
    {
        return $this->emitterTaxIdentity->taxName;
    }

    public function emitterTaxNumber(): string
    {
        return $this->emitterTaxIdentity->taxNumber;
    }

    public function emitterTaxAddress(): string
    {
        return (string)$this->emitterTaxIdentity->taxAddress;
    }

    public function receiverTaxName(): string
    {
        return $this->receiverTaxIdentity->taxName;
    }

    public function receiverTaxNumber(): string
    {
        return $this->receiverTaxIdentity->taxNumber;
    }

    public function receiverTaxAddress(): string
    {
        return (string)$this->receiverTaxIdentity->taxAddress;
    }

    public function counterpartyName(): ?string
    {
        return $this->counterpartyName;
    }

    public function counterpartyId(): ?Id
    {
        return $this->counterpartyId;
    }

    public function receiverTaxIdentity(): TaxIdentity
    {
        return $this->receiverTaxIdentity;
    }

    public function invoice(): Invoice
    {
        return $this->invoice;
    }

    public function invoiceLines(): array
    {
        return $this->invoiceLines;
    }

    private function guardInvoiceLines(array $invoiceLines): void
    {
        if (empty($invoiceLines)) {
            throw new InvalidArgumentException("invoice lines", 'cannot be empty');
        }
        foreach ($invoiceLines as $invoiceLine) {
            if (!($invoiceLine instanceof InvoiceLine)) {
                throw new InvalidArgumentException(
                    "invoice lines",
                    "is not an InvoiceLine instance"
                );
            }
        }
    }

    private function aggregateLinesAmount(array $invoiceLines): array
    {
        $totals = array_reduce($invoiceLines, function ($accumulated, InvoiceLine $invoiceLine) {
            $accumulated['base'] += $invoiceLine->baseAmount()->amountCents;
            $accumulated['vat'] += $invoiceLine->vatAmount()->amountCents;
            $accumulated['surcharge'] += $invoiceLine->equivalenceSurchargeAmount()->amountCents;
            return $accumulated;
        }, ['base' => 0, 'vat' => 0, 'surcharge' => 0]);

        return [
            new Money($totals['base']),
            new Money($totals['vat']),
            new Money($totals['surcharge']),
        ];
    }
}
