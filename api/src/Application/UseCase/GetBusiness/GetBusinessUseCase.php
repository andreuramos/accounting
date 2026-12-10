<?php

namespace App\Application\UseCase\GetBusiness;

use App\Application\DTO\ExposableBusiness;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;

class GetBusinessUseCase
{
    public function __construct(
        private readonly BusinessRepositoryInterface $businessRepository,
    ) {
    }

    /** @throws BusinessNotFoundException when the account has no business with that id */
    public function __invoke(GetBusinessCommand $command): array
    {
        $business = $this->businessRepository->findById($command->accountId, $command->businessId);
        if (null === $business) {
            throw new BusinessNotFoundException($command->businessId);
        }

        return ExposableBusiness::from($business);
    }
}
