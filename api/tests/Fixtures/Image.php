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

    private static function encode(callable $write): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        $write($image);

        return ob_get_clean();
    }
}
