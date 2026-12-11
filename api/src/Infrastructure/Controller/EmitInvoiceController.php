<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\EmitInvoice\EmitInvoiceCommand;
use App\Application\UseCase\EmitInvoice\EmitInvoiceUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\InvoiceLinesValidator;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class EmitInvoiceController extends AuthorizedController
{
    protected const MANDATORY_PARAMETERS = [
        'customer_name', 'customer_tax_name',
        'customer_tax_number', 'customer_tax_address',
        'customer_tax_zip_code', 'date', 'lines',
    ];

    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly EmitInvoiceUseCase $emitInvoiceUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $requestContent = json_decode($request->getContent(), true);
        $this->guardMandatoryParameters($requestContent);

        try {
            InvoiceLinesValidator::guard($requestContent['lines']);
            $invoiceNumber = ($this->emitInvoiceUseCase)(new EmitInvoiceCommand(
                $this->authUser,
                $requestContent['customer_name'],
                $requestContent['customer_tax_name'],
                $requestContent['customer_tax_number'],
                $requestContent['customer_tax_address'],
                $requestContent['customer_tax_zip_code'],
                date_create($requestContent['date']),
                $requestContent['lines'],
                RequestValidator::nullableLanguage('customer_language', $requestContent),
            ));
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new ApiResponse(
            [
            'invoice_number' => (string) $invoiceNumber,
            ]
        );
    }
}
