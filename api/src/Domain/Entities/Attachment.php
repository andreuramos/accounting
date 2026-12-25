<?php

namespace App\Domain\Entities;

use App\Domain\Exception\AttachmentTooLargeException;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\AttachmentType;
use App\Domain\ValueObject\Id;

/** A file of an income or an expense: its invoice or ticket, as a PDF or a picture. */
class Attachment
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    private const MAX_FILENAME_LENGTH = 255;

    public function __construct(
        public readonly Id $id,
        public readonly Id $accountId,
        public readonly Id $transactionId,
        public readonly string $filename,
        public readonly AttachmentType $type,
        public readonly int $sizeBytes,
    ) {
    }

    /**
     * @throws AttachmentTooLargeException
     * @throws InvalidArgumentException when it is not a PDF, JPEG, PNG or HEIC file, or has no name
     */
    public static function upload(Id $accountId, Id $transactionId, string $filename, string $content): self
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new AttachmentTooLargeException(self::MAX_BYTES);
        }
        $type = AttachmentType::fromContent($content);
        if (null === $type) {
            throw new InvalidArgumentException('file', 'must be a PDF, JPEG, PNG or HEIC file');
        }
        // the name is only shown and offered when downloading: the file is stored under its id
        $name = mb_substr(trim(basename(str_replace('\\', '/', $filename))), -self::MAX_FILENAME_LENGTH);
        if ('' === $name) {
            throw new InvalidArgumentException('file', 'must have a name');
        }

        return new self(new Id(null), $accountId, $transactionId, $name, $type, strlen($content));
    }

    public function withId(Id $id): self
    {
        return new self($id, $this->accountId, $this->transactionId, $this->filename, $this->type, $this->sizeBytes);
    }
}
