<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Services\Shipping\FulfilmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Can you deliver to my PIN code?" on the product page. Says only what NimbusPost actually answered: deliverable, not
 * deliverable, or "could not check". Never a delivery date, and never a guess while NimbusPost is unavailable.
 */
class DeliveryCheckController extends Controller
{
    public function __invoke(Request $request, FulfilmentService $fulfilment): JsonResponse
    {
        $data = $request->validate([
            'pincode' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'variant' => ['nullable', 'integer'],
        ], ['pincode.*' => 'Enter a 6-digit PIN code.']);

        $variant = isset($data['variant']) ? ProductVariant::query()->active()->find($data['variant']) : null;
        $grams = (int) round((float) ($variant?->weight ?? 0) * 1000);

        $answer = $fulfilment->checkoutServiceability($data['pincode'], 'prepaid', (float) ($variant?->headlinePrice() ?? 0), $grams > 0 ? $grams : 500);

        [$status, $message] = match ($answer) {
            true => ['yes', 'We deliver to '.$data['pincode'].'.'],
            false => ['no', 'Sorry, we can\'t deliver to '.$data['pincode'].' yet.'],
            null => ['unknown', 'We could not check this PIN code right now. You can still place your order.'],
        };

        return response()->json(['status' => $status, 'message' => $message])->header('Cache-Control', 'no-store');
    }
}
