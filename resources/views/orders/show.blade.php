<x-layouts.app :noindex="true" meta-title="Order #{{ $order->order_number }}">
    @php
        // Four steps the customer understands; "packed" is part of processing. Times are the recorded ones only.
        $currentStep = match ($order->order_status) {
            'confirmed', 'packed' => 2,
            'shipped' => 3,
            'delivered' => 4,
            default => 1,
        };
        $steps = [
            ['Order received', $order->created_at],
            ['Processing', $order->confirmed_at],
            ['On the way', $order->shipped_at],
            ['Delivered', $order->delivered_at],
        ];
        $cancelled = $order->order_status === 'cancelled';
        $unpaid = ! in_array($order->payment_status, ['paid', 'partially_refunded', 'refunded'], true);
        $ship = $order->shippingSnapshot();
        $shipment = $order->activeShipment ?? $order->shipments->first(fn ($s) => $s->isVisibleToCustomer());
        $shipment = $shipment?->isVisibleToCustomer() ? $shipment : null;
        $shipmentLive = $shipment && $shipment->status !== \App\Models\Shipment::CANCELLED;
        $note = $order->payment?->admin_note;
    @endphp

    <x-frontend.account-page title="Order Details" active="orders" :items="[['My account', route('user-dashboard')], ['Orders', route('order-history')], ['#'.$order->order_number, route('orders.show', $order)]]">
        <p class="sf-account__who"><strong>#{{ $order->order_number }}</strong> placed on {{ $order->created_at->inStoreTime()->format('d M Y') }} <x-frontend.order-status :status="$order->order_status" /></p>

        @if ($order->isExpired() && $unpaid)
            <div class="alert alert-danger">
                <p style="margin-bottom:12px;">This order was not paid in time, so it is closed and its items are on sale again. If money left your account, please do not pay again: it will be matched to this order or refunded. Contact us if you do not hear from us.</p>
                <form method="POST" action="{{ route('orders.again', $order) }}">@csrf <button type="submit" class="button button--md">Put the items back in my cart</button></form>
            </div>
        @elseif ($cancelled)
            <p class="alert alert-danger">This order was cancelled{{ $order->cancelled_at ? ' on '.$order->cancelled_at->inStoreTime()->format('d M Y') : '' }}.</p>
        @else
            <ol class="sf-track" aria-label="Order progress">
                @foreach ($steps as $index => [$label, $at])
                    <li @class(['is-done' => $index + 1 <= $currentStep]) @if ($index + 1 === $currentStep) aria-current="step" @endif>
                        <span class="sf-track__dot" aria-hidden="true">@if ($index + 1 <= $currentStep)<x-frontend.icon name="check" :size="16" />@endif</span>
                        <span>{{ $label }}@if ($at && $index + 1 <= $currentStep)<small>{{ $at->inStoreTime()->format('d M Y') }}</small>@endif</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @include('orders._after-order')

        <div class="sf-checkout sf-checkout--order">
            <div>
                @if ($shipment)
                    <section class="sf-box order-tracking">
                        <h2>Shipment: {{ $shipment->customerStatusLabel() }}</h2>
                        <p>@if ($shipment->courier_name)Courier: {{ $shipment->courier_name }} · @endif Tracking number (AWB): <strong>{{ $shipment->awb_number }}</strong></p>
                        @if ($shipment->estimated_delivery_at && $shipmentLive)
                            <p>Expected delivery: {{ $shipment->estimated_delivery_at->inStoreTime()->format('d M Y') }}</p>
                        @endif
                        @if ($shipment->status === \App\Models\Shipment::EXCEPTION)
                            <p>The courier reported a delivery issue and will try again. Please keep your phone reachable.</p>
                        @endif
                        @if (! empty($shipment->tracking_history))
                            <ul class="sf-events">
                                @foreach (array_slice(array_reverse($shipment->tracking_history), 0, 5) as $event)
                                    <li><small>{{ \App\Models\Shipment::eventTime($event['event_time'] ?? null) }}</small> {{ $event['message'] ?? '' }}{{ ! empty($event['location']) ? ' ('.$event['location'].')' : '' }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($shipment->safeTrackingUrl() && $shipmentLive)
                            <a href="{{ $shipment->safeTrackingUrl() }}" target="_blank" rel="noopener noreferrer" class="button button--md button--outline">Track your shipment</a>
                        @endif
                    </section>
                @elseif (! in_array($order->order_status, ['delivered', 'cancelled'], true))
                    <p class="sf-box">{{ $order->order_status === 'shipped' ? 'Your order is on its way. Online tracking is not available for this shipment.' : 'Tracking details will appear here once your order is dispatched.' }}</p>
                @endif

                @if ($order->earnedVoucher)
                    <div class="order-voucher-note sf-box sf-box--green">
                        <strong>You earned a ₹{{ rtrim(rtrim(number_format((float) $order->earnedVoucher->value, 2, '.', ''), '0'), '.') }} voucher!</strong>
                        <span>Code <code>{{ $order->earnedVoucher->code }}</code>, valid on your next order until {{ $order->earnedVoucher->end_date->format('d M Y') }}, one use only.</span>
                    </div>
                @endif

                <h2 class="sf-account__sub">Items</h2>
                <ul class="sf-lines sf-lines--review">
                    @foreach ($order->items as $item)
                        @php
                            $link = ($item->product && in_array($item->product_id, $linkableProductIds, true)) ? route('products.show', $item->product->slug) : null;
                            // Variant details as they were when the order was placed, never re-read from the live variant.
                            $bits = array_filter([
                                $item->variant_sku ? 'SKU '.$item->variant_sku : null,
                                $item->variant_size,
                                $item->variant_color,
                                $item->variant_pack_quantity ? 'Pack of '.$item->variant_pack_quantity : null,
                                ($item->weight && $item->unit) ? rtrim(rtrim(number_format((float) $item->weight, 2), '0'), '.').' '.$item->unit : null,
                            ]);
                        @endphp
                        <li class="sf-line">
                            <span class="sf-line__img"><img src="{{ storage_image_url($item->product?->thumbnailImage()?->image, asset('images/placeholders/product.svg')) }}" {{ image_sizes($item->product?->thumbnailImage()?->image, '64px') }} alt="" width="64" height="64" loading="lazy"></span>
                            <div class="sf-line__text">
                                <h3>@if ($link)<a href="{{ $link }}">{{ $item->product_name }}</a>@else{{ $item->product_name }}@endif</h3>
                                @if ($bits)<p>{{ implode(' · ', $bits) }}</p>@endif
                                <p>₹{{ number_format($item->unit_price, 2) }} × {{ $item->quantity }}</p>
                                @if ($item->cancelled_quantity)<p class="sf-inline-error">{{ $item->cancelled_quantity }} cancelled</p>@endif
                                @if ($link && in_array($item->product_id, $reviewableProductIds, true))
                                    <a href="{{ $link }}#write-review" class="sf-link order-item-review-link">Write a Review</a>
                                @endif
                            </div>
                            <p class="sf-line__total">₹{{ number_format($item->total_price, 2) }}</p>
                        </li>
                    @endforeach
                </ul>

                <div class="sf-two">
                    <section>
                        <h2 class="sf-account__sub">Delivery Address</h2>
                        @if ($ship['name'])
                            <address>{{ $ship['name'] }}<br>{{ $ship['address_line_1'] }}@if ($ship['address_line_2']), {{ $ship['address_line_2'] }}@endif, {{ $ship['city'] }}, {{ $ship['state'] }} {{ $ship['pincode'] }}, {{ $ship['country'] }}<br>{{ $ship['phone'] }}</address>
                        @else
                            <p>No delivery address recorded for this order.</p>
                        @endif
                    </section>
                    <section>
                        <h2 class="sf-account__sub">Billing Address</h2>
                        @if ($order->billing_same_as_shipping)
                            <p>Same as delivery address.</p>
                        @else
                            @php $bill = $order->billingSnapshot(); @endphp
                            <address>{{ $bill['name'] }}<br>{{ $bill['address_line_1'] }}@if ($bill['address_line_2']), {{ $bill['address_line_2'] }}@endif, {{ $bill['city'] }}, {{ $bill['state'] }} {{ $bill['pincode'] }}, {{ $bill['country'] }}<br>{{ $bill['phone'] }}</address>
                        @endif
                    </section>
                </div>
            </div>

            <aside class="sf-summary" aria-labelledby="pay-title">
                <h2 id="pay-title">Payment</h2>
                <p class="sf-summary__method"><strong>{{ $order->paymentMethodLabel() }}</strong> {{ $order->customerPaymentLabel() }}</p>
                <dl class="sf-totals">
                    <div><dt>Subtotal:</dt><dd>₹{{ number_format($order->subtotal, 2) }}</dd></div>
                    @if ($order->discount_amount > 0)
                        <div class="sf-totals__save"><dt>Discount:</dt><dd>&minus; ₹{{ number_format($order->discount_amount, 2) }}</dd></div>
                    @endif
                    <div><dt>Shipping:@if ($order->shipping_zone_name) ({{ $order->shipping_zone_name }})@endif</dt><dd>{{ $order->shipping_amount > 0 ? '₹'.number_format($order->shipping_amount, 2) : 'Free' }}</dd></div>
                    @if ($order->tax_amount > 0)
                        <div><dt>Includes GST:</dt><dd>₹{{ number_format($order->tax_amount, 2) }}</dd></div>
                    @endif
                    <div class="sf-totals__grand"><dt>Total:</dt><dd>₹{{ number_format($order->grand_total, 2) }}</dd></div>
                    @if ($order->original_totals)
                        <div><dt>Before items were cancelled:</dt><dd>₹{{ number_format((float) $order->original_totals['grand_total'], 2) }}</dd></div>
                    @endif
                    @php $refunded = (int) $order->refunds->where('status', 'processed')->where('is_test', false)->sum('amount_paise'); @endphp
                    @if ($refunded)
                        <div class="sf-totals__save"><dt>Refunded:</dt><dd>{{ \App\Support\Money::show($refunded) }}</dd></div>
                    @endif
                </dl>

                @if ($order->payment_method === 'razorpay' && $unpaid && ! $cancelled)
                    @if ($order->isPaymentOverdue())
                        <p class="sf-totals__note" role="status">The time to pay for this order is over. We are checking with Razorpay whether a payment arrived. Please do not pay again.</p>
                        <a href="{{ route('orders.pay', $order) }}" class="button button--md button--outline w-100">Check again</a>
                    @else
                    @if ($order->payment_expires_at)
                        <p class="sf-totals__note">Please pay by <strong>{{ $order->payment_expires_at->inStoreTime()->format('g:i A, d M Y') }}</strong>. We keep your items until then.</p>
                    @endif
                    @if ($order->payment_status === 'failed')
                        <p class="sf-inline-error">Your last payment attempt didn't go through. Please try again.</p>
                    @endif
                    <a href="{{ route('orders.pay', $order) }}" class="button button--lg w-100">Complete Payment</a>
                    @endif
                @elseif ($order->payment_method === 'bank_transfer' && $unpaid && ! $cancelled)
                    @php $bank = app(\App\Services\Payment\BankTransferDetails::class)->details(); @endphp
                    <div class="sf-bank" data-bank-details>
                        <h3>Bank Transfer Details</h3>
                        @if ($bank)
                            <p>Please transfer ₹{{ number_format($order->grand_total, 2) }} to the account below and mention order <strong>#{{ $order->order_number }}</strong> in the remarks.</p>
                            <dl>
                                @foreach (array_filter(['Account Name' => $bank['account_name'], 'Bank' => $bank['bank_name'], 'Account Number' => $bank['account_number'], 'IFSC' => $bank['ifsc'], 'Branch' => $bank['branch']]) as $label => $value)
                                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                                @endforeach
                            </dl>
                            @if ($bank['instructions'])<p style="white-space:pre-line;">{{ $bank['instructions'] }}</p>@endif
                            <p>We'll confirm your order once the payment is received.</p>
                        @else
                            <p>Our team will share bank details with you. We'll confirm your order once the payment is received.</p>
                        @endif
                        @if ($order->payment?->status === 'rejected')
                            <p class="sf-inline-error">We couldn't verify your transfer{{ $note ? ': '.$note : '.' }} Please contact us.</p>
                        @endif
                    </div>
                @elseif ($order->payment_method === 'manual_upi' && $unpaid && ! $cancelled)
                    @if ($order->payment?->status === 'rejected')
                        <p class="sf-inline-error">Your payment could not be verified{{ $note ? ': '.$note : '.' }} Please resubmit.</p>
                    @elseif ($order->payment?->submitted_at)
                        <p class="sf-totals__note">We've received your payment reference and are verifying it.</p>
                    @endif
                    <a href="{{ route('orders.manual-upi.pay', $order) }}" class="button button--lg w-100">{{ $order->payment?->status === 'rejected' ? 'Resubmit Payment Proof' : 'Complete Payment' }}</a>
                @elseif ($order->payment_method === 'cod' && $unpaid && ! $cancelled)
                    <p class="sf-totals__note">Please pay ₹{{ number_format($order->grand_total, 2) }} to the delivery partner when your order arrives.</p>
                @endif
                <p class="sf-totals__note">Need help with this order? <a href="{{ route('contact') }}">Contact us</a> and mention the order number.</p>
            </aside>
        </div>
    </x-frontend.account-page>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
