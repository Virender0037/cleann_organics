<x-admin-layout title="Payment Details">

    <main class="pc-container-edit admin-content-padded">

        <x-admin.page-header title="Payment Details" subtitle="View complete transaction information">
            <x-slot:actions>
                <a href="{{ route('admin.sales.payments.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.breadcrumb :items="[
            ['label' => 'Sales'],
            ['label' => 'Payments', 'url' => route('admin.sales.payments.index')],
            ['label' => 'Payment Details'],
        ]" />

        @include('admin.partials.alerts')

        <div class="row">

            <div class="col-lg-8">

                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Transaction Information</h5>
                    </div>

                    <div class="card-body">
                        <div class="row">

                            <div class="col-md-6 mb-3">
                                <label class="text-muted">Transaction ID</label>
                                <p class="fw-bold mb-0">{{ $payment->transaction_id ?? '—' }}</p>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="text-muted">Order Number</label>
                                <p class="fw-bold mb-0">#{{ $payment->order->order_number ?? '—' }}</p>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="text-muted">Payment Method</label>
                                <p class="mb-0">
                                    <span class="badge bg-info text-dark">{{ match ($payment->payment_method) { 'manual_upi' => 'MANUAL UPI (LEGACY)', 'upi' => 'UPI (LEGACY)', default => strtoupper(str_replace('_', ' ', $payment->payment_method)) } }}</span>
                                </p>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="text-muted">Payment Status</label>
                                <p class="mb-0">
                                    <x-admin.status-badge :status="$payment->status" /> <x-admin.test-payment-badge :payment="$payment" />
                                </p>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="text-muted">Amount</label>
                                <p class="fw-bold mb-0">₹{{ number_format((float) $payment->amount, 2) }}</p>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="text-muted">Paid At</label>
                                <p class="mb-0">{{ $payment->paid_at ? $payment->paid_at->format('d M Y, h:i A') : '—' }}</p>
                            </div>

                            @if ($payment->gateway_order_id || $payment->gateway_payment_id)
                                <div class="col-md-6 mb-3">
                                    <label class="text-muted">Razorpay Order ID</label>
                                    <p class="mb-0 text-break">{{ $payment->gateway_order_id ?? '—' }}</p>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="text-muted">Razorpay Payment ID</label>
                                    <p class="mb-0 text-break">{{ $payment->gateway_payment_id ?? '—' }}</p>
                                </div>
                            @endif

                            @if ($payment->failure_reason)
                                <div class="col-md-12 mb-3">
                                    <label class="text-muted">Failure Reason</label>
                                    <p class="mb-0 text-danger">{{ $payment->failure_reason }}</p>
                                </div>
                            @endif

                            @if ($payment->refunded_at)
                                <div class="col-md-6 mb-3">
                                    <label class="text-muted">Refunded At</label>
                                    <p class="mb-0">{{ $payment->refunded_at->format('d M Y, h:i A') }}</p>
                                </div>
                            @endif

                            @if ($payment->admin_note)
                                <div class="col-md-12 mb-3">
                                    <label class="text-muted">Admin Note</label>
                                    <p class="mb-0">{{ $payment->admin_note }}</p>
                                </div>
                            @endif

                        </div>
                    </div>
                </div>

                {{-- A second, different Razorpay payment captured for an already-paid order (customer paid twice).
                     Recorded by RazorpayPaymentService; the paid record above is unchanged. Refund it from the Razorpay
                     Dashboard — this system does not issue refunds. --}}
                @if (! empty($payment->meta['duplicate_captures']))
                    <div class="card mb-4 border-danger" data-duplicate-captures>
                        <div class="card-header">
                            <h5 class="text-danger mb-0">Duplicate payment — refund review needed</h5>
                        </div>
                        <div class="card-body">
                            <p class="text-muted">Razorpay captured the payment(s) below for this order after it was already paid. Check them in the Razorpay Dashboard and refund the extra amount to the customer.</p>
                            <ul class="mb-0">
                                @foreach ($payment->meta['duplicate_captures'] as $duplicate)
                                    <li>
                                        <code>{{ $duplicate['gateway_payment_id'] ?? '—' }}</code>
                                        — ₹{{ number_format(((int) ($duplicate['amount_paise'] ?? 0)) / 100, 2) }} {{ $duplicate['currency'] ?? '' }}
                                        @if (! empty($duplicate['detected_at']))
                                            <span class="text-muted">(detected {{ \Illuminate\Support\Carbon::parse($duplicate['detected_at'])->format('d M Y, h:i A') }})</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                @if ($payment->payment_method === 'manual_upi')
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5>Manual UPI Verification <span class="badge bg-light text-dark">Legacy</span></h5>
                        </div>

                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="text-muted">UPI Reference (UTR)</label>
                                    <p class="fw-bold mb-0">{{ $payment->upi_reference ?? '—' }}</p>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="text-muted">Submitted At</label>
                                    <p class="mb-0">{{ $payment->submitted_at ? $payment->submitted_at->format('d M Y, h:i A') : '—' }}</p>
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label class="text-muted">Payment Screenshot</label>
                                    <p class="mb-0">
                                        @if ($payment->proof_path)
                                            <a href="{{ route('admin.sales.payments.proof', $payment) }}" target="_blank" rel="noopener">View Screenshot</a>
                                        @else
                                            Not submitted
                                        @endif
                                    </p>
                                </div>
                            </div>

                            @if ($payment->status === 'pending' && $payment->upi_reference)
                                <hr>

                                <form action="{{ route('admin.sales.payments.verify', $payment) }}" method="POST" class="mb-3">
                                    @csrf
                                    @method('PATCH')
                                    <div class="mb-2">
                                        <label class="form-label">Note (optional)</label>
                                        <input type="text" name="admin_note" class="form-control" maxlength="500" placeholder="e.g. Verified against bank statement">
                                    </div>
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="ph ph-check-circle me-1"></i>
                                        Verify &amp; Mark Paid
                                    </button>
                                </form>

                                <form action="{{ route('admin.sales.payments.reject', $payment) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <div class="mb-2">
                                        <label class="form-label">Reason for rejection</label>
                                        <input type="text" name="admin_note" class="form-control" maxlength="500" required placeholder="e.g. Reference number doesn't match any received payment">
                                    </div>
                                    <button type="submit" class="btn btn-outline-danger w-100">
                                        <i class="ph ph-x-circle me-1"></i>
                                        Reject
                                    </button>
                                </form>
                            @elseif ($payment->status === 'pending')
                                <p class="text-muted mb-0">Waiting for the customer to submit a payment reference.</p>
                            @endif
                        </div>
                    </div>
                @elseif ($payment->payment_method === 'bank_transfer')
                    {{-- Bank transfers have no customer proof upload: an admin checks the bank statement, then verifies.
                         Verification is what makes the order eligible for shipping (see FulfilmentService). --}}
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5>Bank Transfer Verification</h5>
                        </div>

                        <div class="card-body">
                            @if (in_array($payment->status, ['pending', 'rejected'], true))
                                <p class="text-muted">Check your bank statement for ₹{{ number_format((float) $payment->amount, 2) }} against order {{ $payment->order->order_number ?? '' }} before verifying. The order cannot be shipped until this payment is verified.</p>

                                <form action="{{ route('admin.sales.payments.verify', $payment) }}" method="POST" class="mb-3">
                                    @csrf
                                    @method('PATCH')
                                    <div class="mb-2">
                                        <label class="form-label">Note (optional)</label>
                                        <input type="text" name="admin_note" class="form-control" maxlength="500" placeholder="e.g. Received via NEFT, bank ref 12345">
                                    </div>
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="ph ph-check-circle me-1"></i>
                                        Verify &amp; Mark Paid
                                    </button>
                                </form>

                                @if ($payment->status === 'pending')
                                    <form action="{{ route('admin.sales.payments.reject', $payment) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <div class="mb-2">
                                            <label class="form-label">Reason for rejection</label>
                                            <input type="text" name="admin_note" class="form-control" maxlength="500" required placeholder="e.g. No matching transfer received">
                                        </div>
                                        <button type="submit" class="btn btn-outline-danger w-100">
                                            <i class="ph ph-x-circle me-1"></i>
                                            Reject
                                        </button>
                                    </form>
                                @endif
                            @else
                                <p class="text-muted mb-0">This bank transfer has been verified.</p>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5>Gateway Response</h5>
                        </div>

                        <div class="card-body">
                            <p class="text-muted mb-0">Not available — this system doesn't record raw gateway response payloads.</p>
                        </div>
                    </div>
                @endif

            </div>

            <div class="col-lg-4">

                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Customer</h5>
                    </div>

                    <div class="card-body">
                        <p class="mb-1"><strong>{{ $payment->order->user->name ?? '—' }}</strong></p>
                        <p class="mb-1">{{ $payment->order->user->email ?? '—' }}</p>
                        <p class="mb-0">{{ $payment->order->user->phone ?? '—' }}</p>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Order Summary</h5>
                    </div>

                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Order Total</span>
                            <strong>₹{{ number_format((float) ($payment->order->grand_total ?? 0), 2) }}</strong>
                        </div>

                        <div class="d-flex justify-content-between mb-2">
                            <span>Payment Recorded</span>
                            <strong class="text-success">₹{{ number_format((float) $payment->amount, 2) }}</strong>
                        </div>

                        <div class="d-flex justify-content-between">
                            <span>Balance</span>
                            <strong>₹{{ number_format((float) (($payment->order->grand_total ?? 0) - $payment->amount), 2) }}</strong>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Actions</h5>
                    </div>

                    <div class="card-body d-grid gap-2">
                        @if ($payment->order)
                            <a href="{{ route('admin.sales.orders.print', $payment->order) }}" target="_blank" rel="noopener" class="btn btn-light-primary" title="Opens the printable order sheet with the payment details — choose &quot;Save as PDF&quot; in the print dialog">
                                <i class="ph ph-download-simple me-1"></i>
                                Receipt (Print / Save as PDF)
                            </a>
                        @endif


                        <button class="btn btn-light-danger" disabled aria-disabled="true" title="Not implemented — refunds are not processed from this panel. Refund Razorpay payments from the Razorpay dashboard.">
                            <i class="ph ph-arrow-counter-clockwise me-1"></i>
                            Refund Payment <small>(not available yet)</small>
                        </button>
                    </div>
                </div>

            </div>

        </div>

    </main>

</x-admin-layout>