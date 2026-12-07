<?php

namespace App\Application\UseCase\GetUser;

use App\Domain\Entities\User;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Email;

class GetUserUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly TaxIdentityRepositoryInterface $taxIdentityRepository,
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
            $taxIdentity = $this->taxIdentityRepository->getByUserIdOrFail($user->id());
        } catch (TaxIdentityNotFoundException) {
            return null;
        }

        return [
            'name' => $taxIdentity->name,
            'tax_name' => $taxIdentity->taxName,
            'tax_number' => $taxIdentity->taxNumber,
            'tax_address_street' => $taxIdentity->taxAddress->street,
            'tax_address_zip_code' => $taxIdentity->taxAddress->zip,
        ];
    }
}
