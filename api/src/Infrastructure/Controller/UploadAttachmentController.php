<?php

namespace App\Infrastructure\Controller;

use App\Application\UseCase\UploadAttachment\UploadAttachmentCommand;
use App\Application\UseCase\UploadAttachment\UploadAttachmentUseCase;
use App\Domain\Entities\Attachment;
use App\Domain\Exception\AttachmentTooLargeException;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\ApiResponse;
use App\Infrastructure\Auth\JWTDecoder;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** One file, sent as multipart/form-data in the field "file". */
class UploadAttachmentController extends AuthorizedController
{
    public function __construct(
        JWTDecoder $tokenDecoder,
        UserRepositoryInterface $userRepository,
        private readonly UploadAttachmentUseCase $uploadAttachmentUseCase,
    ) {
        parent::__construct($tokenDecoder, $userRepository);
    }

    public function __invoke(Request $request): ApiResponse
    {
        $this->auth($request);

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new ApiResponse(['error' => 'file: is required'], Response::HTTP_BAD_REQUEST);
        }
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return $this->tooLarge(new AttachmentTooLargeException(Attachment::MAX_BYTES));
        }
        if (!$file->isValid()) {
            throw new \RuntimeException('Upload failed: ' . $file->getErrorMessage());
        }

        try {
            $attachment = ($this->uploadAttachmentUseCase)(new UploadAttachmentCommand(
                $this->authUser->accountId(),
                TransactionDirection::from($request->attributes->get('direction')),
                new Id((int) $request->attributes->get('id')),
                $file->getClientOriginalName(),
                (string) file_get_contents($file->getPathname()),
            ));
        } catch (TransactionNotFoundException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (AttachmentTooLargeException $exception) {
            return $this->tooLarge($exception);
        } catch (InvalidArgumentException $exception) {
            return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new ApiResponse($attachment, Response::HTTP_CREATED);
    }

    private function tooLarge(AttachmentTooLargeException $exception): ApiResponse
    {
        return new ApiResponse(['error' => $exception->getMessage()], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
    }
}
