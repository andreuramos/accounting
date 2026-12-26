<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\EmitInvoice\EmitInvoiceCommand;
use App\Application\UseCase\EmitInvoice\EmitInvoiceUseCase;
use App\Application\UseCase\RecordSimplifiedInvoice\RecordSimplifiedInvoiceCommand;
use App\Application\UseCase\RecordSimplifiedInvoice\RecordSimplifiedInvoiceUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\InvoiceKind;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\InvoiceLinesValidator;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class EmitInvoiceController extends AuthorizedController
{
    private const FULL_INVOICE_PARAMETERS = [
        'customer_name', 'customer_tax_name',
        'customer_tax_number', 'customer_tax_address',
        'customer_tax_zip_code', 'date', 'lines',
    ];
    private const SIMPLIFIED_INVOICE_PARAMETERS = ['date', 'concept', 'lines'];

    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly EmitInvoiceUseCase $emitInvoiceUseCase,
        private readonly RecordSimplifiedInvoiceUseCase $recordSimplifiedInvoiceUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $requestContent = json_decode($request->getContent(), true);
        if (!is_array($requestContent)) {
            throw new MissingMandatoryParameterException('all');
        }

        try {
            return match ($this->kind($requestContent)) {
                InvoiceKind::Full => $this->emit($requestContent),
                InvoiceKind::Simplified => $this->recordSimplified($requestContent),
            };
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    private function kind(array $requestContent): InvoiceKind
    {
        $value = $requestContent['kind'] ?? InvoiceKind::Full->value;
        $kind = is_string($value) ? InvoiceKind::tryFrom($value) : null;
        if (null === $kind) {
            $values = array_column(InvoiceKind::cases(), 'value');
            throw new InvalidArgumentException('kind', 'must be one of ' . implode(', ', $values));
        }

        return $kind;
    }

    private function emit(array $requestContent): ApiResponse
    {
        $this->guardParameters(self::FULL_INVOICE_PARAMETERS, $requestContent);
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

        return new ApiResponse(['invoice_number' => (string) $invoiceNumber]);
    }

    private function recordSimplified(array $requestContent): ApiResponse
    {
        $this->guardParameters(self::SIMPLIFIED_INVOICE_PARAMETERS, $requestContent);
        InvoiceLinesValidator::guardSimplified($requestContent['lines']);
        $incomeId = ($this->recordSimplifiedInvoiceUseCase)(new RecordSimplifiedInvoiceCommand(
            $this->authUser->accountId(),
            RequestValidator::date('date', $requestContent['date']),
            RequestValidator::text('concept', $requestContent['concept']),
            $requestContent['lines'],
        ));

        return new ApiResponse(['income_id' => $incomeId->getInt()], Response::HTTP_CREATED);
    }

    private function guardParameters(array $parameters, array $content): void
    {
        foreach ($parameters as $parameter) {
            if (!array_key_exists($parameter, $content)) {
                throw new MissingMandatoryParameterException($parameter);
            }
        }
    }
}
