<?php

namespace Test\Fixtures;

class Image
{
    public static function png(): string
    {
        return self::encode(fn ($image) => imagepng($image));
    }

    public static function jpeg(): string
    {
        return self::encode(fn ($image) => imagejpeg($image));
    }

    public static function gif(): string
    {
        return self::encode(fn ($image) => imagegif($image));
    }

    /** Only the ftyp box that opens a HEIC file, as an iPhone writes it: GD cannot write HEIC. */
    public static function heic(): string
    {
        return "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic" . str_repeat("\x00", 32);
    }

    private static function encode(callable $write): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        $write($image);

        return ob_get_clean();
    }
}
