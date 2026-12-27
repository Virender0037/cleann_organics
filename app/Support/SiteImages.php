<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * The admin-uploaded site images kept in the `general` settings group (Admin → Settings → General), and the one
 * place that resolves which file each storefront slot shows.
 *
 * Header and footer logos are independent: each slot uses its own upload when there is one, else the shared
 * `logo`, else the bundled logo. A slot never picks up the other slot's upload.
 */
final class SiteImages
{
    /**
     * Upload fields: whether to trim empty margins (logos only — LogoTrimmer) and the box the stored file is
     * downscaled into (null = keep as uploaded).
     *
     * @var array<string, array{trim: bool, fit: array{int, int}|null}>
     */
    public const UPLOADS = [
        'logo' => ['trim' => true, 'fit' => [1200, 600]],
        'header_logo' => ['trim' => true, 'fit' => [1200, 600]],
        'footer_logo' => ['trim' => true, 'fit' => [1200, 600]],
        'favicon' => ['trim' => false, 'fit' => null],
        'faq_image' => ['trim' => false, 'fit' => [1600, 2000]],
    ];

    /** Uploads an admin may clear (falling back as described above). The shared logo and favicon are replace-only. */
    public const REMOVABLE = ['header_logo', 'footer_logo', 'faq_image'];

    public const FALLBACK_LOGO = 'images/vertical-logo.jpeg';

    public const FALLBACK_FAQ_IMAGE = 'images/banner/banner-lg-09.png';

    /** @param  array<string, mixed>  $general */
    public static function headerLogoPath(array $general): ?string
    {
        return self::logo($general, 'header_logo')['path'];
    }

    /** @param  array<string, mixed>  $general */
    public static function headerLogoUrl(array $general): string
    {
        return self::logo($general, 'header_logo')['url'];
    }

    /**
     * @param  array<string, mixed>  $general
     * @return array{url: string, dedicated: bool, path: ?string} dedicated = the footer's own upload (made for the dark footer)
     */
    public static function footerLogo(array $general): array
    {
        return self::logo($general, 'footer_logo');
    }

    /** @param  array<string, mixed>  $general */
    public static function faqImageUrl(array $general): string
    {
        return self::versioned($general['faq_image'] ?? null) ?? asset(self::FALLBACK_FAQ_IMAGE);
    }

    /**
     * @param  array<string, mixed>  $general
     * @return array{url: string, dedicated: bool, path: ?string}
     */
    private static function logo(array $general, string $slotKey): array
    {
        if ($own = self::versioned($general[$slotKey] ?? null)) {
            return ['url' => $own, 'dedicated' => true, 'path' => $general[$slotKey]];
        }

        return ['url' => self::versioned($general['logo'] ?? null) ?? asset(self::FALLBACK_LOGO), 'dedicated' => false, 'path' => $general['logo'] ?? null];
    }

    /**
     * Public URL of an uploaded file, or null when it is unset or missing on disk. Carries ?v=<mtime>: the optimise
     * command rewrites files in place, and browsers would otherwise keep showing the old cached image.
     */
    private static function versioned(?string $path): ?string
    {
        if (! $path || storage_image_url($path, '') === '') {
            return null;
        }

        $mtime = @filemtime(Storage::disk('public')->path($path));

        return Storage::url($path).($mtime ? '?v='.$mtime : '');
    }
}
