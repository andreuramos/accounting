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
        $iban = null === $command->iban ? null : new Iban($command->iban);

        $this->accountRepository->save($account->withIban($iban));
    }
}
