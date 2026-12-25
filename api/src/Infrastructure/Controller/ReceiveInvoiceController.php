<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceCommand;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\InvoiceLinesValidator;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ReceiveInvoiceController extends AuthorizedController
{
    private const MANDATORY_PARAMETERS = [
        "provider_name", "provider_tax_name", "provider_tax_number",
        "provider_tax_address", "provider_tax_zip_code", "invoice_number",
        "date", "lines",
    ];

    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly ReceiveInvoiceUseCase $useCase,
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
            $expenseId = $this->receive($requestContent);
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new ApiResponse(['expense_id' => $expenseId->getInt()], 201);
    }

    private function receive(array $requestContent): Id
    {
        $command = new ReceiveInvoiceCommand(
            $this->authUser,
            $requestContent['provider_name'],
            $requestContent['provider_tax_name'],
            $requestContent['provider_tax_number'],
            $requestContent['provider_tax_address'],
            $requestContent['provider_tax_zip_code'],
            $requestContent['invoice_number'],
            $requestContent['date'],
            $requestContent['lines'],
            RequestValidator::expenseCategory('category', $requestContent['category'] ?? null),
            RequestValidator::text('concept', $requestContent['concept'] ?? null),
            RequestValidator::nullableDate('paid_on', $requestContent['paid_on'] ?? null),
            RequestValidator::optionalDeductibility($requestContent),
        );
        return ($this->useCase)($command);
    }

    protected function guardMandatoryParameters(?array $content): void
    {
        foreach (self::MANDATORY_PARAMETERS as $parameter) {
            if (empty($content[$parameter])) {
                throw new MissingMandatoryParameterException($parameter);
            }
        }
    }
}
