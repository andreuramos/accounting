<?php

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;

class TransactionNotFoundException extends \Exception
{
    public function __construct(TransactionDirection $direction, Id $transactionId)
    {
        parent::__construct(ucfirst($direction->value) . " $transactionId not found");
    }
}
