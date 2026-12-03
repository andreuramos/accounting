<?php

namespace App\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\LogoTooLargeException;

class Logo
{
    public const MAX_BYTES = 1024 * 1024;
    private const MIME_TYPES = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg'];

    public readonly string $mimeType;

    public function __construct(public readonly string $content)
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new LogoTooLargeException(self::MAX_BYTES);
        }
        $image = @getimagesizefromstring($content);
        if (false === $image || !isset(self::MIME_TYPES[$image[2]])) {
            throw new InvalidArgumentException('logo', 'must be a PNG or JPEG image');
        }
        $this->mimeType = self::MIME_TYPES[$image[2]];
    }

    public function dataUri(): string
    {
        return 'data:' . $this->mimeType . ';base64,' . base64_encode($this->content);
    }
}
