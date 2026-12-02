<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetAccount\GetAccountCommand;
use App\Application\UseCase\GetAccount\GetAccountUseCase;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;

class GetAccountController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetAccountUseCase $getAccountUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        $account = ($this->getAccountUseCase)(new GetAccountCommand($this->authUser->accountId()));

        return new ApiResponse($account);
    }
}
