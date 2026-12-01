<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetInvoice\GetInvoiceCommand;
use App\Application\UseCase\GetInvoice\GetInvoiceUseCase;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetInvoiceController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetInvoiceUseCase $getInvoiceUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $invoiceNumber = (string) $request->query->get('number', '');
        if ('' === $invoiceNumber) {
            throw new MissingMandatoryParameterException('number');
        }

        try {
            $invoice = ($this->getInvoiceUseCase)(
                new GetInvoiceCommand($this->authUser->accountId(), $invoiceNumber)
            );
        } catch (InvoiceNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return new ApiResponse($invoice);
    }
}
