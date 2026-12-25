<?php

namespace App\Infrastructure\Service;

use App\Domain\Entities\Attachment;
use App\Domain\Service\AttachmentStorageInterface;

/** Keeps each file as <directory>/<account id>/<attachment id>: no part of the path comes from the user. */
class LocalAttachmentStorage implements AttachmentStorageInterface
{
    public function __construct(private readonly string $directory)
    {
    }

    public function save(Attachment $attachment, string $content): void
    {
        $accountDirectory = $this->directory . '/' . $attachment->accountId->getInt();
        if (!is_dir($accountDirectory) && !@mkdir($accountDirectory, 0750, true) && !is_dir($accountDirectory)) {
            throw new \RuntimeException("Could not create the directory $accountDirectory");
        }
        if (false === @file_put_contents($this->path($attachment), $content)) {
            throw new \RuntimeException('Could not save the file of attachment ' . $attachment->id);
        }
    }

    public function read(Attachment $attachment): string
    {
        $content = @file_get_contents($this->path($attachment));
        if (false === $content) {
            throw new \RuntimeException('Could not read the file of attachment ' . $attachment->id);
        }

        return $content;
    }

    public function delete(Attachment $attachment): void
    {
        $path = $this->path($attachment);
        if (file_exists($path) && !@unlink($path)) {
            throw new \RuntimeException('Could not delete the file of attachment ' . $attachment->id);
        }
    }

    private function path(Attachment $attachment): string
    {
        return $this->directory . '/' . $attachment->accountId->getInt() . '/' . $attachment->id->getInt();
    }
}
