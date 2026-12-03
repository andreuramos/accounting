<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetAccountLogo\GetAccountLogoCommand;
use App\Application\UseCase\GetAccountLogo\GetAccountLogoUseCase;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetAccountLogoController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetAccountLogoUseCase $getAccountLogoUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): Response
    {
        $this->auth($request);

        $logo = ($this->getAccountLogoUseCase)(new GetAccountLogoCommand($this->authUser->accountId()));
        if (null === $logo) {
            return new ApiResponse(['error' => 'the account has no logo'], Response::HTTP_NOT_FOUND);
        }

        return new Response($logo->content, Response::HTTP_OK, [
            'Content-Type' => $logo->mimeType,
            'Cache-Control' => 'no-store',
        ]);
    }
}
