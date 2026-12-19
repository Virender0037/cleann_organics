<x-layouts.app :noindex="true">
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
            <li class="active"><a href="{{ route('orders.pay', $order) }}">Complete Payment</a></li>
          </ul>
        </div>
      </div>
    </div>
    <!-- breedcrumb section end   -->

    <section class="shoping-cart section section--xl">
      <div class="container">
        <div class="row justify-content-center">
          <div class="col-lg-6">
            <div class="cart-table" style="padding:32px 24px;">
              <div class="section__head justify-content-center" style="margin-bottom:24px;">
                <h2 class="section--title-four font-title--sm">Complete Payment</h2>
              </div>

              @if (session('error'))
                <p class="font-body--md-400" style="color:#EA4B48;text-align:center;margin-bottom:16px;">{{ session('error') }}</p>
              @endif

              {{-- Arrived here after the session expired while Razorpay's result was being sent back
                   (SessionExpiryResponder). This page already asked Razorpay whether the order is paid. --}}
              @if (request()->boolean('confirming'))
                <p class="font-body--md-400" role="status" style="color:#B54708;background:#FFFAEB;border:1px solid #FEDF89;border-radius:6px;padding:12px;text-align:center;margin-bottom:16px;">
                  We are still confirming your last payment with Razorpay. If money was deducted, please do not pay again: this order will show as paid within a few minutes. Contact support if it doesn't.
                </p>
              @endif

              <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span class="font-body--md-400">Order Number</span>
                <span class="font-body--md-500">#{{ $order->order_number }}</span>
              </div>
              <div style="display:flex;justify-content:space-between;margin-bottom:24px;">
                <span class="font-body--lg-400">Amount Payable</span>
                <span class="font-body--xl-500">₹{{ number_format((float) $payment->amount, 2) }}</span>
              </div>

              @if ($gatewayError)
                <p class="font-body--md-400" style="color:#EA4B48;text-align:center;margin-bottom:16px;">{{ $gatewayError }}</p>
                <div style="display:flex;gap:12px;justify-content:center;">
                  <a href="{{ route('orders.pay', $order) }}" class="button button--md">Try Again</a>
                  <a href="{{ route('orders.show', $order) }}" class="button button--md button--disable">Back to Order</a>
                </div>
              @else
                <p id="razorpay-status" class="font-body--md-400" role="status" aria-live="polite" style="display:none;text-align:center;margin-bottom:16px;"></p>
                <button id="razorpay-pay-button" type="button" class="button button--lg w-100" data-label="Pay ₹{{ number_format((float) $payment->amount, 2) }} Now">
                  Pay ₹{{ number_format((float) $payment->amount, 2) }} Now
                </button>
                <p class="font-body--sm-400" style="text-align:center;margin-top:12px;color:#666666;">
                  Pay with UPI (GPay, PhonePe, Paytm &amp; other UPI apps), cards, net banking or wallets — secured by Razorpay.
                </p>
                <div style="text-align:center;margin-top:16px;">
                  <a href="{{ route('orders.show', $order) }}" class="font-body--sm-400" style="color:#666666;">Cancel and go back to order</a>
                </div>
              @endif
            </div>
          </div>
        </div>
      </div>
    </section>

    @unless ($gatewayError)
      {{-- Only the public Key ID is rendered here; the key secret and webhook secret never leave the server. --}}
      <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
      <script>
        (function () {
          var payButton = document.getElementById('razorpay-pay-button');
          var statusEl = document.getElementById('razorpay-status');
          if (!payButton) return;

          var payLabel = payButton.getAttribute('data-label');
          var completing = false;
          var scriptMissing = false;

          function showStatus(message, isError) {
            statusEl.textContent = message;
            statusEl.style.color = isError ? '#EA4B48' : '#00B307';
            statusEl.style.display = message ? 'block' : 'none';
          }

          function setBusy(busy, label) {
            payButton.disabled = busy;
            payButton.textContent = busy ? (label || 'Opening secure checkout…') : payLabel;
          }

          function submitVerification(response) {
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = @json(route('orders.pay.verify', $order));

            var fields = {
              _token: @json(csrf_token()),
              razorpay_payment_id: response.razorpay_payment_id,
              razorpay_order_id: response.razorpay_order_id,
              razorpay_signature: response.razorpay_signature
            };

            Object.keys(fields).forEach(function (key) {
              var input = document.createElement('input');
              input.type = 'hidden';
              input.name = key;
              input.value = fields[key] || '';
              form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
          }

          function openCheckout() {
            // Checkout.js can be blocked (ad blocker, network, offline). Say so instead of failing silently.
            if (typeof window.Razorpay === 'undefined') {
              showStatus('We could not load the secure payment window. Please check your internet connection (or disable any ad blocker) and try again.', true);
              scriptMissing = true;
              payButton.textContent = 'Retry';
              return;
            }

            setBusy(true);
            showStatus('', false);

            var options = {
              key: @json($razorpayKeyId),
              amount: @json($amountInPaise),
              currency: 'INR',
              name: @json(config('app.name')),
              description: @json('Order #'.$order->order_number),
              order_id: @json($payment->gateway_order_id),
              notes: { order_number: @json($order->order_number) },
              prefill: {
                name: @json($customerName),
                email: @json($customerEmail),
                contact: @json($customerPhone)
              },
              // UPI first (intent on mobile / QR on desktop — whatever the merchant account has activated); the
              // default blocks keep cards, net banking and wallets available below it.
              config: {
                display: {
                  blocks: {
                    upi: {
                      name: 'Pay using UPI',
                      instruments: [{ method: 'upi' }]
                    }
                  },
                  sequence: ['block.upi'],
                  preferences: { show_default_blocks: true }
                }
              },
              retry: { enabled: true },
              theme: { color: '#00B307' },
              handler: function (response) {
                // Razorpay says the payment went through: the server still verifies the signature and asks Razorpay
                // for the real amount before anything is marked paid.
                completing = true;
                setBusy(true, 'Confirming your payment…');
                showStatus('Payment received — confirming it with Razorpay. Please don\'t close this page or pay again.', false);
                submitVerification(response);
              },
              modal: {
                ondismiss: function () {
                  if (completing) return;
                  setBusy(false);
                  fetch(@json(route('orders.pay.cancel', $order)), {
                    method: 'POST',
                    headers: {
                      'X-CSRF-TOKEN': @json(csrf_token()),
                      'Accept': 'application/json'
                    }
                  }).catch(function () {});
                }
              }
            };

            var rzp;
            try {
              rzp = new window.Razorpay(options);
            } catch (e) {
              setBusy(false);
              showStatus('We could not open the secure payment window. Please try again.', true);
              return;
            }

            rzp.on('payment.failed', function () {
              // Razorpay shows its own message inside the modal and lets the customer retry there (retry.enabled).
              // The webhook records the failure server-side; here we only show a plain, friendly note.
              setBusy(false);
              showStatus('That payment attempt didn\'t go through. No money is taken for a failed attempt — you can try again, or use a different UPI app or payment method.', true);
            });

            rzp.open();
          }

          payButton.addEventListener('click', function () {
            if (payButton.disabled) return;
            // Retrying after Checkout.js failed to load: reload the page so the script is fetched again.
            if (scriptMissing) { window.location.reload(); return; }
            openCheckout();
          });

          // Coming back via the browser's Back button can restore this page from cache with a stale button state:
          // reload so the server re-checks (and reconciles) the payment first.
          window.addEventListener('pageshow', function (event) {
            if (event.persisted) { window.location.reload(); }
          });
        })();
      </script>
    @endunless

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
