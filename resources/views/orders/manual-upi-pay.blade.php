{{-- LEGACY: Manual UPI is no longer offered at checkout (UPI is paid through Razorpay Checkout). This page stays
     only so customers with an existing manual_upi order can submit / resubmit their UTR reference. --}}
<x-layouts.app :noindex="true">
    <x-frontend.breadcrumb :items="[['My account', route('user-dashboard')], ['#'.$order->order_number, route('orders.show', $order)], ['Complete payment', url()->current()]]" />

    <section class="sf-page"><div class="container"><div><div><div class="sf-paycard">
              <h1 class="sf-page-title">
                  {{ $payment->status === 'rejected' ? 'Resubmit Payment Proof' : 'Complete Payment via UPI' }}
                </h1>

              @if (session('error'))
                <p class="font-body--md-400" style="color:#b3261e;text-align:center;margin-bottom:16px;">{{ session('error') }}</p>
              @endif

              <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span class="font-body--md-400">Order Number</span>
                <span class="font-body--md-500">#{{ $order->order_number }}</span>
              </div>
              <div style="display:flex;justify-content:space-between;margin-bottom:24px;">
                <span class="font-body--lg-400">Amount Payable</span>
                <span class="font-body--xl-500">₹{{ number_format($details['amount'], 2) }}</span>
              </div>

              @unless ($details['available'])
                <p class="font-body--md-400" style="color:#b3261e;text-align:center;margin-bottom:16px;">
                  Manual UPI payment isn't available right now. Please contact us and we'll help you complete the payment for this order.
                </p>
                <div style="text-align:center;">
                  <a href="{{ route('orders.show', $order) }}" class="button button--md">Back to Order</a>
                </div>
              @else
                @if ($payment->status === 'rejected')
                  <div style="background:#FDECEC;border:1px solid #b3261e;border-radius:8px;padding:12px 16px;margin-bottom:24px;">
                    <p class="font-body--sm-500" style="color:#b3261e;margin-bottom:4px;">Your last payment could not be verified.</p>
                    @if ($payment->admin_note)
                      <p class="font-body--sm-400" style="color:#666666;">{{ $payment->admin_note }}</p>
                    @endif
                    <p class="font-body--sm-400" style="color:#666666;margin-top:4px;">Please pay again and submit your reference below.</p>
                  </div>
                @endif

                <div style="text-align:center;margin-bottom:16px;">
                  {!! $details['qrSvg'] !!}
                </div>

                <div style="text-align:center;margin-bottom:24px;">
                  <p class="font-body--sm-400" style="color:#666666;margin-bottom:4px;">Pay to UPI ID</p>
                  <p class="font-body--md-500">{{ $details['upiId'] }}</p>
                </div>

                <p class="font-body--sm-400" style="color:#666666;text-align:center;margin-bottom:16px;">
                  Already paid? Just enter your UPI transaction / UTR reference below — please don't pay twice.
                </p>

                <form action="{{ route('orders.manual-upi.pay.store', $order) }}" method="POST" enctype="multipart/form-data">
                  @csrf

                  <div style="margin-bottom:16px;">
                    <label class="font-body--md-500" style="display:block;margin-bottom:6px;">UPI Transaction / UTR Reference</label>
                    <input type="text" name="upi_reference" required maxlength="100" value="{{ old('upi_reference', $payment->upi_reference) }}"
                      class="form-control" placeholder="e.g. 123456789012" style="width:100%;padding:10px 12px;border:1px solid #e5e5e5;border-radius:6px;" />
                    @error('upi_reference')
                      <p class="font-body--sm-400" style="color:#b3261e;margin-top:4px;">{{ $message }}</p>
                    @enderror
                  </div>

                  <div style="margin-bottom:20px;">
                    <label class="font-body--md-500" style="display:block;margin-bottom:6px;">Payment Screenshot (optional)</label>
                    <input type="file" name="screenshot" accept="image/jpeg,image/png,image/webp" style="width:100%;" />
                    @error('screenshot')
                      <p class="font-body--sm-400" style="color:#b3261e;margin-top:4px;">{{ $message }}</p>
                    @enderror
                  </div>

                  <button type="submit" class="button button--lg w-100">Submit Payment Proof</button>
                </form>

                <div style="text-align:center;margin-top:16px;">
                  <a href="{{ route('orders.show', $order) }}" class="font-body--sm-400" style="color:#666666;">Back to order</a>
                </div>
              @endunless
            </div>
          </div>
        </div>
      </div>
    </section>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
