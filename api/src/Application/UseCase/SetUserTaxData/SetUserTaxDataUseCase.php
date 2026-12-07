<?php

namespace App\Application\UseCase\SetUserTaxData;

use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\TaxIdentityAlreadySetException;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;

class SetUserTaxDataUseCase
{
    public function __construct(
        private readonly TaxIdentityRepositoryInterface $taxIdentityRepository,
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    public function __invoke(SetUserTaxDataCommand $command): void
    {
        if (!$command->taxName) {
            throw new \InvalidArgumentException();
        }
        $this->guardUserHasNoTaxIdentity($command);
        $address = new Address(
            $command->taxAddressStreet,
            $command->taxAddressZipCode,
        );

        $taxIdentity = new TaxIdentity(
            new Id(null),
            $command->taxName,
            $command->taxName,
            $command->taxNumber,
            $address
        );
        $this->taxIdentityRepository->save($taxIdentity);

        $this->userRepository->linkTaxIdentityToUser(
            $command->user->id(),
            $command->taxNumber,
        );
    }

    /**
     * Tax data is set once: saving it again would add a second tax identity that the
     * user is never linked to.
     */
    private function guardUserHasNoTaxIdentity(SetUserTaxDataCommand $command): void
    {
        try {
            $this->taxIdentityRepository->getByUserIdOrFail($command->user->id());
        } catch (TaxIdentityNotFoundException) {
            return;
        }

        throw new TaxIdentityAlreadySetException();
    }
}
