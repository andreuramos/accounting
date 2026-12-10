<?php

namespace App\Application\UseCase\UpdateAccount;

use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\ValueObject\Iban;

class UpdateAccountUseCase
{
    public function __construct(
        private readonly AccountRepositoryInterface $accountRepository,
    ) {
    }

    public function __invoke(UpdateAccountCommand $command): void
    {
        $account = $this->accountRepository->getByIdOrFail($command->accountId);
        if (null !== $command->iban) {
            $account = $account->withIban(new Iban($command->iban));
        }
        if ($command->removeIban) {
            $account = $account->withIban(null);
        }
        if (null !== $command->defaultLanguage) {
            $account = $account->withDefaultLanguage($command->defaultLanguage);
        }

        $this->accountRepository->save($account);
    }
}
