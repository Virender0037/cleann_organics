<x-layouts.app :noindex="true">
    @php
        // Maps the enum onto the template's fixed 4-step tracker. Cancelled
        // orders don't fit that linear progression, so they're called out
        // separately instead of being forced onto a step.
        $currentStep = match ($order->order_status) {
            'pending' => 1,
            'confirmed', 'packed' => 2,
            'shipped' => 3,
            'delivered' => 4,
            default => 1,
        };
    @endphp
    <!-- breedcrumb section start  -->
    <div class="section breedcrumb">
      <div class="breedcrumb__img-wrapper">
        <img src="{{ asset('images/banner/breedcrumb.jpg') }}" alt="breedcrumb">
        <div class="container">
          <ul class="breedcrumb__content">
            <li>
              <a href="{{ route('home') }}">
                <svg width="18" height="19" viewBox="0 0 18 19" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path
                    d="M1 8L9 1L17 8V18H12V14C12 13.2044 11.6839 12.4413 11.1213 11.8787C10.5587 11.3161 9.79565 11 9 11C8.20435 11 7.44129 11.3161 6.87868 11.8787C6.31607 12.4413 6 13.2044 6 14V18H1V8Z"
                    stroke="#808080" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <span> > </span>
              </a>
            </li>
            <li>
              <a href="{{ route('user-dashboard') }}">Account<span> > </span></a>
            </li>
            <li class="active"><a href="{{ route('orders.show', $order) }}">Order Details</a></li>
          </ul>
        </div>
      </div>
    </div>
    <!-- breedcrumb section end   -->

    <!-- dashboard Secton Start  -->
    <div class="dashboard section">
      <div class="container">
        <div class="row dashboard__content">
          <div class="col-lg-3">
            <x-account-nav active="orders" />
          </div>
          <div class="col-lg-9 section--xl pt-0">
            <div class="container">
              <div class="dashboard__order-history">
                <div class="dashboard__order-history-title">
                  <h2 class="font-body--xxl-500">Order Details</h2>
                  <a href="{{ route('order-history') }}">back to list</a>
                </div>

                <div class="dashboard__details-content">
                  <div class="row">
                    <div class="col-xl-8">
                      <div class="dashboard__details-card">
                        <div class="dashboard__details-card-item">
                          <h5 class="dashboard__details-card-title">Delivery Address</h5>
                          @php $ship = $order->shippingSnapshot(); @endphp
                          @if ($ship['name'])
                            <div class="dashboard__details-card-item__inner">
                              <h2 class="font-body--lg-400 name">{{ $ship['name'] }}</h2>
                              <p class="font-body--md-400">
                                {{ $ship['address_line_1'] }}@if ($ship['address_line_2']), {{ $ship['address_line_2'] }}@endif,
                                {{ $ship['city'] }}, {{ $ship['state'] }} {{ $ship['pincode'] }}, {{ $ship['country'] }}
                              </p>
                            </div>
                            <div class="dashboard__details-card-item__inner">
                              <div class="dashboard__details-card-item__inner-contact">
                                <h5 class="title">Phone</h5>
                                <p class="font-body--md-400">{{ $ship['phone'] }}</p>
                              </div>
                            </div>
                          @else
                            <p class="font-body--md-400">No delivery address recorded for this order.</p>
                          @endif
                        </div>

                        <div class="dashboard__details-card-item">
                          <h5 class="dashboard__details-card-title">Billing Address</h5>
                          @if ($order->billing_same_as_shipping)
                            <p class="font-body--md-400">Same as delivery address.</p>
                          @else
                            @php $bill = $order->billingSnapshot(); @endphp
                            <div class="dashboard__details-card-item__inner">
                              <h2 class="font-body--lg-400 name">{{ $bill['name'] }}</h2>
                              <p class="font-body--md-400">
                                {{ $bill['address_line_1'] }}@if ($bill['address_line_2']), {{ $bill['address_line_2'] }}@endif,
                                {{ $bill['city'] }}, {{ $bill['state'] }} {{ $bill['pincode'] }}, {{ $bill['country'] }}
                              </p>
                              <p class="font-body--md-400">{{ $bill['phone'] }}</p>
                            </div>
                          @endif
                        </div>
                      </div>
                    </div>
                    <div class="col-xl-4">
                      <div class="dashboard__totalpayment-card">
                        <div class="dashboard__totalpayment-card-header">
                          <div class="dashboard__totalpayment-card-header-item">
                            <h5 class="title">Order Number:</h5>
                            <p class="details order-id">#{{ $order->order_number }}</p>
                          </div>
                          <div class="dashboard__totalpayment-card-header-item">
                            <h5 class="title">Order Date:</h5>
                            <p class="details order-id">{{ $order->created_at->format('d M Y') }}</p>
                          </div>
                        </div>

                        <div class="dashboard__totalpayment-card-body">
                          <div class="dashboard__totalpayment-card-body-item">
                            <h5 class="font-body--md-400">Order Status:</h5>
                            <p class="font-body--md-500" style="text-transform:capitalize;">{{ $order->order_status }}</p>
                          </div>
                          <div class="dashboard__totalpayment-card-body-item">
                            <h5 class="font-body--md-400">Payment:</h5>
                            <p class="font-body--md-500">
                              {{ strtoupper(str_replace('_', ' ', $order->payment_method)) }}
                              <span class="font-body--md-400" style="color:#666666;">&middot; {{ $order->customerPaymentLabel() }}</span>
                            </p>
                          </div>
                          <div class="dashboard__totalpayment-card-body-item">
                            <h5 class="font-body--md-400">Subtotal:</h5>
                            <p class="font-body--md-500">₹{{ number_format($order->subtotal, 2) }}</p>
                          </div>
                          @if ($order->discount_amount > 0)
                            <div class="dashboard__totalpayment-card-body-item">
                              <h5 class="font-body--md-400">Discount:</h5>
                              <p class="font-body--md-500">&minus; ₹{{ number_format($order->discount_amount, 2) }}</p>
                            </div>
                          @endif
                          <div class="dashboard__totalpayment-card-body-item">
                            <h5 class="font-body--md-400">
                              Shipping:@if ($order->shipping_zone_name) <span class="font-body--md-400" style="color:#666666;">({{ $order->shipping_zone_name }})</span>@endif
                            </h5>
                            <p class="font-body--md-500">
                              {{ $order->shipping_amount > 0 ? '₹'.number_format($order->shipping_amount, 2) : 'Free' }}
                            </p>
                          </div>
                          @if ($order->tax_amount > 0)
                            <div class="dashboard__totalpayment-card-body-item">
                              <h5 class="font-body--md-400">Includes GST:</h5>
                              <p class="font-body--md-500" style="color:#666666;">₹{{ number_format($order->tax_amount, 2) }}</p>
                            </div>
                          @endif
                          <div class="dashboard__totalpayment-card-body-item total">
                            <h5 class="font-body--xl-400">Total:</h5>
                            <p class="font-body--xl-500">₹{{ number_format($order->grand_total, 2) }}</p>
                          </div>
                        </div>

                        @if ($order->payment_method === 'razorpay' && $order->payment_status !== 'paid')
                          <a href="{{ route('orders.pay', $order) }}" class="button button--md w-100" style="margin-top:16px;">
                            Complete Payment
                          </a>
                          @if ($order->payment_status === 'failed')
                            <p class="font-body--sm-400" style="margin-top:8px;color:#EA4B48;">Your last payment attempt didn't go through. Please try again.</p>
                          @endif
                        @endif

                        {{-- Bank Transfer: the merchant account from Admin → Settings → Payment, or the original
                             "we'll share details" note until it is configured. Verified by an admin in Sales → Payments. --}}
                        @if ($order->payment_method === 'bank_transfer' && $order->payment_status !== 'paid' && $order->order_status !== 'cancelled')
                          @php
                            $bankDetails = app(\App\Services\Payment\BankTransferDetails::class)->details();
                          @endphp
                          <div class="order-bank-details" data-bank-details style="margin-top:16px;border:1px solid #e5e5e5;border-radius:8px;padding:14px 16px;">
                            <h5 class="font-body--md-500" style="margin-bottom:8px;">Bank Transfer Details</h5>
                            @if ($bankDetails)
                              <p class="font-body--sm-400" style="color:#666666;margin-bottom:8px;">Please transfer ₹{{ number_format($order->grand_total, 2) }} to the account below and mention order <strong>#{{ $order->order_number }}</strong> in the remarks.</p>
                              <dl class="font-body--sm-400" style="display:grid;grid-template-columns:auto 1fr;gap:4px 12px;margin:0;">
                                <dt style="color:#666666;font-weight:400;">Account Name</dt><dd style="margin:0;word-break:break-word;">{{ $bankDetails['account_name'] }}</dd>
                                <dt style="color:#666666;font-weight:400;">Bank</dt><dd style="margin:0;word-break:break-word;">{{ $bankDetails['bank_name'] }}</dd>
                                <dt style="color:#666666;font-weight:400;">Account Number</dt><dd style="margin:0;word-break:break-all;">{{ $bankDetails['account_number'] }}</dd>
                                <dt style="color:#666666;font-weight:400;">IFSC</dt><dd style="margin:0;">{{ $bankDetails['ifsc'] }}</dd>
                                @if ($bankDetails['branch'])
                                  <dt style="color:#666666;font-weight:400;">Branch</dt><dd style="margin:0;word-break:break-word;">{{ $bankDetails['branch'] }}</dd>
                                @endif
                              </dl>
                              @if ($bankDetails['instructions'])
                                <p class="font-body--sm-400" style="color:#666666;margin-top:8px;white-space:pre-line;">{{ $bankDetails['instructions'] }}</p>
                              @endif
                              <p class="font-body--sm-400" style="color:#666666;margin-top:8px;">We'll confirm your order once the payment is received.</p>
                            @else
                              <p class="font-body--sm-400" style="color:#666666;margin:0;">Our team will share bank details with you. We'll confirm your order once the payment is received.</p>
                            @endif
                            @if ($order->payment?->status === 'rejected')
                              <p class="font-body--sm-400" style="margin-top:8px;color:#EA4B48;">We couldn't verify your transfer{{ $order->payment->admin_note ? ': '.$order->payment->admin_note : '.' }} Please contact us.</p>
                            @endif
                          </div>
                        @endif

                        {{-- LEGACY Manual UPI: no longer offered at checkout, but existing manual_upi orders can still submit
                             or resubmit their UTR reference. --}}
                        @if ($order->payment_method === 'manual_upi' && $order->payment_status !== 'paid')
                          <a href="{{ route('orders.manual-upi.pay', $order) }}" class="button button--md w-100" style="margin-top:16px;">
                            {{ $order->payment?->status === 'rejected' ? 'Resubmit Payment Proof' : 'Complete Payment' }}
                          </a>
                          @if ($order->payment?->status === 'rejected')
                            <p class="font-body--sm-400" style="margin-top:8px;color:#EA4B48;">Your payment could not be verified{{ $order->payment->admin_note ? ': '.$order->payment->admin_note : '.' }} Please resubmit.</p>
                          @elseif ($order->payment?->submitted_at)
                            <p class="font-body--sm-400" style="margin-top:8px;color:#666666;">We've received your payment reference and are verifying it.</p>
                          @endif
                        @endif

                        @if ($order->payment_method === 'cod' && $order->payment_status !== 'paid' && $order->order_status !== 'cancelled')
                          <p class="font-body--sm-400" style="margin-top:12px;color:#666666;">Cash on Delivery — please pay ₹{{ number_format($order->grand_total, 2) }} to the delivery partner when your order arrives.</p>
                        @endif

                        @if ($order->earnedVoucher)
                          <div class="order-voucher-note">
                            <strong>You earned a ₹{{ rtrim(rtrim(number_format((float) $order->earnedVoucher->value, 2, '.', ''), '0'), '.') }} voucher!</strong>
                            <span>Code <code>{{ $order->earnedVoucher->code }}</code> — valid on your next order until {{ $order->earnedVoucher->end_date->format('d M Y') }}, one use only.</span>
                          </div>
                        @endif

                        {{-- Customer-safe shipment tracking: only once a courier booking exists. Never shows provider
                             errors, raw responses, label/manifest links or any credential. --}}
                        @php
                          $trackedShipment = $order->activeShipment ?? $order->shipments->first(fn ($s) => $s->isVisibleToCustomer());
                        @endphp
                        @if ($trackedShipment && $trackedShipment->isVisibleToCustomer())
                          <div class="order-tracking" style="margin-top:16px;padding-top:12px;border-top:1px solid #e6e6e6;">
                            <p class="font-body--md-500" style="margin-bottom:6px;">Shipment: {{ $trackedShipment->customerStatusLabel() }}</p>
                            <p class="font-body--sm-400" style="margin:0;color:#666666;">
                              @if ($trackedShipment->courier_name)
                                Courier: {{ $trackedShipment->courier_name }} ·
                              @endif
                              Tracking number (AWB): <strong>{{ $trackedShipment->awb_number }}</strong>
                            </p>
                            @if ($trackedShipment->estimated_delivery_at && $trackedShipment->status !== \App\Models\Shipment::CANCELLED)
                              <p class="font-body--sm-400" style="margin:4px 0 0;color:#666666;">Expected delivery: {{ $trackedShipment->estimated_delivery_at->format('d M Y') }}</p>
                            @endif
                            @if ($trackedShipment->safeTrackingUrl() && $trackedShipment->status !== \App\Models\Shipment::CANCELLED)
                              <a href="{{ $trackedShipment->safeTrackingUrl() }}" target="_blank" rel="noopener noreferrer" class="font-body--sm-500" style="display:inline-block;margin-top:6px;color:#00B307;">Track your shipment &rarr;</a>
                            @endif
                            @if ($trackedShipment->status === \App\Models\Shipment::EXCEPTION)
                              <p class="font-body--sm-400" style="margin:6px 0 0;color:#666666;">The courier reported a delivery issue and will try again. Please keep your phone reachable.</p>
                            @endif
                            @if (! empty($trackedShipment->tracking_history))
                              <ul class="font-body--sm-400" style="margin:8px 0 0;padding-left:18px;color:#666666;">
                                @foreach (array_slice(array_reverse($trackedShipment->tracking_history), 0, 5) as $event)
                                  <li>{{ \App\Models\Shipment::eventTime($event['event_time'] ?? null) }} — {{ $event['message'] ?? '' }}{{ ! empty($event['location']) ? ' ('.$event['location'].')' : '' }}</li>
                                @endforeach
                              </ul>
                            @endif
                          </div>
                        @elseif (! in_array($order->order_status, ['delivered', 'cancelled'], true))
                          <p class="font-body--sm-400" style="margin-top:12px;color:#666666;">Tracking details will appear here once your order is dispatched.</p>
                        @endif
                      </div>
                    </div>
                  </div>
                </div>

                @if ($order->order_status === 'cancelled')
                  <p class="font-body--lg-400" style="color:#EA4B48;margin:24px 0;">This order was cancelled.</p>
                @else
                  <div class="progress__bar progress__bar-1x">
                    <div class="progress__bar-border">
                      <span class="progress__bar-border-active"></span>
                    </div>
                    @foreach (['Order received', 'Processing', 'On the way', 'Delivered'] as $index => $label)
                      @php $step = $index + 1; @endphp
                      <div class="progress__bar-item @if ($step <= $currentStep) active @endif">
                        <div class="progress__bar-item-ball">
                          @if ($step < $currentStep)
                            <p class="font-body--md-400 count-number count-number-active">{{ sprintf('%02d', $step) }}</p>
                            <span class="check-mark">
                              <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M16.6663 5.83301L7.49967 14.9997L3.33301 10.833" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                              </svg>
                            </span>
                          @else
                            <p class="font-body--md-400 count-number @if ($step === $currentStep) count-number-active @endif">{{ sprintf('%02d', $step) }}</p>
                          @endif
                        </div>
                        <h2 class="font-body--md-400">{{ $label }}</h2>
                      </div>
                    @endforeach
                  </div>
                @endif

                <div class="dashboard__order-history-table dashboard__order-history-table__product-content">
                  <div class="table-responsive">
                    <table class="table">
                      <thead>
                        <tr>
                          <th scope="col" class="dashboard__order-history-table-title">Product</th>
                          <th scope="col" class="dashboard__order-history-table-title">Price</th>
                          <th scope="col" class="dashboard__order-history-table-title">quantity</th>
                          <th scope="col" class="dashboard__order-history-table-title">Subtotal</th>
                        </tr>
                      </thead>
                      <tbody>
                        @foreach ($order->items as $item)
                          @php
                              $thumbnail = $item->product?->thumbnailImage();
                          @endphp
                          <tr>
                            <td class="dashboard__order-history-table-item align-middle">
                              @php
                                  $productLink = ($item->product && in_array($item->product_id, $linkableProductIds, true))
                                      ? route('products.show', $item->product->slug)
                                      : null;
                                  $canReviewItem = $productLink && in_array($item->product_id, $reviewableProductIds, true);
                              @endphp
                              <div class="dashboard__product-item">
                                <div class="dashboard__product-item-img">
                                  @if ($productLink)
                                    <a href="{{ $productLink }}" aria-label="View {{ $item->product_name }}"><img src="{{ storage_image_url($thumbnail?->image, asset('images/products/img-01.png')) }}" alt="{{ $item->product_name }}" /></a>
                                  @else
                                    <img src="{{ storage_image_url($thumbnail?->image, asset('images/products/img-01.png')) }}" alt="{{ $item->product_name }}" />
                                  @endif
                                </div>
                                <div>
                                  <h5 class="font-body--md-400">
                                    @if ($productLink)
                                      <a href="{{ $productLink }}">{{ $item->product_name }}</a>
                                    @else
                                      {{ $item->product_name }}
                                    @endif
                                  </h5>
                                  @if ($canReviewItem)
                                    <a href="{{ $productLink }}#write-review" class="font-body--sm-500 order-item-review-link">Write a Review</a>
                                  @endif
                                  @php
                                      // Variant details as snapshotted at order time — never re-read
                                      // from the live variant.
                                      $variantBits = array_filter([
                                          $item->variant_sku ? 'SKU '.$item->variant_sku : null,
                                          $item->variant_size,
                                          $item->variant_color,
                                          $item->variant_pack_quantity ? 'Pack of '.$item->variant_pack_quantity : null,
                                          ($item->weight && $item->unit) ? rtrim(rtrim(number_format((float) $item->weight, 2), '0'), '.').' '.$item->unit : null,
                                      ]);
                                  @endphp
                                  @if ($variantBits)
                                    <p class="font-body--md-400" style="color:#666666;">{{ implode(' · ', $variantBits) }}</p>
                                  @endif
                                </div>
                              </div>
                            </td>
                            <td class="dashboard__order-history-table-item order-date align-middle">₹{{ number_format($item->unit_price, 2) }}</td>
                            <td class="dashboard__order-history-table-item order-total align-middle">
                              <p class="order-total-price">x{{ $item->quantity }}</p>
                            </td>
                            <td class="dashboard__order-history-table-item order-status align-middle" style="text-align: left">
                              <p class="font-body--md-500">₹{{ number_format($item->total_price, 2) }}</p>
                            </td>
                          </tr>
                        @endforeach
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <!-- dashboard Secton  End  -->

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
