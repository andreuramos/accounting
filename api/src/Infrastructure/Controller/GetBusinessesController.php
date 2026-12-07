<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetBusinesses\GetBusinessesCommand;
use App\Application\UseCase\GetBusinesses\GetBusinessesUseCase;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;

class GetBusinessesController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetBusinessesUseCase $getBusinessesUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        return new ApiResponse(
            ($this->getBusinessesUseCase)(new GetBusinessesCommand($this->authUser->accountId()))
        );
    }
}
