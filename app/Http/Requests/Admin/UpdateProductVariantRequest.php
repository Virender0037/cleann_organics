<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesComparisonPrice;
use App\Http\Requests\Admin\Concerns\ValidatesVariantMediaLimits;
use App\Models\ProductVariant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductVariantRequest extends FormRequest
{
    use ValidatesComparisonPrice;
    use ValidatesVariantMediaLimits;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge($this->variantMediaRules(), $this->comparisonPriceRules(), [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'variant_name' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255', Rule::unique(ProductVariant::class)->ignore($this->route('variant'))],
            'barcode' => ['nullable', 'string', 'max:255', Rule::unique(ProductVariant::class)->ignore($this->route('variant'))],
            'unit' => ['nullable', 'in:kg,gram,litre,piece,pack'],
            'size' => ['nullable', 'string', 'max:255'],
            'weight' => ['nullable', 'numeric', 'min:0'],                 // kg
            'length_cm' => ['nullable', 'numeric', 'min:0.1', 'max:500'], // cm — used for NimbusPost parcels
            'width_cm' => ['nullable', 'numeric', 'min:0.1', 'max:500'],
            'height_cm' => ['nullable', 'numeric', 'min:0.1', 'max:500'],
            'color' => ['nullable', 'string', 'max:255'],
            'pack_quantity' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'enable_tiered_pricing' => ['required', 'boolean'],
            'single_quantity' => ['nullable', 'integer', 'min:0'],
            'single_price' => ['nullable', 'numeric', 'min:0'],
            'standard_quantity' => ['nullable', 'integer', 'min:0', 'required_if:enable_tiered_pricing,1'],
            'standard_price' => ['nullable', 'numeric', 'min:0', 'required_if:enable_tiered_pricing,1'],
            'discount_quantity' => ['nullable', 'integer', 'min:0', 'required_if:enable_tiered_pricing,1'],
            'discount_price' => ['nullable', 'numeric', 'min:0', 'required_if:enable_tiered_pricing,1'],
            'stock_quantity' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'stock_was' => ['nullable', 'integer', 'min:0'], // the figure the form was opened with
            'low_stock_quantity' => ['nullable', 'integer', 'min:0'],
            'stock_status' => ['required', 'in:in_stock,out_of_stock'],
            'is_default' => ['required', 'boolean'],
            'status' => ['required', 'in:active,inactive'],
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $this->withValidatorMediaLimits($validator, $this->route('variant'));
        $this->withValidatorComparisonPrice($validator);
    }
}
