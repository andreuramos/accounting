<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetIncome\GetIncomeCommand;
use App\Application\UseCase\GetIncome\GetIncomeUseCase;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetIncomeController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetIncomeUseCase $getIncomeUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        try {
            $income = ($this->getIncomeUseCase)(new GetIncomeCommand(
                $this->authUser->accountId(),
                new Id((int) $request->attributes->get('id')),
            ));
        } catch (TransactionNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return new ApiResponse($income);
    }
}
