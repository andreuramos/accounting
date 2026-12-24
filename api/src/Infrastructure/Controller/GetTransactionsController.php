<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetTransactions\GetTransactionsCommand;
use App\Application\UseCase\GetTransactions\GetTransactionsUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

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

        try {
            $command = new GetTransactionsCommand(
                $this->authUser->accountId(),
                TransactionDirection::from($request->attributes->get('direction')),
                self::optionalDate($request, 'from'),
                self::optionalDate($request, 'to'),
            );
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new ApiResponse(($this->getTransactionsUseCase)($command));
    }

    private static function optionalDate(Request $request, string $field): ?\DateTime
    {
        $value = $request->query->get($field);

        return null === $value ? null : RequestValidator::date($field, $value);
    }
}
