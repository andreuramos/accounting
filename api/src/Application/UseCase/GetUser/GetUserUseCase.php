<?php

namespace App\Application\UseCase\GetUser;

use App\Domain\Entities\User;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Email;

class GetUserUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly BusinessRepositoryInterface $businessRepository,
    ) {
    }

    public function __invoke(Email $email): array
    {
        $user = $this->userRepository->getByEmailOrFail($email);

        return $user->toExposableArray() + [
            'tax_data' => $this->getTaxData($user),
        ];
    }

    private function getTaxData(User $user): ?array
    {
        try {
            $business = $this->businessRepository->getByUserIdOrFail($user->id());
        } catch (BusinessNotFoundException) {
            return null;
        }

        return [
            'name' => $business->name,
            'tax_name' => $business->taxName,
            'tax_number' => $business->taxNumber,
            'tax_address_street' => $business->taxAddress->street,
            'tax_address_zip_code' => $business->taxAddress->zip,
        ];
    }
}
