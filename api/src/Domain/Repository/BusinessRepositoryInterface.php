<?php

namespace App\Domain\Repository;

use App\Domain\Entities\Business;
use App\Domain\ValueObject\Id;

interface BusinessRepositoryInterface
{
    public function findByTaxNumber(Id $accountId, string $taxNumber): ?Business;

    /** @return Business[] */
    public function findByAccount(Id $accountId): array;

    public function save(Business $business): void;
}
