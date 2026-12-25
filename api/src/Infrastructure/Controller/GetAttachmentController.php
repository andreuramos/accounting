<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\GetAttachment\GetAttachmentCommand;
use App\Application\UseCase\GetAttachment\GetAttachmentUseCase;
use App\Domain\Exception\AttachmentNotFoundException;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class GetAttachmentController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly GetAttachmentUseCase $getAttachmentUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): Response
    {
        $this->auth($request);

        try {
            $file = ($this->getAttachmentUseCase)(new GetAttachmentCommand(
                $this->authUser->accountId(),
                TransactionDirection::from($request->attributes->get('direction')),
                new Id((int) $request->attributes->get('id')),
                new Id((int) $request->attributes->get('attachmentId')),
            ));
        } catch (TransactionNotFoundException | AttachmentNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        $filename = $file->attachment->filename;
        $asciiFilename = preg_replace('/[^\x20-\x7E]|[\/\\\\%"]/', '_', $filename);

        return new Response($file->content, Response::HTTP_OK, [
            'Content-Type' => $file->attachment->type->value,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                $filename,
                $asciiFilename,
            ),
            // the type was checked from the content when uploaded: never let the browser guess another
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
