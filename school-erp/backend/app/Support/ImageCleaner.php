<?php

declare(strict_types=1);

namespace App\Support;

use App\Support\Http\ProblemException;
use GdImage;

/** Decodes and writes an image again: this drops location data and anything hidden behind a valid header. */
final class ImageCleaner
{
    public static function png(string $bytes, int $maxSide): string
    {
        return self::write($bytes, $maxSide, static fn (GdImage $image) => imagepng($image, null, 6));
    }

    public static function jpeg(string $bytes, int $maxSide): string
    {
        return self::write($bytes, $maxSide, static fn (GdImage $image) => imagejpeg($image, null, 85), true);
    }

    /** @param callable(GdImage): mixed $encode */
    private static function write(string $bytes, int $maxSide, callable $encode, bool $opaque = false): string
    {
        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            throw ProblemException::field('file', 'image_unreadable');
        }

        $scale = min(1, $maxSide / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $target = imagecreatetruecolor($width, $height);

        if ($opaque) {
            imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        } else {
            imagealphablending($target, false);
            imagesavealpha($target, true);
        }

        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        ob_start();
        $encode($target);

        return (string) ob_get_clean();
    }
}
