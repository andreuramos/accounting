<?php

namespace App\Domain\Repository;

use App\Domain\Entities\TaxIdentity;
use App\Domain\ValueObject\Id;

interface TaxIdentityRepositoryInterface
{
    public function findMatching(TaxIdentity $taxIdentity): ?TaxIdentity;
    public function save(TaxIdentity $taxIdentity): void;
    public function getByUserIdOrFail(Id $userId): TaxIdentity;
}
