<x-admin-layout title="Payment Details">

    <main id="ap-main" class="pc-container-edit admin-content-padded">

        <x-admin.breadcrumb :items="[
            ['label' => 'Sales'],
            ['label' => 'Payments', 'url' => route('admin.sales.payments.index')],
            ['label' => 'Payment Details'],
        ]" />
        <x-admin.page-header title="Payment Details" subtitle="View complete transaction information">
            <x-slot:actions>
                @adminroute('admin.sales.payments.index')<a href="{{ route('admin.sales.payments.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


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
                                <p class="mb-0">{{ $payment->paid_at ? $payment->paid_at->inStoreTime()->format('d M Y, h:i A') : '—' }}</p>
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
                                    <p class="mb-0">{{ $payment->refunded_at->inStoreTime()->format('d M Y, h:i A') }}</p>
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
                     Recorded by RazorpayPaymentService; the paid record above is unchanged. Refund it below. --}}
                @if (! empty($payment->meta['duplicate_captures']))
                    <div class="card mb-4 border-danger" data-duplicate-captures>
                        <div class="card-header">
                            <h5 class="text-danger mb-0">Duplicate payment — refund review needed</h5>
                        </div>
                        <div class="card-body">
                            <p class="text-muted">Razorpay captured the payment(s) below for this order after it was already paid. Check them in the Razorpay Dashboard, then request the refund of the extra amount below.</p>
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

                @php($refundService = app(\App\Services\Orders\RefundService::class))
                @php($left = $refundService->refundable($payment))
                <div class="card mb-4" id="refunds">
                    <div class="card-header"><h2 class="h5">Refunds</h2></div>
                    <div class="card-body">
                        @if ($payment->refunds->isNotEmpty())
                            <ul>@foreach ($payment->refunds as $refund)<li>{{ \App\Support\Money::show($refund->amount_paise) }} · {{ $refund->statusLabel() }}{{ $refund->is_duplicate_payment ? ' · extra payment' : '' }} @adminroute('admin.sales.refunds.show')<a href="{{ route('admin.sales.refunds.show', $refund) }}">{{ $refund->refund_number }}</a>@endadminroute</li>@endforeach</ul>
                        @endif
                        @foreach (array_merge([null], array_column($payment->meta['duplicate_captures'] ?? [], 'gateway_payment_id')) as $extra)
                            @php($available = $extra === null ? $left : $refundService->refundable($payment, $extra))
                            @if ($available > 0)
                                @adminroute('admin.sales.refunds.store')
                                <form method="POST" action="{{ route('admin.sales.refunds.store', $payment) }}" class="mb-3">@csrf
                                    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                    @if ($extra)<input type="hidden" name="gateway_payment_id" value="{{ $extra }}">@endif
                                    <h3 class="h6">{{ $extra ? 'Refund the extra payment '.$extra : 'Request a refund' }}</h3>
                                    <p class="ap-note">Up to {{ \App\Support\Money::show($available) }}. Requesting sends no money.</p>
                                    <div class="row g-2 align-items-end">
                                        <div class="col-sm-4"><label class="form-label" for="refund-amount-{{ $loop->index }}">Amount (₹)</label><input id="refund-amount-{{ $loop->index }}" name="amount" class="form-control @error('amount') is-invalid @enderror" inputmode="decimal" value="{{ old('amount', $extra ? \App\Support\Money::rupees($available) : '') }}" required>@error('amount') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror</div>
                                        <div class="col-sm-5"><label class="form-label" for="refund-reason-{{ $loop->index }}">Reason</label><input id="refund-reason-{{ $loop->index }}" name="reason" class="form-control" maxlength="500" value="{{ old('reason', $extra ? 'Customer paid twice' : '') }}" required></div>
                                        <div class="col-sm-3"><button type="submit" class="btn btn-light-secondary">Request</button></div>
                                    </div>
                                </form>
                                @endadminroute
                            @elseif ($extra === null && $payment->refunds->isEmpty())
                                <p class="text-muted mb-0">{{ $payment->status === 'paid' ? 'Nothing is left to refund.' : 'Nothing has been received on this payment, so there is nothing to refund.' }}</p>
                            @endif
                        @endforeach
                    </div>
                </div>

                @if ($payment->payment_method === 'cod')
                    <div class="card mb-4" id="cash">
                        <div class="card-header"><h2 class="h5">Cash on Delivery</h2></div>
                        <div class="card-body">
                            @if ($payment->status === 'paid')
                                <p class="mb-0">Cash recorded as received on {{ $payment->paid_at?->inStoreTime()->format('d M Y, h:i A') ?? 'an unknown date' }}.</p>
                            @elseif ($payment->status === 'pending' && $payment->order?->order_status === 'delivered')
                                <p>Record this only when the ₹{{ number_format((float) $payment->amount, 2) }} has reached you. The order then counts as paid in the dashboard and reports.</p>
                                @adminroute('admin.sales.payments.collect')<form action="{{ route('admin.sales.payments.collect', $payment) }}" method="POST" data-confirm="Record ₹{{ number_format((float) $payment->amount, 2) }} in cash as received for order #{{ $payment->order->order_number }}? This cannot be undone here." data-confirm-button="Record cash">
                                    @csrf
                                    @method('PATCH')
                                    <div class="mb-2">
                                        <label class="form-label" for="cash-amount">Amount received (₹)</label>
                                        <input type="number" id="cash-amount" name="amount_received" class="form-control @error('amount_received') is-invalid @enderror" step="0.01" min="0.01" inputmode="decimal" value="{{ old('amount_received') }}" required>
                                        @error('amount_received') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label" for="cash-note">Note (optional)</label>
                                        <input type="text" id="cash-note" name="admin_note" class="form-control" maxlength="500">
                                    </div>
                                    <button type="submit" class="btn btn-success"><i class="ph ph-money me-1" aria-hidden="true"></i> Record cash received</button>
                                </form>@endadminroute
                            @else
                                <p class="text-muted mb-0">Cash can be recorded once the order is marked Delivered.</p>
                            @endif
                        </div>
                    </div>
                @endif

@if ($payment->audits->isNotEmpty())
                    <div class="card mb-4" id="payment-record">
                        <div class="card-header"><h2 class="h5">Payment record</h2></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table mb-0">
                                    <thead><tr><th>When</th><th>Who</th><th>What</th><th class="text-end">Amount</th><th>Note</th></tr></thead>
                                    <tbody>
                                        @foreach ($payment->audits as $audit)
                                            <tr>
                                                <td class="text-nowrap">{{ $audit->created_at->inStoreTime()->format('d M Y, h:i A') }}</td>
                                                <td>{{ $audit->admin_name ?? 'Unknown' }}</td>
                                                <td>{{ $audit->label() }}</td>
                                                <td class="text-end text-nowrap">₹{{ number_format((float) $audit->amount, 2) }}</td>
                                                <td>{{ $audit->note ?? '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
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
                                    <p class="mb-0">{{ $payment->submitted_at ? $payment->submitted_at->inStoreTime()->format('d M Y, h:i A') : '—' }}</p>
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label class="text-muted">Payment Screenshot</label>
                                    <p class="mb-0">
                                        @if ($payment->proof_path)
                                            @adminroute('admin.sales.payments.proof')<a href="{{ route('admin.sales.payments.proof', $payment) }}" target="_blank" rel="noopener">@endadminroute View Screenshot @adminroute('admin.sales.payments.proof')</a>@endadminroute
                                        @else
                                            Not submitted
                                        @endif
                                    </p>
                                </div>
                            </div>

                            @if ($payment->status === 'pending' && $payment->upi_reference)
                                <hr>

                                @adminroute('admin.sales.payments.verify')<form action="{{ route('admin.sales.payments.verify', $payment) }}" method="POST" class="mb-3">
                                    @csrf
                                    @method('PATCH')
                                    <div class="mb-2">
                                        <label for="fld-admin-note" class="form-label">Note (optional)</label>
                                        <input id="fld-admin-note" type="text" name="admin_note" class="form-control" maxlength="500" placeholder="e.g. Verified against bank statement">
                                    </div>
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="ph ph-check-circle me-1"></i>
                                        Verify &amp; Mark Paid
                                    </button>
                                </form>@endadminroute

                                @adminroute('admin.sales.payments.reject')<form action="{{ route('admin.sales.payments.reject', $payment) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <div class="mb-2">
                                        <label for="fld-admin-note-2" class="form-label">Reason for rejection</label>
                                        <input id="fld-admin-note-2" type="text" name="admin_note" class="form-control" maxlength="500" required placeholder="e.g. Reference number doesn't match any received payment">
                                    </div>
                                    <button type="submit" class="btn btn-outline-danger w-100">
                                        <i class="ph ph-x-circle me-1"></i>
                                        Reject
                                    </button>
                                </form>@endadminroute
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

                                @adminroute('admin.sales.payments.verify')<form action="{{ route('admin.sales.payments.verify', $payment) }}" method="POST" class="mb-3">
                                    @csrf
                                    @method('PATCH')
                                    <div class="mb-2">
                                        <label for="fld-bank-reference" class="form-label">Bank reference (UTR)</label>
                                        <input id="fld-bank-reference" type="text" name="reference" class="form-control @error('reference') is-invalid @enderror" maxlength="100" value="{{ old('reference') }}" aria-describedby="bank-reference-help">
                                        @error('reference') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                                        <small id="bank-reference-help" class="text-muted">As printed on your bank statement. It stops the same transfer from being credited to two orders.</small>
                                    </div>
                                    <div class="mb-2">
                                        <label for="fld-admin-note-3" class="form-label">Note</label>
                                        <input id="fld-admin-note-3" type="text" name="admin_note" class="form-control @error('admin_note') is-invalid @enderror" maxlength="500" value="{{ old('admin_note') }}" placeholder="Needed only if the statement shows no reference">
                                        @error('admin_note') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                                    </div>
                                    @if (session('duplicate_reference') || old('separate_transfer'))
                                        <div class="form-check mb-2">
                                            <input type="checkbox" id="fld-separate" name="separate_transfer" value="1" class="form-check-input" @checked(old('separate_transfer'))>
                                            <label for="fld-separate" class="form-check-label">I checked the statement: this is a separate transfer with the same reference. The note says why.</label>
                                        </div>
                                    @endif
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="ph ph-check-circle me-1"></i>
                                        Verify &amp; Mark Paid
                                    </button>
                                </form>@endadminroute

                                @if ($payment->status === 'pending')
                                    @adminroute('admin.sales.payments.reject')<form action="{{ route('admin.sales.payments.reject', $payment) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <div class="mb-2">
                                            <label for="fld-admin-note-4" class="form-label">Reason for rejection</label>
                                            <input id="fld-admin-note-4" type="text" name="admin_note" class="form-control" maxlength="500" required placeholder="e.g. No matching transfer received">
                                        </div>
                                        <button type="submit" class="btn btn-outline-danger w-100">
                                            <i class="ph ph-x-circle me-1"></i>
                                            Reject
                                        </button>
                                    </form>@endadminroute
                                @endif
                            @else
                                <p class="text-muted mb-0">This bank transfer has been verified.</p>
                            @endif
                        </div>
                    </div>
                @elseif ($payment->payment_method !== 'cod')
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
                            @adminroute('admin.sales.orders.print')<a href="{{ route('admin.sales.orders.print', $payment->order) }}" target="_blank" rel="noopener" class="btn btn-light-primary" title="Opens the printable order sheet with the payment details — choose &quot;Save as PDF&quot; in the print dialog">
                                <i class="ph ph-download-simple me-1"></i>
                                Receipt (Print / Save as PDF)
                            </a>@endadminroute
                        @endif


                        @adminroute('admin.sales.refunds.store')
                        <a href="#refunds" class="btn btn-light-secondary">
                            <i class="ph ph-arrow-counter-clockwise me-1" aria-hidden="true"></i>
                            Request a refund
                        </a>
                        @endadminroute
                    </div>
                </div>

            </div>

        </div>

    </main>

</x-admin-layout>