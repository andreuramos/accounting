<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetExpense\GetExpenseCommand;
use App\Application\UseCase\GetExpense\GetExpenseUseCase;
use App\Domain\Exception\ExpenseNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetExpenseController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetExpenseUseCase $getExpenseUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        try {
            $expense = ($this->getExpenseUseCase)(new GetExpenseCommand(
                $this->authUser->accountId(),
                new Id((int) $request->attributes->get('id')),
            ));
        } catch (ExpenseNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return new ApiResponse($expense);
    }
}
