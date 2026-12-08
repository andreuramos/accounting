<?php

namespace App\Application\UseCase\SetUserTaxData;

use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\TaxIdentityAlreadySetException;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;

class SetUserTaxDataUseCase
{
    public function __construct(
        private readonly BusinessRepositoryInterface $businessRepository,
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    public function __invoke(SetUserTaxDataCommand $command): void
    {
        if (!$command->taxName) {
            throw new \InvalidArgumentException();
        }
        $accountId = $command->user->accountId();
        if (null !== $this->businessRepository->findOwn($accountId)) {
            throw new TaxIdentityAlreadySetException();
        }

        $this->businessRepository->save(new Business(
            new Id(null),
            $accountId,
            $command->taxName,
            new TaxIdentity(
                new Id(null),
                $command->taxName,
                $command->taxName,
                $command->taxNumber,
                new Address($command->taxAddressStreet, $command->taxAddressZipCode),
            ),
        ));
        $own = $this->businessRepository->findByTaxNumber($accountId, $command->taxNumber);
        $account = $this->accountRepository->getByIdOrFail($accountId);
        $this->accountRepository->save($account->withBusiness($own->id));

        // invoices are still found through the tax identity of the user, until they point to businesses
        $this->userRepository->linkTaxIdentityToUser($command->user->id(), $own->taxIdentity->id);
    }
}
