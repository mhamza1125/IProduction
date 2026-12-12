<?php

namespace App\Support\Security;

use GdImage;
use Throwable;

/**
 * Re-encodes uploaded JPEG, PNG and WebP images so hidden metadata (EXIF:
 * camera, GPS location, time; comments) is dropped before they are stored
 * (P16). A JPEG's orientation tag is applied to the pixels first, so the
 * picture still shows the right way up. Other files are left alone; an image
 * GD cannot read is stored unchanged (the type checks already passed).
 */
class ImageSanitizer
{
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Cleans the file in place; returns whether it was re-encoded. */
    public static function clean(string $path, ?string $mime): bool
    {
        if (! in_array($mime, self::TYPES, true) || ! function_exists('imagecreatefromstring')) {
            return false;
        }
        try {
            $data = file_get_contents($path);
            $image = $data === false ? false : @imagecreatefromstring($data);
            if (! $image instanceof GdImage) {
                return false;
            }
            if ($mime === 'image/jpeg') {
                $image = self::orient($image, $path);
            }
            if ($mime !== 'image/jpeg') {
                imagesavealpha($image, true);
            }
            $ok = match ($mime) {
                'image/jpeg' => imagejpeg($image, $path, 90),
                'image/png' => imagepng($image, $path, 6),
                'image/webp' => imagewebp($image, $path, 90),
            };
            clearstatcache(true, $path);

            return $ok;
        } catch (Throwable) {
            return false;
        }
    }

    private static function orient(GdImage $image, string $path): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $rotated = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
