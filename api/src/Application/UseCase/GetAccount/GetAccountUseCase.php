<?php

namespace App\Application\UseCase\GetAccount;

use App\Domain\Repository\AccountRepositoryInterface;

class GetAccountUseCase
{
    public function __construct(
        private readonly AccountRepositoryInterface $accountRepository,
    ) {
    }

    public function __invoke(GetAccountCommand $command): array
    {
        $account = $this->accountRepository->getByIdOrFail($command->accountId);

        return [
            'iban' => $account->iban?->value,
            'default_language' => $account->defaultLanguage->value,
        ];
    }
}
