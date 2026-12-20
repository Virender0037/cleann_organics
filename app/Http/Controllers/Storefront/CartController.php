<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\AddCartItemRequest;
use App\Http\Requests\Storefront\UpdateCartItemRequest;
use App\Services\Storefront\CartService;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\StorefrontSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Thin by design — every read/mutation is delegated to CartService, which
 * is the only place cart business logic (pricing, stock, ownership) lives.
 */
class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cart,
        private readonly CheckoutService $checkout,
        private readonly StorefrontSettings $settings,
    ) {}

    /**
     * Coupons live in CheckoutService (session-backed, address-independent),
     * shared with the checkout page rather than re-implemented here — a
     * coupon applied from the cart page is still applied at checkout, and
     * vice versa, since both read/write the same session key.
     */
    public function index(): View
    {
        $lines = $this->cart->lines();

        return view('shopping-cart', [
            'lines' => $lines,
            'subtotal' => $this->cart->subtotal(),
            'itemCount' => $this->cart->itemCount(),
            'appliedCoupon' => $this->checkout->appliedCoupon(),
            'discountAmount' => $this->checkout->discountAmount(),
            'eligibleAmount' => $this->checkout->eligibleAmount(),
            'shippingEstimate' => $this->checkout->estimatedShippingAmount(),
            'taxIncluded' => $this->checkout->taxAmount(),
            'offers' => $this->settings->offers($this->checkout->eligibleAmount()),
        ]);
    }

    /**
     * The header mini-cart, for refreshing it via fetch() without a full reload: the drawer partial as HTML, or —
     * when JSON is asked for — the same itemCount/subtotal/miniCartHtml shape the cart mutations return (used when
     * the browser restores a page from its back/forward cache with a stale header).
     */
    public function mini(Request $request): View|JsonResponse
    {
        $data = [
            'lines' => $this->cart->lines(),
            'subtotal' => $this->cart->subtotal(),
            'itemCount' => $this->cart->itemCount(),
        ];

        if ($request->wantsJson()) {
            return response()->json([
                'itemCount' => $data['itemCount'],
                'subtotal' => $data['subtotal'],
                'miniCartHtml' => view('components.frontend.cart-mini-contents', $data)->render(),
            ])->header('Cache-Control', 'no-store');
        }

        return view('components.frontend.cart-mini-contents', $data);
    }

    public function store(AddCartItemRequest $request): RedirectResponse|JsonResponse
    {
        if ($request->boolean('buy_now') && ! $request->expectsJson()) {
            return $this->buyNow($request);
        }

        $result = $this->cart->addItem(
            (int) $request->validated('product_variant_id'),
            (int) $request->validated('quantity')
        );

        return $this->respond($request, $result);
    }

    /**
     * Straight to the normal checkout (a guest signs in first; the cart comes along). The rest of the cart is kept and
     * the customer is told it is part of the order. No order exists until they confirm it at checkout.
     */
    private function buyNow(AddCartItemRequest $request): RedirectResponse
    {
        $variantId = (int) $request->validated('product_variant_id');
        $result = $this->cart->ensureItem($variantId, (int) $request->validated('quantity'));

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        $others = $this->cart->lines()->filter(fn (array $line) => $line['variant']?->id !== $variantId)->count();
        $redirect = redirect()->route('checkout');

        return $others > 0 && $request->user()
            ? $redirect->with('success', 'This order also includes the '.$others.' other '.Str::plural('item', $others).' already in your cart.')
            : $redirect;
    }

    public function update(UpdateCartItemRequest $request, string $item): RedirectResponse|JsonResponse
    {
        $result = $this->cart->updateItem($item, (int) $request->validated('quantity'));

        return $this->respond($request, $result);
    }

    public function destroy(Request $request, string $item): RedirectResponse|JsonResponse
    {
        $result = $this->cart->removeItem($item);

        return $this->respond($request, $result);
    }

    public function clear(Request $request): RedirectResponse|JsonResponse
    {
        $this->cart->clear();

        $result = ['success' => true, 'message' => 'Cart cleared.'];

        return $this->respond($request, $result);
    }

    /**
     * @param  array{success: bool, message: string, line?: array}  $result
     */
    private function respond(Request $request, array $result): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'itemCount' => $this->cart->itemCount(),
                'subtotal' => $this->cart->subtotal(),
                // Everything the add-to-cart toast shows comes from these
                // server values — the browser never computes a total itself.
                'cartTotal' => $this->cart->subtotal(),
                'addedQuantity' => $result['added'] ?? 0,
                'productName' => ($result['line']['product'] ?? null)?->name,
                'cartUrl' => route('shopping-cart'),
                'miniCartHtml' => view('components.frontend.cart-mini-contents', [
                    'lines' => $this->cart->lines(),
                    'subtotal' => $this->cart->subtotal(),
                    'itemCount' => $this->cart->itemCount(),
                ])->render(),
            ], $result['success'] ? 200 : 422);
        }

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }
}
