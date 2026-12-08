<?php

namespace App\Application\Service;

use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Id;

class TaxIdentityResolver
{
    public function __construct(
        private readonly BusinessRepositoryInterface $businessRepository,
    ) {
    }

    public function forBusiness(Business $business): TaxIdentity
    {
        return $this->getOrCreateBusiness($business)->taxIdentity;
    }

    public function forAccount(Id $accountId): TaxIdentity
    {
        $own = $this->businessRepository->findOwn($accountId);
        if (null === $own) {
            throw new TaxIdentityNotFoundException();
        }

        return $own->taxIdentity;
    }

    private function getOrCreateBusiness(Business $business): Business
    {
        $taxNumber = $business->taxIdentity->taxNumber;
        $existing = $this->businessRepository->findByTaxNumber($business->accountId, $taxNumber);
        if (null !== $existing) {
            return $existing;
        }

        $this->businessRepository->save($business);

        return $this->businessRepository->findByTaxNumber($business->accountId, $taxNumber);
    }
}
