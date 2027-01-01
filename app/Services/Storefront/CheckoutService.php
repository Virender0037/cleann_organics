<?php

namespace App\Services\Storefront;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\ShippingRate;
use App\Models\ShippingZone;
use App\Models\TaxRate;
use App\Services\Inventory\StockService;
use App\Services\Orders\UnpaidOrders;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Payment\RazorpayService;
use App\Services\Shipping\FulfilmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Checkout is authenticated-only (every route is gated by `auth`, same as
 * Wishlist) — an Address belongs to a customer, so there is no meaningful
 * guest checkout to support without inventing account-less order ownership.
 *
 * Reuses CartService entirely for lines/subtotal/stock-availability rather
 * than re-deriving any of it — pricing, stock clamping, and the
 * available/unavailable flag on each line all come from Phase G unchanged.
 * Only order-domain math (tax, shipping, coupon, grand total) lives here.
 */
class CheckoutService
{
    private const COUPON_SESSION_KEY = 'checkout_coupon_code';

    /**
     * Payment methods a NEW order may be placed with. Razorpay Checkout covers UPI (intent/QR), cards, net banking
     * and wallets. `manual_upi` (legacy QR + screenshot + admin verification) and the older `upi` value are no
     * longer accepted for new orders — historical orders with those methods are untouched and stay payable/visible.
     */
    public const PAYMENT_METHODS = ['razorpay', 'cod', 'bank_transfer'];

    public function __construct(
        private readonly CartService $cart,
        private readonly Request $request,
        private readonly RazorpayPaymentService $razorpayPayment,
        private readonly StorefrontSettings $settings,
        private readonly FulfilmentService $fulfilment,
        private readonly RazorpayService $razorpay,
    ) {}

    /** @return Collection<int, array<string, mixed>> */
    public function lines(): Collection
    {
        return $this->cart->lines();
    }

    public function hasUnavailableLines(): bool
    {
        return $this->lines()->contains(fn (array $line) => ! $line['available']);
    }

    public function subtotal(): float
    {
        return $this->cart->subtotal();
    }

    /**
     * Total weight of everything in the cart, in whatever unit
     * product_variants.weight is recorded in (kg, per the admin form).
     * Lines with no weight recorded count as 0 — never blocks checkout for
     * a data-entry gap, just doesn't add to the total.
     */
    public function totalWeight(): float
    {
        return (float) $this->lines()
            ->where('available', true)
            ->sum(fn (array $line) => (float) ($line['variant']->weight ?? 0) * $line['quantity']);
    }

    /**
     * The GST already CONTAINED in the customer's payable amount — used for
     * invoices/accounting and the "Includes GST" line only. It is never
     * added to the total.
     *
     * Product prices are tax-inclusive (the admin-entered price is the final
     * customer price), so the tax component is extracted backwards:
     * amount × rate ÷ (100 + rate), per line at that product's own rate
     * (products.tax_rate_id), on the line's value AFTER its proportional
     * share of any coupon discount. A product with no tax rate, or whose
     * tax rate has been deactivated, contributes 0.
     */
    public function taxAmount(): float
    {
        return round((float) $this->includedTaxByLine()->sum(), 2);
    }

    /**
     * Included GST per available line, keyed by the line's variant id.
     *
     * @return Collection<int, float>
     */
    public function includedTaxByLine(): Collection
    {
        $lines = $this->lines()->where('available', true);

        $taxRateIds = $lines->pluck('product')->filter()->pluck('tax_rate_id')->filter()->unique();

        if ($taxRateIds->isEmpty()) {
            return collect();
        }

        $rates = TaxRate::query()->whereIn('id', $taxRateIds)->where('status', 'active')->get()->keyBy('id');

        $subtotal = $this->subtotal();
        $payableRatio = $subtotal > 0 ? ($subtotal - $this->discountAmount()) / $subtotal : 1.0;

        return $lines->mapWithKeys(function (array $line) use ($rates, $payableRatio) {
            $rate = $rates->get($line['product']?->tax_rate_id);
            $percentage = $rate ? (float) $rate->percentage : 0.0;
            $payable = $line['subtotal'] * $payableRatio;

            return [$line['variant']->id => round($payable * $percentage / (100 + $percentage), 2)];
        });
    }

    /**
     * The one amount every free-shipping / offer rule is measured against:
     * merchandise value AFTER coupon discount and BEFORE shipping. Tax is
     * already inside product prices, so it plays no part.
     */
    public function eligibleAmount(): float
    {
        return round(max(0, $this->subtotal() - $this->discountAmount()), 2);
    }

    /**
     * Cart-page shipping estimate. The customer's address (and therefore any
     * zone rate) isn't known in the cart, so this applies only the global
     * free-shipping threshold and the admin flat fallback; checkout confirms
     * the final figure against the delivery address.
     */
    public function estimatedShippingAmount(): float
    {
        // Nothing to ship: an empty cart must not show a shipping charge (or a "total" made only of it).
        if ($this->subtotal() <= 0) {
            return 0.0;
        }

        if ($this->eligibleAmount() >= $this->settings->freeShippingThreshold()) {
            return 0.0;
        }

        return $this->settings->flatShippingCharge();
    }

    /**
     * Resolves the most specific active ShippingZone for an address —
     * exact pincode match first, then a city-only zone (no pincode set),
     * then a state-only zone (no city/pincode set), then a catch-all zone
     * with none of the three set. This precedence isn't specified anywhere
     * else in the app (ShippingZone has no documented matching rule); it's
     * the most defensible reading of "more specific wins" for a free-text
     * geography field, and is applied consistently in one place only.
     */
    private function resolveShippingZone(Address $address): ?ShippingZone
    {
        return ShippingZone::query()->where('status', 'active')->whereNotNull('pincode')->where('pincode', $address->pincode)->first()
            ?? ShippingZone::query()->where('status', 'active')->whereNull('pincode')->whereNotNull('city')->where('city', $address->city)->first()
            ?? ShippingZone::query()->where('status', 'active')->whereNull('pincode')->whereNull('city')->whereNotNull('state')->where('state', $address->state)->first()
            ?? ShippingZone::query()->where('status', 'active')->whereNull('pincode')->whereNull('city')->whereNull('state')->first();
    }

    private function resolveShippingRate(Address $address): ?ShippingRate
    {
        $zone = $this->resolveShippingZone($address);

        if (! $zone) {
            return null;
        }

        $weight = $this->totalWeight();

        return ShippingRate::query()
            ->where('shipping_zone_id', $zone->id)
            ->where('status', 'active')
            ->where('min_weight', '<=', $weight)
            ->where(fn ($q) => $q->whereNull('max_weight')->orWhere('max_weight', '>=', $weight))
            ->orderBy('min_weight')
            ->first();
    }

    /**
     * The name of the ShippingZone the rate was resolved against — frozen
     * onto the order at placement so it survives the admin later renaming
     * or deleting the zone. Null when nothing matched (flat charge).
     */
    public function shippingZoneName(Address $address): ?string
    {
        return $this->resolveShippingZone($address)?->name;
    }

    /**
     * Shipping rule (one rule, used by cart, checkout and the order):
     *   1. eligible amount (after discount, before shipping) at/above the
     *      global free-shipping threshold (Settings → Storefront & Offers) → free;
     *   2. otherwise the matched ShippingZone/ShippingRate charge, unchanged
     *      from before (still honouring that rate's own free_shipping_above);
     *   3. otherwise, with no zone/rate matching, the admin flat fallback
     *      charge. A missing or unusable setting falls back to the approved
     *      default (StorefrontSettings), never to free shipping.
     */
    public function shippingAmount(Address $address): float
    {
        $eligible = $this->eligibleAmount();

        if ($eligible >= $this->settings->freeShippingThreshold()) {
            return 0.0;
        }

        $rate = $this->resolveShippingRate($address);

        if (! $rate) {
            return $this->settings->flatShippingCharge();
        }

        // An amount of 0 would make every parcel of this rate free: treated as "not set".
        if ((float) $rate->free_shipping_above > 0 && $eligible >= (float) $rate->free_shipping_above) {
            return 0.0;
        }

        // A charge of 0 is a rate somebody saved as free. A negative one is a mistake and must not reduce the total.
        return (float) $rate->shipping_charge < 0 ? $this->settings->flatShippingCharge() : (float) $rate->shipping_charge;
    }

    public function appliedCouponCode(): ?string
    {
        return $this->request->session()->get(self::COUPON_SESSION_KEY);
    }

    /**
     * Re-resolves and re-validates the coupon on every call rather than
     * trusting the session to still hold a valid one — a coupon can expire,
     * hit its usage limit, or drop below the order's minimum between
     * "apply" and the page rendering again.
     */
    public function appliedCoupon(): ?Coupon
    {
        $code = $this->appliedCouponCode();

        if (! $code) {
            return null;
        }

        $coupon = Coupon::where('code', $code)->first();

        if (! $coupon || ! $this->couponIsValidFor($coupon, $this->subtotal())) {
            $this->removeCoupon();

            return null;
        }

        return $coupon;
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function applyCoupon(string $code): array
    {
        $coupon = Coupon::where('code', $code)->first();

        if (! $coupon) {
            return ['success' => false, 'message' => 'That coupon code was not found.'];
        }

        if (! $this->couponIsValidFor($coupon, $this->subtotal())) {
            return ['success' => false, 'message' => $this->couponInvalidReason($coupon, $this->subtotal())];
        }

        $this->request->session()->put(self::COUPON_SESSION_KEY, $coupon->code);

        return ['success' => true, 'message' => 'Coupon applied.'];
    }

    public function removeCoupon(): void
    {
        $this->request->session()->forget(self::COUPON_SESSION_KEY);
    }

    private function couponIsValidFor(Coupon $coupon, float $subtotal): bool
    {
        return $coupon->status === 'active'
            && $this->couponBelongsToShopper($coupon)
            && $coupon->isWithinValidity()
            && ($coupon->usage_limit === null || $coupon->used_count < $coupon->usage_limit)
            && $subtotal >= (float) $coupon->minimum_order_amount;
    }

    /**
     * An earned voucher (coupons.user_id set) works only for the customer
     * who earned it — a guest or a different account is refused. Ordinary
     * admin coupons (user_id null) are open to everyone as before.
     */
    private function couponBelongsToShopper(Coupon $coupon): bool
    {
        return $coupon->user_id === null || $coupon->user_id === Auth::id();
    }

    private function couponInvalidReason(Coupon $coupon, float $subtotal): string
    {
        if ($coupon->status !== 'active') {
            return 'This coupon is no longer active.';
        }

        if (! $this->couponBelongsToShopper($coupon)) {
            return 'This voucher belongs to a different account.';
        }

        if (! $coupon->isWithinValidity()) {
            return 'This coupon is not currently valid.';
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            return 'This coupon has reached its usage limit.';
        }

        return 'This order does not meet the minimum amount of ₹'.number_format((float) $coupon->minimum_order_amount, 2).' for this coupon.';
    }

    public function discountAmount(): float
    {
        $coupon = $this->appliedCoupon();

        if (! $coupon) {
            return 0.0;
        }

        $subtotal = $this->subtotal();
        $discount = $coupon->type === 'percentage'
            ? $subtotal * ((float) $coupon->value / 100)
            : (float) $coupon->value;

        if ($coupon->maximum_discount_amount !== null) {
            $discount = min($discount, (float) $coupon->maximum_discount_amount);
        }

        return round(min($discount, $subtotal), 2);
    }

    public function grandTotal(Address $address): float
    {
        // Tax is NOT added: product prices are tax-inclusive.
        return round($this->subtotal() - $this->discountAmount() + $this->shippingAmount($address), 2);
    }

    /**
     * The payment methods a customer can choose right now. Razorpay drops out while it is switched off in Admin →
     * Settings → Payment Gateway (or has no usable credentials), and for
     * everyone but authorised testers while the live site is in Test Mode; Cash on Delivery and Bank Transfer are always
     * offered, so checkout can never be left without a way to pay.
     *
     * @return list<string>
     */
    public function availablePaymentMethods(): array
    {
        return array_values(array_filter(
            self::PAYMENT_METHODS,
            fn (string $method) => $method !== 'razorpay' || $this->razorpay->isOfferedTo(Auth::user()),
        ));
    }

    /**
     * Places the order inside a single transaction: re-validates every
     * line and the coupon fresh (never trusting anything computed earlier
     * in the request), decrements stock, snapshots order items from the
     * current variant/product data (never a live reference), records a
     * pending Payment, increments the coupon's used_count, and clears the
     * cart only after every write succeeds.
     *
     * @return array{success: bool, message: string, order?: Order}
     */
    public function placeOrder(Address $address, string $paymentMethod): array
    {
        if (! in_array($paymentMethod, $this->availablePaymentMethods(), true)) {
            return ['success' => false, 'message' => 'Please choose a valid payment method.'];
        }

        if ($address->user_id !== Auth::id()) {
            return ['success' => false, 'message' => 'That address could not be found.'];
        }

        $lines = $this->lines();

        if ($lines->isEmpty()) {
            return ['success' => false, 'message' => 'Your cart is empty.', 'reason' => 'empty_cart'];
        }

        if ($lines->contains(fn (array $line) => ! $line['available'])) {
            return ['success' => false, 'message' => 'Some items in your cart are no longer available. Please review your cart before checking out.'];
        }

        // Stock is re-checked here, inside the transaction, immediately
        // before decrementing — CartService's own clamping already keeps
        // cart quantities sane, but this is the last, authoritative check
        // before money and inventory actually move.
        foreach ($lines as $line) {
            $variant = ProductVariant::find($line['variant']->id);

            if (! $variant || $variant->stock_quantity < $line['quantity']) {
                return ['success' => false, 'message' => 'Sorry, "'.($line['product']->name ?? 'an item').'" no longer has enough stock. Please update your cart.'];
            }
        }

        $subtotal = $this->subtotal();
        $coupon = $this->appliedCoupon();
        $discount = $this->discountAmount();
        $shipping = $this->shippingAmount($address);
        $shippingZoneName = $this->shippingZoneName($address);
        // Included GST (informational/invoice) — already inside the prices.
        $tax = $this->taxAmount();
        $lineTaxes = $this->includedTaxByLine();
        $grandTotal = round($subtotal - $discount + $shipping, 2);

        // NimbusPost serviceability (only when NimbusPost is configured). An explicit "no courier for this pincode"
        // stops the order; an unknown answer (disabled, timeout, API error) never does — the order stays valid and
        // the admin sees serviceability again when booking the shipment.
        $weightGrams = (int) $lines->sum(fn (array $line) => (int) round(((float) ($line['variant']->weight ?? 0)) * 1000) * $line['quantity']);
        $serviceable = $this->fulfilment->checkoutServiceability(
            (string) $address->pincode,
            $paymentMethod === 'cod' ? 'cod' : 'prepaid',
            $grandTotal,
            $weightGrams > 0 ? $weightGrams : 500, // NimbusPost's documented default when weight is unknown
        );

        if ($serviceable === false) {
            return ['success' => false, 'message' => 'Sorry, we can\'t deliver to PIN code '.$address->pincode.' yet. Please choose a different delivery address.'];
        }

        try {
            $order = $this->createOrderInTransaction($lines, $address, $paymentMethod, $subtotal, $coupon, $discount, $shipping, $shippingZoneName, $tax, $grandTotal, $lineTaxes);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'coupon_exhausted') {
                $this->removeCoupon();

                return ['success' => false, 'message' => 'That coupon has just reached its usage limit and was removed. Please review your total and place the order again.'];
            }

            if ($e->getMessage() === 'cart_used') {
                return ['success' => false, 'message' => 'Your cart changed while the order was being placed. Please check it and try again.', 'reason' => 'cart_changed'];
            }

            if ($e->getMessage() !== 'insufficient_stock') {
                throw $e;
            }

            return ['success' => false, 'message' => 'Sorry, one of the items in your cart just sold out. Please update your cart and try again.'];
        }

        $this->cart->clear();
        $this->removeCoupon();

        if ($paymentMethod === 'razorpay') {
            // Deliberately outside the DB transaction above — this is an
            // external HTTP call and must never hold a DB lock open while
            // it's in flight. A failure here doesn't fail checkout: the
            // order already exists as 'pending', and the pay page
            // (RazorpayPaymentService::ensureGatewayOrder) retries creating
            // the gateway order lazily on the next page load.
            try {
                $this->razorpayPayment->ensureGatewayOrder($order);
            } catch (\Throwable $e) {
                Log::error('razorpay.order_creation_failed_at_checkout', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['success' => true, 'message' => 'Order placed successfully.', 'order' => $order];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lines
     */
    private function createOrderInTransaction(Collection $lines, Address $address, string $paymentMethod, float $subtotal, ?Coupon $coupon, float $discount, float $shipping, ?string $shippingZoneName, float $tax, float $grandTotal, Collection $lineTaxes): Order
    {
        return DB::transaction(function () use ($lines, $address, $paymentMethod, $subtotal, $coupon, $discount, $shipping, $shippingZoneName, $tax, $grandTotal, $lineTaxes) {
            // The cart is the ticket for one order. Locked first, so a double click or a second tab waits here and then
            // finds it used, instead of ordering everything again.
            $cartId = Cart::where('user_id', Auth::id())->lockForUpdate()->value('id');
            $inCart = CartItem::where('cart_id', $cartId)->lockForUpdate()->pluck('quantity', 'product_variant_id');

            if ($lines->contains(fn (array $line) => (int) ($inCart[$line['variant']->id] ?? 0) < $line['quantity'])) {
                throw new \RuntimeException('cart_used');
            }

            // Before the order row, which refers to the coupon: the other way round two orders would block each other.
            if ($coupon) {
                $coupon = Coupon::lockForUpdate()->find($coupon->id);

                if (! $coupon || ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit)) {
                    throw new \RuntimeException('coupon_exhausted');
                }
            }

            $order = Order::create([
                'user_id' => Auth::id(),
                // Kept as an admin back-reference only — never read for
                // historical delivery details (see the snapshot below).
                'address_id' => $address->id,
                'coupon_id' => $coupon?->id,
                'order_number' => $this->generateOrderNumber(),
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'shipping_amount' => $shipping,
                'tax_amount' => $tax,
                'grand_total' => $grandTotal,
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'order_status' => 'pending',

                // Immutable delivery snapshot — frozen here, never re-read
                // from the addresses table afterwards.
                'shipping_name' => $address->name,
                'shipping_phone' => $address->phone,
                'shipping_address_line_1' => $address->address_line_1,
                'shipping_address_line_2' => $address->address_line_2,
                'shipping_city' => $address->city,
                'shipping_state' => $address->state,
                'shipping_country' => $address->country,
                'shipping_pincode' => $address->pincode,
                // Phase I collects one address; billing mirrors shipping.
                // billing_* stay null until a later phase collects a
                // distinct billing address and flips this flag.
                'billing_same_as_shipping' => true,
                'shipping_zone_name' => $shippingZoneName,
            ]);

            // Online payment: the items are kept for a limited time only.
            if ($paymentMethod === 'razorpay' && $deadline = app(UnpaidOrders::class)->deadline()) {
                $order->forceFill(['payment_expires_at' => $deadline])->saveQuietly();
            }

            // Always in the same order, so two customers with the same products can never wait for each other.
            foreach ($lines->sortBy(fn (array $line) => $line['variant']->id) as $line) {
                /** @var ProductVariant $variant */
                $variant = ProductVariant::lockForUpdate()->find($line['variant']->id);

                if (! $variant || ! $variant->isPurchasable() || $variant->stock_quantity < $line['quantity']) {
                    throw new \RuntimeException('insufficient_stock');
                }

                app(StockService::class)->change($variant->id, -$line['quantity'], 'sale', ['order_id' => $order->id, 'source' => 'storefront', 'reason' => 'Order '.$order->order_number]);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product']?->id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $line['product']?->name ?? 'Product',
                    'variant_sku' => $variant->sku,
                    'variant_size' => $variant->size,
                    'variant_color' => $variant->color,
                    'variant_pack_quantity' => $variant->pack_quantity,
                    'unit' => $variant->unit,
                    'weight' => $variant->weight,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount_amount' => 0,
                    'tax_amount' => (float) ($lineTaxes[$variant->id] ?? 0),
                    'total_price' => $line['subtotal'],
                ]);
            }

            Payment::create([
                'order_id' => $order->id,
                'payment_method' => $paymentMethod,
                'amount' => $grandTotal,
                'status' => 'pending',
            ]);

            $coupon?->increment('used_count');
            CartItem::where('cart_id', $cartId)->delete();

            return $order;
        }, 3); // tried again when the database reports a deadlock
    }

    /**
     * ORD-YYYYMMDD-XXXXXX, retried on the astronomically unlikely chance of
     * a collision rather than trusting randomness alone against the unique
     * constraint.
     */
    private function generateOrderNumber(): string
    {
        do {
            $candidate = 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (Order::where('order_number', $candidate)->exists());

        return $candidate;
    }
}
