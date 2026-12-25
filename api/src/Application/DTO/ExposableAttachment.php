<?php

namespace App\Application\DTO;

use App\Domain\Entities\Attachment;

class ExposableAttachment
{
    public static function from(Attachment $attachment): array
    {
        return [
            'id' => $attachment->id->getInt(),
            'filename' => $attachment->filename,
            'mime_type' => $attachment->type->value,
            'size_bytes' => $attachment->sizeBytes,
        ];
    }
}
