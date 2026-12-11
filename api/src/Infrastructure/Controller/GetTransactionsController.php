<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetTransactions\GetTransactionsCommand;
use App\Application\UseCase\GetTransactions\GetTransactionsUseCase;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;

class GetTransactionsController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetTransactionsUseCase $getTransactionsUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        return new ApiResponse(($this->getTransactionsUseCase)(new GetTransactionsCommand(
            $this->authUser->accountId(),
            TransactionDirection::from($request->attributes->get('direction')),
        )));
    }
}
