<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\UpdateAccount\UpdateAccountCommand;
use App\Application\UseCase\UpdateAccount\UpdateAccountUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateAccountController extends AuthorizedController
{
    protected const MANDATORY_PARAMETERS = ['iban'];

    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly UpdateAccountUseCase $updateAccountUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $content = json_decode($request->getContent(), true);
        $this->guardMandatoryParameters($content);
        if (null !== $content['iban'] && !is_string($content['iban'])) {
            return new ApiResponse(['error' => 'iban: must be a string or null'], Response::HTTP_BAD_REQUEST);
        }

        try {
            ($this->updateAccountUseCase)(
                new UpdateAccountCommand($this->authUser->accountId(), $content['iban'])
            );
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new ApiResponse([]);
    }
}
