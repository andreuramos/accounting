<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\UpdateInvoice\UpdateInvoiceCommand;
use App\Application\UseCase\UpdateInvoice\UpdateInvoiceUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Validation\RequestValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateInvoiceController extends AuthorizedController
{
    protected const MANDATORY_PARAMETERS = ['paid_on'];

    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly UpdateInvoiceUseCase $updateInvoiceUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);
        $content = json_decode($request->getContent(), true);
        $this->guardMandatoryParameters($content);

        try {
            $invoice = ($this->updateInvoiceUseCase)(new UpdateInvoiceCommand(
                $this->authUser->accountId(),
                (string) $request->attributes->get('number'),
                RequestValidator::nullableDate('paid_on', $content['paid_on']),
            ));
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (InvoiceNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return new ApiResponse($invoice);
    }
}
