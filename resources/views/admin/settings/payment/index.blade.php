<x-admin-layout title="Payment Settings">

<main class="pc-container-edit">

    <x-admin.page-header title="Payment Settings" subtitle="Online payments, bank transfer details and legacy Manual UPI" />

    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Payment']]" />

    @include('admin.partials.alerts')

    <div class="alert alert-info" role="alert" data-payment-settings-note>
        <strong>How checkout payments work:</strong> customers can choose <em>Pay Online</em> (Razorpay Checkout — UPI apps, cards, net banking and wallets, depending on what your Razorpay account has activated),
        <em>Cash on Delivery</em> or <em>Bank Transfer</em>. Razorpay is configured only in the server's <code>.env</code> file
        (<code>RAZORPAY_KEY_ID</code>, <code>RAZORPAY_KEY_SECRET</code>, <code>RAZORPAY_WEBHOOK_SECRET</code>) — never on this page.
        Manual UPI (QR code + screenshot) is no longer offered at checkout; its UPI ID below is used only for existing Manual UPI orders.
    </div>

    <div class="card mb-4" data-razorpay-status>
        <div class="card-header">
            <h5>Razorpay (Pay Online)</h5>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="text-muted d-block">API keys</label>
                    @if ($razorpayStatus['configured'])
                        <span class="badge bg-success">Configured</span>
                        @if ($razorpayStatus['mode'])
                            <span class="badge bg-light text-dark">{{ $razorpayStatus['mode'] }} mode</span>
                        @endif
                    @else
                        <span class="badge bg-danger">Not configured</span>
                    @endif
                </div>

                <div class="col-md-4 mb-3">
                    <label class="text-muted d-block">Webhook secret</label>
                    @if ($razorpayStatus['webhook_secret_set'])
                        <span class="badge bg-success">Set</span>
                    @else
                        <span class="badge bg-warning text-dark">Not set</span>
                    @endif
                </div>
            </div>

            <p class="text-muted mb-1">Keys are read from <code>.env</code> on the server and are never shown here. After changing them, run <code>php artisan config:clear</code> (or re-cache config).</p>
            <p class="text-muted mb-0">In the Razorpay Dashboard → Webhooks, point a webhook at <code>{{ url('/api/webhooks/razorpay') }}</code> with the same secret, subscribed to <code>payment.captured</code>, <code>payment.failed</code> and <code>order.paid</code>.</p>
        </div>
    </div>

    <form action="{{ route('admin.settings.payment.update') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="card mb-4">
            <div class="card-header">
                <h5>Bank Transfer</h5>
            </div>

            <div class="card-body">
                <p class="text-muted">Shown to the customer on their order page for unpaid Bank Transfer orders. Leave all four account fields empty to show “Our team will share bank details with you” instead.</p>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="bank_account_name">Account Holder Name</label>
                        <input type="text" id="bank_account_name" name="bank_account_name" maxlength="150" class="form-control @error('bank_account_name') is-invalid @enderror" value="{{ old('bank_account_name', $settings['bank_account_name'] ?? '') }}">
                        @error('bank_account_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="bank_name">Bank Name</label>
                        <input type="text" id="bank_name" name="bank_name" maxlength="150" class="form-control @error('bank_name') is-invalid @enderror" value="{{ old('bank_name', $settings['bank_name'] ?? '') }}">
                        @error('bank_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="bank_account_number">Account Number</label>
                        <input type="text" id="bank_account_number" name="bank_account_number" maxlength="40" inputmode="numeric" autocomplete="off" class="form-control @error('bank_account_number') is-invalid @enderror" value="{{ old('bank_account_number', $settings['bank_account_number'] ?? '') }}">
                        @error('bank_account_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="bank_ifsc">IFSC Code</label>
                        <input type="text" id="bank_ifsc" name="bank_ifsc" maxlength="11" autocomplete="off" style="text-transform:uppercase;" class="form-control @error('bank_ifsc') is-invalid @enderror" value="{{ old('bank_ifsc', $settings['bank_ifsc'] ?? '') }}" placeholder="HDFC0001234">
                        @error('bank_ifsc') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="bank_branch">Branch <span class="text-muted">(optional)</span></label>
                        <input type="text" id="bank_branch" name="bank_branch" maxlength="150" class="form-control @error('bank_branch') is-invalid @enderror" value="{{ old('bank_branch', $settings['bank_branch'] ?? '') }}">
                        @error('bank_branch') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="form-label" for="bank_instructions">Instructions for customers <span class="text-muted">(optional)</span></label>
                        <textarea id="bank_instructions" name="bank_instructions" rows="3" maxlength="1000" class="form-control @error('bank_instructions') is-invalid @enderror" placeholder="e.g. Use NEFT/IMPS and email the transaction reference to us.">{{ old('bank_instructions', $settings['bank_instructions'] ?? '') }}</textarea>
                        @error('bank_instructions') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h5>Legacy Manual UPI (existing orders only)</h5>
            </div>

            <div class="card-body">
                <p class="text-muted">Manual UPI is no longer offered at checkout — UPI is paid through Razorpay. This UPI ID is still shown, with a QR code, to customers who placed a Manual UPI order earlier and haven't paid yet. Verify or reject their submitted references in Sales → Payments.</p>

                <div class="mb-3">
                    <label class="form-label" for="upi_id">UPI ID</label>
                    <input type="text" id="upi_id" name="upi_id" class="form-control @error('upi_id') is-invalid @enderror" value="{{ old('upi_id', $settings['upi_id'] ?? '') }}" placeholder="payment@upi">
                    @error('upi_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        <div class="text-end">
            <button type="submit" class="btn btn-primary">
                <i class="ph ph-floppy-disk me-1"></i>
                Save Payment Settings
            </button>
        </div>

    </form>

</main>

</x-admin-layout>
