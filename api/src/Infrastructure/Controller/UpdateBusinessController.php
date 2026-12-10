<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\UpdateBusiness\UpdateBusinessCommand;
use App\Application\UseCase\UpdateBusiness\UpdateBusinessUseCase;
use App\Domain\Exception\BusinessAlreadyExistsException;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateBusinessController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly UpdateBusinessUseCase $updateBusinessUseCase,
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
            $business = ($this->updateBusinessUseCase)(new UpdateBusinessCommand(
                $this->authUser->accountId(),
                new Id((int) $request->attributes->get('id')),
                RequestValidator::optionalText('name', $content),
                RequestValidator::optionalText('tax_name', $content),
                RequestValidator::optionalText('tax_number', $content),
                RequestValidator::optionalText('tax_address', $content),
                RequestValidator::optionalText('tax_zip_code', $content),
                RequestValidator::nullableLanguage('language', $content),
                removeLanguage: array_key_exists('language', $content) && null === $content['language'],
            ));
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (BusinessNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (BusinessAlreadyExistsException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_CONFLICT);
        }

        return new ApiResponse($business);
    }
}
