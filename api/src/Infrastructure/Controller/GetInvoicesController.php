<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetInvoices\GetInvoicesCommand;
use App\Application\UseCase\GetInvoices\GetInvoicesUseCase;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\InvoiceDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetInvoicesController extends AuthorizedController
{
    private const PAID_VALUES = ['true' => true, 'false' => false];

    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetInvoicesUseCase $getInvoicesUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        $paid = $request->query->get('paid');
        if (null !== $paid && !array_key_exists($paid, self::PAID_VALUES)) {
            return new ApiResponse(['error' => 'paid: must be true or false'], Response::HTTP_BAD_REQUEST);
        }

        $direction = $request->query->get('direction');
        if (null !== $direction && null === InvoiceDirection::tryFrom($direction)) {
            return new ApiResponse(
                ['error' => 'direction: must be emitted or received'],
                Response::HTTP_BAD_REQUEST,
            );
        }

        [$from, $to, $emittedBy, $receivedBy] = $this->extractFilters($request);
        $command = new GetInvoicesCommand(
            $this->authUser->accountId(),
            $from,
            $to,
            $emittedBy,
            $receivedBy,
            null === $paid ? null : self::PAID_VALUES[$paid],
            null === $direction ? null : InvoiceDirection::from($direction),
        );

        $result = ($this->getInvoicesUseCase)($command);

        return new ApiResponse($result->__toArray());
    }

    private function extractFilters(Request $request): array
    {
        $from = $request->query->get('from') ?
            new \DateTime($request->query->get('from')) : null;
        $to = $request->query->get('to') ?
            new \DateTime($request->query->get('to')) : null;
        $emittedBy = $request->query->get('emitted_by');
        $receivedBy = $request->query->get('received_by');

        return array($from, $to, $emittedBy, $receivedBy);
    }
}
