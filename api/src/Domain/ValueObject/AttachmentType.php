<?php

namespace App\Domain\ValueObject;

enum AttachmentType: string
{
    case Pdf = 'application/pdf';
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Heic = 'image/heic';

    // the major brand of the ftyp box that opens an ISO media file; iPhones write heic
    private const HEIF_BRANDS = ['heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'mif1', 'msf1'];

    /** From the first bytes of the content, never from a file name; null when it is none of them. */
    public static function fromContent(string $content): ?self
    {
        return match (true) {
            str_starts_with($content, '%PDF-') => self::Pdf,
            str_starts_with($content, "\xFF\xD8\xFF") => self::Jpeg,
            str_starts_with($content, "\x89PNG\r\n\x1A\n") => self::Png,
            'ftyp' === substr($content, 4, 4) && in_array(substr($content, 8, 4), self::HEIF_BRANDS, true)
                => self::Heic,
            default => null,
        };
    }
}
