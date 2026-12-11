<?php

namespace App\Application\DTO;

use App\Domain\Entities\Transaction;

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
        ];
    }
}
