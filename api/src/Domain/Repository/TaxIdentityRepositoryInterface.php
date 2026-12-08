<?php

namespace App\Domain\Repository;

use App\Domain\Entities\TaxIdentity;

interface TaxIdentityRepositoryInterface
{
    public function findMatching(TaxIdentity $taxIdentity): ?TaxIdentity;
    public function save(TaxIdentity $taxIdentity): void;
}
