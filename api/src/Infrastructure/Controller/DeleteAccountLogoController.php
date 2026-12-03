<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\DeleteAccountLogo\DeleteAccountLogoCommand;
use App\Application\UseCase\DeleteAccountLogo\DeleteAccountLogoUseCase;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;

class DeleteAccountLogoController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly DeleteAccountLogoUseCase $deleteAccountLogoUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        ($this->deleteAccountLogoUseCase)(new DeleteAccountLogoCommand($this->authUser->accountId()));

        return new ApiResponse([]);
    }
}
