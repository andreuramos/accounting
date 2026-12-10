<?php

namespace App\Application\UseCase\GetUser;

use App\Domain\Entities\User;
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
        $own = $this->businessRepository->findOwn($user->accountId());
        if (null === $own) {
            return null;
        }

        return [
            'business_id' => $own->id->getInt(),
            'name' => $own->name,
            'tax_name' => $own->taxIdentity->taxName,
            'tax_number' => $own->taxIdentity->taxNumber,
            'tax_address_street' => $own->taxIdentity->taxAddress->street,
            'tax_address_zip_code' => $own->taxIdentity->taxAddress->zip,
        ];
    }
}
