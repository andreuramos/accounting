<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetInvoicePdf\GetInvoicePdfCommand;
use App\Application\UseCase\GetInvoicePdf\GetInvoicePdfUseCase;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Exception\InvoicePdfNotReadyException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetInvoicePdfController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetInvoicePdfUseCase $getInvoicePdfUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): Response
    {
        $this->auth($request);
        $invoiceNumber = (string) $request->query->get('number', '');
        if ('' === $invoiceNumber) {
            throw new MissingMandatoryParameterException('number');
        }

        try {
            $pdf = ($this->getInvoicePdfUseCase)(
                new GetInvoicePdfCommand($this->authUser->accountId(), $invoiceNumber)
            );
        } catch (InvoiceNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (InvoicePdfNotReadyException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_CONFLICT);
        }

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                "invoice-$invoiceNumber.pdf",
                'invoice.pdf',
            ),
        ]);
    }
}
