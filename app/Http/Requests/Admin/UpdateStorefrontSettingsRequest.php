<?php

namespace App\Http\Requests\Admin;

use App\Services\Storefront\StorefrontSettings;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStorefrontSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'free_shipping_threshold' => ['required', 'numeric', 'min:1', 'max:1000000'],
            // Never empty or 0: that would send orders for free without anybody deciding it.
            'flat_shipping_charge' => ['sometimes', 'required', 'numeric', 'min:1', 'max:100000'],
            'gift_voucher_threshold' => ['required', 'numeric', 'min:0', 'max:1000000', 'gte:free_shipping_threshold'],
            'voucher_value' => ['required', 'numeric', 'min:1', 'max:100000'],
            'voucher_min_order' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'voucher_validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'instagram_url' => ['nullable', 'url', 'max:255'],
            // Display switches (StorefrontSettings::showComparisonPrice/showRating/showRatingCount), stored as '1'/'0'.
            'show_comparison_price' => ['sometimes', 'in:0,1'],
            'show_rating' => ['sometimes', 'in:0,1'],
            'show_rating_count' => ['sometimes', 'in:0,1'],
            ...collect(StorefrontSettings::HOME_SECTIONS)->mapWithKeys(fn ($label, $section) => ['home_show_'.$section => ['sometimes', 'boolean']])->all(),
        ];
    }

    public function messages(): array
    {
        return [
            'flat_shipping_charge.required' => 'Enter the shipping charge. An empty field would not mean free shipping.',
            'flat_shipping_charge.min' => 'The shipping charge must be at least ₹1. To make one area free, use a zone rate of ₹0.',
            'free_shipping_threshold.min' => 'The free-shipping amount must be at least ₹1.',
            'gift_voucher_threshold.gte' => 'The gift & voucher threshold must be at least the free-shipping threshold.',
        ];
    }
}
