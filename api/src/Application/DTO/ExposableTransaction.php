<?php

namespace App\Application\DTO;

use App\Domain\Entities\Transaction;
use App\Domain\ValueObject\TransactionInvoice;

class ExposableTransaction
{
    public static function from(Transaction $transaction): array
    {
        return [
            'id' => $transaction->id->getInt(),
            'account_id' => $transaction->accountId->getInt(),
            'amount_cents' => $transaction->amount->amountCents,
            'currency' => $transaction->amount->currency,
            'description' => $transaction->description,
            'date' => $transaction->date->format('Y-m-d'),
            'invoice' => null === $transaction->invoice ? null : self::invoice($transaction->invoice),
            'category' => $transaction->category?->value,
            'deductible' => $transaction->deductibility?->deductible,
            'non_deductible_reason' => $transaction->deductibility?->nonDeductibleReason,
        ];
    }

    private static function invoice(TransactionInvoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->invoiceNumber?->number,
            'counterparty_name' => $invoice->counterpartyName,
            'paid_on' => $invoice->paidOn?->format('Y-m-d'),
            'vat_amount_cents' => $invoice->vatAmount->amountCents,
            'total_amount_cents' => $invoice->totalAmount->amountCents,
        ];
    }
}
