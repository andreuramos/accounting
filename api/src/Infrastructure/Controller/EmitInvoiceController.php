<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\EmitInvoice\EmitInvoiceCommand;
use App\Application\UseCase\EmitInvoice\EmitInvoiceUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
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
    private const LINE_PARAMETERS = [
        'amount', 'concept', 'quantity', 'vat_percent',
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
        $this->guardInvoiceLines($requestContent['lines']);

        try {
            $this->guardEquivalenceSurcharges($requestContent['lines']);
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

    private function guardInvoiceLines(?array $requestLines): void
    {
        foreach ($requestLines as $line_number => $requestLine) {
            foreach (self::LINE_PARAMETERS as $parameter) {
                if (!$this->hasValue($requestLine, $parameter)) {
                    throw new MissingMandatoryParameterException($parameter . " (in the line $line_number)");
                }
            }
        }
    }

    private function guardEquivalenceSurcharges(array $requestLines): void
    {
        foreach ($requestLines as $line_number => $requestLine) {
            if (!is_numeric($requestLine['equivalence_surcharge_percent'] ?? 0)) {
                throw new InvalidArgumentException(
                    "equivalence_surcharge_percent (in the line $line_number)",
                    'must be a number',
                );
            }
        }
    }

    private function hasValue(array $line, string $parameter): bool
    {
        if ('vat_percent' === $parameter) {
            return isset($line[$parameter]) && is_numeric($line[$parameter]);
        }

        return !empty($line[$parameter]);
    }
}
