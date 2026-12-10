<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetBusiness\GetBusinessCommand;
use App\Application\UseCase\GetBusiness\GetBusinessUseCase;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetBusinessController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetBusinessUseCase $getBusinessUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        try {
            $business = ($this->getBusinessUseCase)(new GetBusinessCommand(
                $this->authUser->accountId(),
                new Id((int) $request->attributes->get('id')),
            ));
        } catch (BusinessNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return new ApiResponse($business);
    }
}
