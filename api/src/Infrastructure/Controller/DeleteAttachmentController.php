<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\DeleteAttachment\DeleteAttachmentCommand;
use App\Application\UseCase\DeleteAttachment\DeleteAttachmentUseCase;
use App\Domain\Exception\AttachmentNotFoundException;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class DeleteAttachmentController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly DeleteAttachmentUseCase $deleteAttachmentUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        try {
            ($this->deleteAttachmentUseCase)(new DeleteAttachmentCommand(
                $this->authUser->accountId(),
                TransactionDirection::from($request->attributes->get('direction')),
                new Id((int) $request->attributes->get('id')),
                new Id((int) $request->attributes->get('attachmentId')),
            ));
        } catch (TransactionNotFoundException | AttachmentNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return new ApiResponse([]);
    }
}
