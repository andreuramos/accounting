<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\SetUserTaxData\SetUserTaxDataCommand;
use App\Application\UseCase\SetUserTaxData\SetUserTaxDataUseCase;
use App\Domain\Exception\TaxIdentityAlreadySetException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class SetUserTaxDataController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly SetUserTaxDataUseCase $setTaxDataUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    protected const MANDATORY_PARAMETERS = [
        'tax_name',
        'tax_number',
        'tax_address_street',
        'tax_address_zip_code',
    ];

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $content = json_decode($request->getContent(), true);
        $this->guardMandatoryParameters($content);

        $command = new SetUserTaxDataCommand(
            $this->authUser,
            $content['tax_name'],
            $content['tax_number'],
            $content['tax_address_street'],
            $content['tax_address_zip_code'],
        );
        try {
            ($this->setTaxDataUseCase)($command);
        } catch (TaxIdentityAlreadySetException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_CONFLICT);
        }

        return new ApiResponse([]);
    }
}
