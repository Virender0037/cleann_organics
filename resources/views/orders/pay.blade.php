<x-layouts.app :noindex="true">
    <x-frontend.breadcrumb :items="[['My account', route('user-dashboard')], ['#'.$order->order_number, route('orders.show', $order)], ['Complete payment', url()->current()]]" />

    <section class="sf-page"><div class="container"><div><div><div class="sf-paycard">
              <h1 class="sf-page-title">Complete Payment</h1>

              @if (session('error'))
                <p class="font-body--md-400" style="color:#b3261e;text-align:center;margin-bottom:16px;">{{ session('error') }}</p>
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

              @if ($secondsLeft !== null)
                <p id="pay-deadline" class="font-body--md-400" style="text-align:center;margin-bottom:16px;" data-seconds="{{ $secondsLeft }}">
                  Please pay by <strong>{{ $order->payment_expires_at->inStoreTime()->format('g:i A') }}</strong>. We keep your items until then<span data-left aria-hidden="true"></span>.
                </p>
              @endif

              @if ($gatewayError)
                <p class="font-body--md-400" style="color:#b3261e;text-align:center;margin-bottom:16px;">{{ $gatewayError }}</p>
                <div style="display:flex;gap:12px;justify-content:center;">
                  <a href="{{ route('orders.pay', $order) }}" class="button button--md">Try Again</a>
                  <a href="{{ route('orders.show', $order) }}" class="button button--md button--outline">Back to Order</a>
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
          // Counted from when the page was made, so a wrong clock on the customer's device does not matter.
          var deadline = document.getElementById('pay-deadline');
          var endsAt = deadline ? performance.now() + Number(deadline.getAttribute('data-seconds')) * 1000 : null;
          function secondsLeft() { return endsAt === null ? null : Math.max(0, Math.round((endsAt - performance.now()) / 1000)); }
          if (deadline) {
            var tick = setInterval(function () {
              var left = secondsLeft();
              deadline.querySelector('[data-left]').textContent = ' (' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') + ' left)';
              if (left > 0) return;
              clearInterval(tick);
              // The server asks Razorpay what happened and shows the result.
              if (!completing) { payButton.disabled = true; window.location.reload(); }
            }, 1000);
          }
          var scriptMissing = false;

          function showStatus(message, isError) {
            statusEl.textContent = message;
            statusEl.style.color = isError ? '#b3261e' : '#2c742f';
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

            if (secondsLeft() === 0) { window.location.reload(); return; }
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
              // Razorpay closes its window by itself when the time is over.
              timeout: secondsLeft() === null ? undefined : secondsLeft(),
              retry: { enabled: true },
              theme: { color: '#2c742f' },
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
