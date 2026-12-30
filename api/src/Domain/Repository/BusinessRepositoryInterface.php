<?php

namespace App\Domain\Repository;

use App\Domain\Entities\Business;
use App\Domain\ValueObject\Id;

interface BusinessRepositoryInterface
{
    public function findById(Id $accountId, Id $id): ?Business;
    public function findByTaxNumber(Id $accountId, string $taxNumber): ?Business;
    /** Finds it by any of its tax identities, not only the current one. */
    public function findByTaxIdentityId(Id $accountId, Id $taxIdentityId): ?Business;
    /**
     * @param Id[] $taxIdentityIds
     * @return array<int, Business> by each tax identity id found, as findByTaxIdentityId
     */
    public function findByTaxIdentityIds(Id $accountId, array $taxIdentityIds): array;
    public function findOwn(Id $accountId): ?Business;
    /** @return Business[] */
    public function findCustomersAndSuppliers(Id $accountId): array;
    public function save(Business $business): void;
}
