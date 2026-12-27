<?php

namespace App\Services\Storefront;

use App\Models\Setting;

/**
 * Typed reader for the admin-editable "storefront" settings group
 * (Admin → Settings → Storefront & Offers): shipping fallback, free-shipping
 * and gift thresholds, voucher rules, and the Instagram profile link.
 *
 * Every business number the customer-facing offers depend on is read from
 * here so the cart bar, checkout, shipping calculation and voucher issuing
 * can never disagree with each other.
 */
class StorefrontSettings
{
    /**
     * Fallback until an admin saves Settings → Storefront & Offers (confirmed by the client 2026-12-19). The saved
     * value always wins; never write the amount anywhere else.
     */
    public const DEFAULT_FREE_SHIPPING_THRESHOLD = 499.0;

    /**
     * Charged below the threshold when no zone rate fits and the saved value is missing or unusable (confirmed by the
     * client 2026-12-27). Free shipping must always be somebody's decision, never the result of an empty field.
     */
    public const DEFAULT_FLAT_SHIPPING_CHARGE = 60.0;

    /** Placeholder for admin-written text (FAQ answers, CMS pages, benefit cards): replaced with the live threshold. */
    public const THRESHOLD_TOKEN = '{free_shipping_threshold}';

    public const DEFAULT_GIFT_VOUCHER_THRESHOLD = 999.0;

    public const DEFAULT_VOUCHER_VALUE = 150.0;

    /** Used only when the admin has not set a validity — see voucherValidityDays(). */
    public const DEFAULT_VOUCHER_VALIDITY_DAYS = 365;

    /** @return array<string, string|null> */
    public function all(): array
    {
        return Setting::cached('storefront');
    }

    private function number(string $key, ?float $default): ?float
    {
        $value = $this->all()[$key] ?? null;

        return ($value === null || $value === '') ? $default : (float) $value;
    }

    /** Orders at/above this (after discount, before shipping) ship free. */
    public function freeShippingThreshold(): float
    {
        return $this->positive('free_shipping_threshold') ?? self::DEFAULT_FREE_SHIPPING_THRESHOLD;
    }

    /**
     * Flat charge applied below the free-shipping threshold when no shipping
     * zone/rate matches. Missing, zero, negative or not a number: the default.
     */
    public function flatShippingCharge(): float
    {
        return $this->positive('flat_shipping_charge') ?? self::DEFAULT_FLAT_SHIPPING_CHARGE;
    }

    /** True while the shop runs on the built-in shipping amounts because a saved one is missing or unusable. */
    public function shippingNeedsSaving(): bool
    {
        return $this->positive('flat_shipping_charge') === null || $this->positive('free_shipping_threshold') === null;
    }

    /** The saved amount, or null when it is missing, zero, negative or not a plain number. */
    private function positive(string $key): ?float
    {
        $value = $this->all()[$key] ?? null;

        return is_numeric($value) && is_finite((float) $value) && (float) $value > 0 ? (float) $value : null;
    }

    /** Admin-written text with the free-shipping token filled in, so it can never quote an old amount. */
    public function fillTokens(?string $text): string
    {
        return str_replace(self::THRESHOLD_TOKEN, $this->formatMoney($this->freeShippingThreshold()), (string) $text);
    }

    /** Second offer tier: free shipping + gift + voucher. */
    public function giftVoucherThreshold(): float
    {
        return $this->number('gift_voucher_threshold', self::DEFAULT_GIFT_VOUCHER_THRESHOLD);
    }

    public function voucherValue(): float
    {
        return $this->number('voucher_value', self::DEFAULT_VOUCHER_VALUE);
    }

    public function voucherMinimumOrder(): float
    {
        return $this->number('voucher_min_order', 0.0);
    }

    public function voucherValidityDays(): int
    {
        $days = $this->number('voucher_validity_days', null);

        return $days !== null && $days > 0 ? (int) $days : self::DEFAULT_VOUCHER_VALIDITY_DAYS;
    }

    /**
     * Product-listing display switches (Admin → Settings → Storefront & Offers). Each is independent and only hides
     * or shows — switching one off never deletes a stored MRP or a review. Default on, which shows nothing extra
     * until a variant has an enabled MRP or a product has an approved review.
     */
    public function showComparisonPrice(): bool
    {
        return $this->flag('show_comparison_price', true);
    }

    public function showRating(): bool
    {
        return $this->flag('show_rating', true);
    }

    public function showRatingCount(): bool
    {
        return $this->flag('show_rating_count', true);
    }

    /** Homepage sections an admin can switch off (Settings → Storefront & Offers). All are on unless switched off. */
    public const HOME_SECTIONS = [
        'categories' => 'Shop by category',
        'popular' => 'Popular products',
        'price_bands' => 'Explore our range (price bands)',
        'collections' => 'Tag collections (Bio-Enzyme, 365 Days Lowest Price)',
        'deals' => 'Sale of the month',
        'new_arrivals' => 'New arrivals',
        'featured' => 'Featured products',
        'story' => 'Our story',
        'testimonials' => 'Customer testimonials',
        'news' => 'Latest news / blog',
        'reels' => 'Reels and Instagram',
    ];

    public function showHomeSection(string $key): bool
    {
        return $this->flag('home_show_'.$key, true);
    }

    private function flag(string $key, bool $default): bool
    {
        $value = $this->all()[$key] ?? null;

        return ($value === null || $value === '') ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function instagramUrl(): ?string
    {
        $url = trim((string) ($this->all()['instagram_url'] ?? ''));

        return $url !== '' ? $url : null;
    }

    /**
     * The two customer-facing offers, lowest first, each tagged with
     * whether an eligible amount has unlocked it and how much is left.
     *
     * @return array<int, array{threshold: float, title: string, perks: array<int, string>, unlocked: bool, remaining: float}>
     */
    public function offers(float $eligibleAmount): array
    {
        $tiers = [
            [
                'threshold' => $this->freeShippingThreshold(),
                'perks' => ['Free Shipping', 'Surprise Sustainable Gift'],
            ],
            [
                'threshold' => $this->giftVoucherThreshold(),
                'perks' => ['Free Shipping', 'Surprise Gift', '₹'.$this->formatMoney($this->voucherValue()).' voucher for your next shopping'],
            ],
        ];

        return array_map(fn (array $tier) => $tier + [
            'title' => 'Orders of ₹'.$this->formatMoney($tier['threshold']).' or more',
            'unlocked' => $eligibleAmount >= $tier['threshold'],
            'remaining' => round(max(0, $tier['threshold'] - $eligibleAmount), 2),
        ], $tiers);
    }

    public function formatMoney(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }
}
