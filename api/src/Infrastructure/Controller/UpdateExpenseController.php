<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\UpdateExpense\UpdateExpenseCommand;
use App\Application\UseCase\UpdateExpense\UpdateExpenseUseCase;
use App\Domain\Exception\ExpenseNotFoundException;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateExpenseController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly UpdateExpenseUseCase $updateExpenseUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $content = json_decode($request->getContent(), true);
        if (!is_array($content)) {
            return new ApiResponse(['error' => 'The body must be a JSON object'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $expense = ($this->updateExpenseUseCase)(new UpdateExpenseCommand(
                $this->authUser->accountId(),
                new Id((int) $request->attributes->get('id')),
                array_key_exists('category', $content)
                    ? RequestValidator::expenseCategory('category', $content['category'])
                    : null,
                RequestValidator::optionalDeductibility($content),
            ));
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (ExpenseNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return new ApiResponse($expense);
    }
}
