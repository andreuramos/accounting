<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\CreateTransaction\CreateTransactionCommand;
use App\Application\UseCase\CreateTransaction\CreateTransactionUseCase;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;

class CreateTransactionController extends AuthorizedController
{
    protected const MANDATORY_PARAMETERS = ['amount', 'description', 'date'];

    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly CreateTransactionUseCase $createTransactionUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $requestContent = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->guardMandatoryParameters($requestContent);

        $createdId = ($this->createTransactionUseCase)(new CreateTransactionCommand(
            $this->authUser->accountId(),
            TransactionDirection::from($request->attributes->get('direction')),
            (int) $requestContent['amount'],
            $requestContent['description'],
            $requestContent['date'],
        ));

        return new ApiResponse(['id' => $createdId->getInt()]);
    }
}
