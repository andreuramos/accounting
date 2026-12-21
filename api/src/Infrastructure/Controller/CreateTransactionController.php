<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\CreateTransaction\CreateTransactionCommand;
use App\Application\UseCase\CreateTransaction\CreateTransactionUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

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

        $direction = TransactionDirection::from($request->attributes->get('direction'));
        try {
            $command = new CreateTransactionCommand(
                $this->authUser->accountId(),
                $direction,
                RequestValidator::positiveInteger('amount', $requestContent['amount']),
                RequestValidator::text('description', $requestContent['description']),
                RequestValidator::date('date', $requestContent['date'])->format('Y-m-d'),
                TransactionDirection::Expense === $direction
                    ? RequestValidator::expenseCategory('category', $requestContent['category'] ?? null)
                    : null,
                TransactionDirection::Expense === $direction
                    ? RequestValidator::optionalDeductibility($requestContent)
                    : null,
            );
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        $createdId = ($this->createTransactionUseCase)($command);

        return new ApiResponse(['id' => $createdId->getInt()]);
    }
}
