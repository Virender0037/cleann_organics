<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * Smaller WebP copies of the pictures staff upload, so a phone does not download a 4000-pixel photo for a card.
 *
 * The uploaded file is never changed. Copies live in storage/app/public/sized and can be deleted at any time:
 * `php artisan images:sizes` makes them again. A picture without copies is simply shown as uploaded.
 *
 * No copies are made when they could look wrong or be unsafe to make: animations, CMYK photos, photos with a colour
 * profile other than sRGB (GD would shift their colours), and pictures too large to decode within the memory limit.
 */
class ImageSizes
{
    public const WIDTHS = [160, 320, 480, 640, 960, 1280, 1920];

    private const QUALITY = 82;

    private const FOLDER = 'sized';

    /** @var array<string, array<string, mixed>|null> read once per request */
    private static array $known = [];

    /** Stores an upload on the public disk, unchanged, and makes its copies after the response has been sent. */
    public static function store(UploadedFile $file, string $folder): string|false
    {
        $path = $file->store($folder, 'public');

        if ($path !== false && str_starts_with((string) $file->getMimeType(), 'image/')) {
            defer(fn () => self::make($path));
        }

        return $path;
    }

    /** Deletes an upload together with its copies. */
    public static function delete(?string $path): void
    {
        if (filled($path)) {
            Storage::disk('public')->delete($path);
            self::forget($path);
        }
    }

    /** srcset and sizes attributes for an <img>, or nothing. $sizes: how wide the picture is shown (CSS `sizes`). */
    public static function attributes(?string $path, string $sizes): HtmlString
    {
        $srcset = self::srcset($path);

        return new HtmlString($srcset === '' ? '' : ' srcset="'.e($srcset).'" sizes="'.e($sizes).'"');
    }

    public static function srcset(?string $path): string
    {
        $copies = self::copies($path);

        if (! $copies) {
            return '';
        }

        $disk = Storage::disk('public');

        return implode(', ', array_map(fn (int $width) => $disk->url(self::name($path, $width.'.webp')).'?v='.$copies['stamp'].' '.$width.'w', $copies['widths']));
    }

    /** Makes the copies. Returns why none were made, or null when they are ready. */
    public static function make(string $path): ?string
    {
        $disk = Storage::disk('public');

        if (! extension_loaded('gd') || ! function_exists('imagewebp') || ! $disk->exists($path)) {
            return 'file or WebP support missing';
        }

        $file = $disk->path($path);
        $info = @getimagesize($file);

        if ($why = $info ? self::refused($file, $info) : 'not a picture') {
            return $why;
        }

        $image = @imagecreatefromstring((string) file_get_contents($file));

        if (! $image) {
            return 'cannot be read';
        }

        $image = ImageDownscaler::upright($image, $file, $info[2]);
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        [$width, $height] = [imagesx($image), imagesy($image)];
        $widths = array_values(array_filter(self::WIDTHS, fn (int $w) => $w < $width));

        if ($width <= max(self::WIDTHS)) {
            $widths[] = $width;
        }

        $made = [];
        self::forget($path);

        foreach ($widths as $w) {
            $copy = $w === $width ? $image : imagescale($image, $w, max(1, (int) round($height * $w / $width)), IMG_BICUBIC);
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
            ob_start();
            imagewebp($copy, null, self::QUALITY);
            $bytes = (string) ob_get_clean();

            // A copy that is not smaller than the upload is no use, and larger ones would not be either.
            if ($bytes === '' || strlen($bytes) >= filesize($file)) {
                break;
            }

            $disk->put(self::name($path, $w.'.webp'), $bytes);
            $made[] = $w;
        }

        if ($made === []) {
            return 'already small';
        }

        $disk->put(self::name($path, 'json'), (string) json_encode(['path' => $path, 'width' => $width, 'height' => $height, 'widths' => $made, 'size' => filesize($file), 'stamp' => filemtime($file)]));
        unset(self::$known[$path]);

        return null;
    }

    public static function forget(string $path): void
    {
        Storage::disk('public')->delete([self::name($path, 'json'), ...array_map(fn (int $w) => self::name($path, $w.'.webp'), self::copies($path)['widths'] ?? self::WIDTHS)]);
        unset(self::$known[$path]);
    }

    /** Removes copies whose upload no longer exists. */
    public static function prune(): int
    {
        $disk = Storage::disk('public');
        $gone = 0;

        foreach ($disk->allFiles(self::FOLDER) as $file) {
            if (str_ends_with($file, '.json')) {
                $path = json_decode((string) $disk->get($file), true)['path'] ?? null;

                if (! is_string($path) || ! $disk->exists($path)) {
                    $disk->delete(array_filter($disk->files(dirname($file)), fn ($copy) => str_starts_with($copy, substr($file, 0, -5))));
                    $gone++;
                }
            }
        }

        return $gone;
    }

    /** @return array{widths: list<int>, stamp: int, width: int, height: int}|null null when there are none, or the file was replaced since */
    public static function copies(?string $path): ?array
    {
        if (blank($path)) {
            return null;
        }

        if (! array_key_exists($path, self::$known)) {
            $disk = Storage::disk('public');
            $note = @file_get_contents($disk->path(self::name($path, 'json')));
            $copies = $note ? json_decode($note, true) : null;
            self::$known[$path] = is_array($copies) && $copies['size'] === @filesize($disk->path($path)) && $copies['stamp'] === @filemtime($disk->path($path)) ? $copies : null;
        }

        return self::$known[$path];
    }

    public static function flush(): void
    {
        self::$known = [];
    }

    private static function name(string $path, string $end): string
    {
        $hash = sha1($path);

        return self::FOLDER.'/'.substr($hash, 0, 2).'/'.$hash.($end === 'json' ? '.' : '-').$end;
    }

    /** @param  array<int|string, mixed>  $info  from getimagesize() */
    private static function refused(string $file, array $info): ?string
    {
        $head = (string) file_get_contents($file, false, null, 0, 65536);

        return match (true) {
            ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) => 'format is shown as uploaded',
            $info[0] * $info[1] > ImageDownscaler::MAX_PIXELS => 'too large to decode safely',
            ($info['channels'] ?? 3) === 4 => 'CMYK colours',
            str_contains($head, 'ANIM') && $info[2] === IMAGETYPE_WEBP, str_contains($head, 'acTL') => 'animation',
            // The profile's name is readable text ("sRGB IEC61966-2.1", "Display P3"), in some files with a zero between letters.
            preg_match('/ICC_PROFILE|iCCP|ICCP/', $head) && ! preg_match('/s\x00?R\x00?G\x00?B/i', $head) => 'special colour profile',
            default => null,
        };
    }
}
