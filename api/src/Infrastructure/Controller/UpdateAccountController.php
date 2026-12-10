<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\UpdateAccount\UpdateAccountCommand;
use App\Application\UseCase\UpdateAccount\UpdateAccountUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateAccountController extends AuthorizedController
{
    private const PARAMETERS = ['iban', 'default_language'];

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
        if (!is_array($content) || [] === array_intersect(self::PARAMETERS, array_keys($content))) {
            return new ApiResponse(
                ['error' => 'Send at least one of ' . implode(', ', self::PARAMETERS)],
                Response::HTTP_BAD_REQUEST,
            );
        }
        $iban = $content['iban'] ?? null;
        if (null !== $iban && !is_string($iban)) {
            return new ApiResponse(['error' => 'iban: must be a string or null'], Response::HTTP_BAD_REQUEST);
        }

        try {
            ($this->updateAccountUseCase)(new UpdateAccountCommand(
                $this->authUser->accountId(),
                $iban,
                removeIban: array_key_exists('iban', $content) && null === $iban,
                defaultLanguage: RequestValidator::optionalLanguage('default_language', $content),
            ));
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new ApiResponse([]);
    }
}
