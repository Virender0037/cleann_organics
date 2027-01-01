<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The packed parcel, as measured by the admin. Units match NimbusPost's create-shipment API: grams and centimetres.
 * NimbusPost v2 requires all three dimensions to book, so they are required here. Limits are the documented
 * Package schema's: weight up to 32 kg, each dimension 0.5–999.99 cm.
 */
class CreateShipmentRequest extends FormRequest
{
    public const MAX_WEIGHT_GRAMS = 32000;

    public const MIN_DIMENSION_CM = 0.5;

    public const MAX_DIMENSION_CM = 999.99;

    protected $errorBag = 'shipment';

    public function rules(): array
    {
        $dimension = ['required', 'numeric', 'min:'.self::MIN_DIMENSION_CM, 'max:'.self::MAX_DIMENSION_CM];

        return [
            'package_weight_grams' => ['required', 'integer', 'min:1', 'max:'.self::MAX_WEIGHT_GRAMS],
            'package_length_cm' => $dimension,
            'package_width_cm' => $dimension,
            'package_height_cm' => $dimension,
        ];
    }

    /**
     * A parcel cannot weigh less than the products in it. Too little weight means extra courier charges afterwards, so it
     * has to be confirmed. Products without a recorded weight are left out of the sum.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $order = $this->route('order');

            if ($validator->errors()->isNotEmpty() || ! $order instanceof Order || $this->boolean('weight_confirmed')) {
                return;
            }

            $known = (int) $order->items->sum(fn ($item) => (int) round((float) $item->weight * 1000) * (int) $item->quantity);

            if ($this->integer('package_weight_grams') < $known) {
                $validator->errors()->add('package_weight_grams', "The products alone weigh {$known} g according to the catalogue. Check the scale, or tick the box to confirm your figure.");
                $this->session()->flash('confirm_weight', true);
            }
        });
    }

    public function attributes(): array
    {
        return [
            'package_weight_grams' => 'package weight (g)',
            'package_length_cm' => 'length (cm)',
            'package_width_cm' => 'width (cm)',
            'package_height_cm' => 'height (cm)',
        ];
    }
}
