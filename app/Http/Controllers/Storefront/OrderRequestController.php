<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ReturnEvidence;
use App\Models\ReturnRequest;
use App\Services\Orders\CancellationService;
use App\Services\Orders\NotAllowed;
use App\Services\Orders\OrderPolicies;
use App\Services\Orders\ReturnService;
use App\Services\Storefront\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** A customer asking to cancel or return their own order. Someone else's order answers 404, like one that does not exist. */
class OrderRequestController extends Controller
{
    public function cancel(Request $request, Order $order, CancellationService $cancellations): RedirectResponse
    {
        $this->own($order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'units' => ['nullable', 'array', 'max:200'], 'units.*' => ['nullable', 'integer', 'min:0', 'max:100000']]);

        // "Some items" was chosen but nothing picked must not turn into cancelling everything.
        if ($request->input('scope') === 'partial' && array_sum(array_map('intval', $data['units'] ?? [])) === 0) {
            return back()->withInput()->with('error', 'Choose how many of each item to cancel.');
        }

        try {
            $cancellations->request($order, $data['reason'], Auth::user(), false, $request->input('scope') === 'partial' ? $data['units'] : []);
        } catch (NotAllowed $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('success', 'We have received your request. Your order is not cancelled yet: we will check it and show the decision here.');
    }

    /**
     * An order that expired unpaid is never paid again: its items go back into the cart, where today's stock and prices
     * count, and become a new order. Asking twice does not double the quantities.
     */
    public function again(Order $order, CartService $cart): RedirectResponse
    {
        $this->own($order);
        abort_unless($order->isExpired() && ! in_array($order->payment_status, [...Order::MONEY_RECEIVED, 'refunded'], true), 404);
        $missing = [];

        foreach ($order->items as $item) {
            $added = $item->product_variant_id ? $cart->ensureItem((int) $item->product_variant_id, (int) $item->quantity) : ['success' => false];
            $added['success'] || $missing[] = $item->product_name;
        }

        return $missing === []
            ? redirect()->route('shopping-cart')->with('success', 'The items are in your cart again, at today\'s prices.')
            : redirect()->route('shopping-cart')->with('error', 'Not available in this quantity any more: '.implode(', ', array_unique($missing)).'.');
    }

    public function createReturn(Order $order, ReturnService $returns, OrderPolicies $policies): View
    {
        $this->own($order);
        abort_unless($policies->on('customer_returns') && $order->order_status === 'delivered', 404);

        return view('orders.return', ['order' => $order->load('items.product.variants.images'), 'eligibility' => $returns->eligibility($order)]);
    }

    public function storeReturn(Request $request, Order $order, ReturnService $returns): RedirectResponse
    {
        $this->own($order);
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:200'], 'lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'reason' => ['required', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.ReturnService::EVIDENCE_LIMIT], 'photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:'.ReturnService::EVIDENCE_KB],
        ], ['photos.max' => 'Add at most '.ReturnService::EVIDENCE_LIMIT.' photos.', 'photos.*.max' => 'Each photo can be at most 4 MB.', 'photos.*.image' => 'Photos must be JPEG, PNG or WebP.', 'photos.*.mimes' => 'Photos must be JPEG, PNG or WebP.']);

        try {
            $returns->request($order, $data['lines'], $data['reason'], $request->file('photos', []));
        } catch (NotAllowed $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('success', 'We have received your return request. Please keep the items until we reply.');
    }

    public function evidence(Order $order, ReturnRequest $return, ReturnEvidence $evidence, ReturnService $returns)
    {
        $this->own($order);
        abort_unless($return->order_id === $order->id && $evidence->return_id === $return->id, 404);

        return $returns->photo($evidence);
    }

    private function own(Order $order): void
    {
        abort_unless($order->user_id === Auth::id(), 404);
    }
}
