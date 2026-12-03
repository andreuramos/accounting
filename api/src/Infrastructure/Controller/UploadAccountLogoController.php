<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\UploadAccountLogo\UploadAccountLogoCommand;
use App\Application\UseCase\UploadAccountLogo\UploadAccountLogoUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\LogoTooLargeException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UploadAccountLogoController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly UploadAccountLogoUseCase $uploadAccountLogoUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        try {
            ($this->uploadAccountLogoUseCase)(
                new UploadAccountLogoCommand($this->authUser->accountId(), $request->getContent())
            );
        } catch (LogoTooLargeException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new ApiResponse([]);
    }
}
