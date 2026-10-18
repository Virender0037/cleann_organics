<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Models\ProductVariant;
use Illuminate\Validation\Validator;

/**
 * The variant comparison price (MRP): optional, display-only, and — when switched on — it must be a real number above
 * what the shopper actually pays for the smallest quantity, so the storefront can never show a 0% or negative
 * "discount". Shared by the create and edit variant requests.
 */
trait ValidatesComparisonPrice
{
    /** An unticked "Show comparison price" checkbox sends nothing: store it as off rather than leaving it unchanged. */
    protected function prepareForValidation(): void
    {
        $this->merge(['mrp_enabled' => $this->boolean('mrp_enabled')]);
    }

    /** @return array<string, array<int, string>> */
    protected function comparisonPriceRules(): array
    {
        return [
            'mrp_enabled' => ['nullable', 'boolean'],
            'mrp' => ['nullable', 'required_if_accepted:mrp_enabled', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999.99'],
        ];
    }

    protected function withValidatorComparisonPrice(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->boolean('mrp_enabled') || $validator->errors()->has('mrp') || ! is_numeric($this->input('mrp'))) {
                return;
            }

            // Same rule the storefront uses for the selling price: the smallest-quantity tier of the submitted pricing.
            $sellingPrice = (new ProductVariant($this->only([
                'enable_tiered_pricing', 'single_quantity', 'single_price', 'standard_quantity', 'standard_price', 'discount_quantity', 'discount_price',
            ])))->headlinePrice();

            if ($sellingPrice === null) {
                $validator->errors()->add('mrp', 'Set a selling price before enabling a comparison price.');
            } elseif ((float) $this->input('mrp') <= $sellingPrice) {
                $validator->errors()->add('mrp', 'The comparison price (MRP) must be higher than the selling price of ₹'.number_format($sellingPrice, 2).'.');
            }
        });
    }
}
