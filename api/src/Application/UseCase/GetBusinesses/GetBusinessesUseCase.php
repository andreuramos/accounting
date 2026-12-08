<?php

namespace App\Application\UseCase\GetBusinesses;

use App\Application\DTO\ExposableBusiness;
use App\Domain\Repository\BusinessRepositoryInterface;

class GetBusinessesUseCase
{
    public function __construct(
        private readonly BusinessRepositoryInterface $businessRepository,
    ) {
    }

    public function __invoke(GetBusinessesCommand $command): array
    {
        return array_map(
            ExposableBusiness::from(...),
            $this->businessRepository->findCustomersAndSuppliers($command->accountId),
        );
    }
}
