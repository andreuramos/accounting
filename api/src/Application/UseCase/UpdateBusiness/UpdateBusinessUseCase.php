<?php

namespace App\Application\UseCase\UpdateBusiness;

use App\Application\DTO\ExposableBusiness;
use App\Domain\Entities\Business;
use App\Domain\Exception\BusinessAlreadyExistsException;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Address;

class UpdateBusinessUseCase
{
    public function __construct(
        private readonly BusinessRepositoryInterface $businessRepository,
    ) {
    }

    /**
     * @throws BusinessNotFoundException when the account has no business with that id
     * @throws BusinessAlreadyExistsException when another business of the account has the new tax number
     */
    public function __invoke(UpdateBusinessCommand $command): array
    {
        $business = $this->businessRepository->findById($command->accountId, $command->businessId);
        if (null === $business) {
            throw new BusinessNotFoundException($command->businessId);
        }

        $current = $business->taxIdentity;
        $updated = $business
            ->withName($command->name ?? $business->name)
            ->withLanguage($command->removeLanguage ? null : $command->language ?? $business->language)
            ->withTaxData(
                $command->taxName ?? $current->taxName,
                $command->taxNumber ?? $current->taxNumber,
                new Address(
                    $command->taxAddress ?? $current->taxAddress->street,
                    $command->taxZipCode ?? $current->taxAddress->zip,
                ),
            );
        if ($updated->taxIdentity->taxNumber !== $current->taxNumber) {
            $this->guardTaxNumberIsFree($updated);
        }

        $this->businessRepository->save($updated);

        return ExposableBusiness::from($updated);
    }

    private function guardTaxNumberIsFree(Business $business): void
    {
        $taxNumber = $business->taxIdentity->taxNumber;
        $holder = $this->businessRepository->findByTaxNumber($business->accountId, $taxNumber);
        if (null !== $holder && $holder->id->getInt() !== $business->id->getInt()) {
            throw new BusinessAlreadyExistsException($taxNumber);
        }
    }
}
