<?php

namespace App\Support;

/**
 * Shrinks an uploaded image in place so it fits inside a box, keeping its aspect ratio (and transparency for
 * PNG/WebP). Used for admin-uploaded site images, which are often exported far larger than they are ever shown.
 *
 * Safe by design, like LogoTrimmer: never upscales or crops; leaves the file untouched when GD is missing, the format
 * is unsupported, the image is already small enough, it is too large to decode safely, or re-encoding fails.
 */
class ImageDownscaler
{
    /**
     * Refuse to decode images larger than this many pixels. GD holds ~4 bytes per pixel for the source plus the
     * resized copy, so 16 MP stays well inside a 128–256 MB memory_limit (a fatal out-of-memory error can't be caught).
     * Same limit as LogoTrimmer; the upload rules cap images at 4000×4000 to match.
     */
    public const MAX_PIXELS = 16_000_000;

    /** @return bool true when the file was rewritten */
    public static function fit(string $path, int $maxWidth, int $maxHeight): bool
    {
        if (! extension_loaded('gd') || ! is_file($path)) {
            return false;
        }

        $info = @getimagesize($path);
        if (! $info || $info[0] * $info[1] > self::MAX_PIXELS) {
            return false;
        }

        [$width, $height, $type] = $info;
        // A phone JPEG stores its pixels sideways plus an EXIF Orientation tag; re-encoding drops the tag, so the
        // rotation is applied to the pixels first (and the box is checked against the upright size).
        $orientation = $type === IMAGETYPE_JPEG ? self::exifOrientation($path) : 1;
        if (in_array($orientation, [5, 6, 7, 8], true)) {
            [$width, $height] = [$height, $width];
        }

        $scale = min($maxWidth / $width, $maxHeight / $height);

        if ($scale >= 1) {
            return false; // untouched file: browsers apply the EXIF orientation themselves
        }

        $image = match ($type) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if (! $image) {
            return false;
        }

        $image = self::applyOrientation($image, $orientation);

        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));

        $resized = imagecreatetruecolor($newW, $newH);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagefill($resized, 0, 0, imagecolorallocatealpha($resized, 0, 0, 0, 127));
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newW, $newH, imagesx($image), imagesy($image));

        // Encode to a temp file first so a failed write can never leave a half-written image behind.
        $tmp = $path.'.tmp';
        $saved = match ($type) {
            IMAGETYPE_PNG => imagepng($resized, $tmp, 9),
            IMAGETYPE_JPEG => imagejpeg($resized, $tmp, 85),
            default => imagewebp($resized, $tmp, 85),
        };

        imagedestroy($image);
        imagedestroy($resized);

        if (! $saved || ! @rename($tmp, $path)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    /** The decoded picture of a phone JPEG, turned the way browsers show it. */
    public static function upright(\GdImage $image, string $path, int $type): \GdImage
    {
        return $type === IMAGETYPE_JPEG ? self::applyOrientation($image, self::exifOrientation($path)) : $image;
    }

    private static function exifOrientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data($path);

        return is_array($exif) && isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
    }

    /** Rotates/flips the decoded pixels so they are upright for the given EXIF orientation (1–8). */
    private static function applyOrientation(\GdImage $image, int $orientation): \GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270, // imagerotate turns anticlockwise
            7, 8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return $image;
        }
        imagedestroy($image);

        return $rotated;
    }
}
