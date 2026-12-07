<?php

namespace App\Application\Service;

use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\TaxIdentityRepositoryInterface;

class TaxIdentityResolver
{
    public function __construct(
        private readonly BusinessRepositoryInterface $businessRepository,
        private readonly TaxIdentityRepositoryInterface $taxIdentityRepository,
    ) {
    }

    public function forBusiness(Business $business): TaxIdentity
    {
        return $this->matchingTaxIdentity($this->getOrCreateBusiness($business)->taxIdentity());
    }

    private function getOrCreateBusiness(Business $business): Business
    {
        $existing = $this->businessRepository->findByTaxNumber($business->accountId, $business->taxNumber);
        if (null !== $existing) {
            return $existing;
        }

        $this->businessRepository->save($business);

        return $business;
    }

    // the invoice points to a tax identity that is never edited, so it keeps the business data as
    // they were on the invoice date, even after the business is edited
    private function matchingTaxIdentity(TaxIdentity $taxIdentity): TaxIdentity
    {
        $existing = $this->taxIdentityRepository->findMatching($taxIdentity);
        if (null !== $existing) {
            return $existing;
        }

        $this->taxIdentityRepository->save($taxIdentity);

        return $this->taxIdentityRepository->findMatching($taxIdentity);
    }
}
