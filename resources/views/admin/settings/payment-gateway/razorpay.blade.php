<x-admin-layout title="Razorpay Payment Gateway">

<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Payment Gateway'], ['label' => 'Razorpay']]" />
    <x-admin.page-header title="Payment Gateway — Razorpay" subtitle="Credentials, Test / Live Mode and connection status" />


    @include('admin.partials.alerts')

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" data-razorpay-errors>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $revision = (int) ($settings?->revision ?? 0);
        $connection = $settings?->connection_status;
    @endphp

    @if ($mode === 'live')
        <div class="alert alert-danger d-flex align-items-start gap-2" role="alert" data-live-warning>
            <i class="ph ph-warning-circle" style="font-size:1.4rem;" aria-hidden="true"></i>
            <div><strong>LIVE MODE.</strong> Customers are charged real money. Use Test Mode for any trial payment.</div>
        </div>
    @else
        <div class="alert alert-warning" role="status" data-test-warning>
            <strong>Test Mode.</strong> No real money moves. Orders paid in Test Mode are marked as test payments and can never be shipped or counted as sales.
            @if ($testRestricted)
                On this site, ordinary customers are not offered Razorpay until you switch to Live Mode; they see Cash on Delivery and Bank Transfer.
                {{ $testCustomerCount > 0 ? $testCustomerCount.' authorised test '.Str::plural('account', $testCustomerCount).' can still use it.' : 'No test accounts are authorised (RAZORPAY_TEST_CUSTOMERS in .env is empty).' }}
            @endif
        </div>
    @endif

    {{-- Status --}}
    <div class="card mb-4" data-razorpay-status>
        <div class="card-header"><h5>Status</h5></div>
        <div class="card-body">
            <div class="row">
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Razorpay at checkout</span>
                    @if ($enabled)
                        <span class="badge bg-success">ON</span>
                    @else
                        <span class="badge bg-secondary">OFF</span>
                    @endif
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Payment mode</span>
                    <span class="badge {{ $mode === 'live' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ strtoupper($mode) }}</span>
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Connection status</span>
                    @if ($connection === 'connected')
                        <span class="badge bg-success">Connected</span> <small class="text-muted">({{ ucfirst($settings->connection_mode) }})</small>
                    @elseif ($connection === 'failed')
                        <span class="badge bg-danger">Failed</span> <small class="text-muted">({{ ucfirst($settings->connection_mode) }})</small>
                    @else
                        <span class="badge bg-light text-dark">Not checked</span>
                    @endif
                    @if ($settings?->connection_message)
                        <small class="d-block text-muted mt-1">{{ $settings->connection_message }}</small>
                    @endif
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Last connection check</span>
                    {{ $settings?->last_checked_at?->inStoreTime()->format('d M Y, h:i A') ?? '—' }}
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Last updated by</span>
                    {{ $settings?->updatedBy?->name ?? '—' }}
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Last updated at</span>
                    {{ $settings?->updated_at?->inStoreTime()->format('d M Y, h:i A') ?? '—' }}
                </div>
                <div class="col-lg-6 mb-3">
                    <span class="text-muted d-block">Settings source</span>
                    @if ($source === 'database')
                        Saved on this page (the server's .env Razorpay values are no longer used).
                    @else
                        The server's <code>.env</code> file (nothing saved here yet). The first save copies those values here and keeps Razorpay {{ $enabled ? 'ON' : 'OFF' }}.
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- On/off and mode --}}
    <div class="card mb-4" data-razorpay-actions>
        <div class="card-header"><h5>Switch Razorpay on/off and change mode</h5></div>
        <div class="card-body">
            <p class="text-muted">Switching off removes "Pay Online" from checkout and stops new Razorpay payments. Payments customers have already started still settle (payment page, webhook). Cash on Delivery and Bank Transfer are not affected. Changing mode never changes saved credentials.</p>

            <div class="row g-3">
                <div class="col-lg-6">
                    @if ($enabled)
                        @adminroute('admin.settings.payment-gateway.razorpay.disable')<form method="POST" action="{{ route('admin.settings.payment-gateway.razorpay.disable') }}" data-confirm="Switch Razorpay OFF? Customers will no longer be able to pay online.">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <button type="submit" class="btn btn-outline-danger"><i class="ph ph-power" aria-hidden="true"></i> Disable Razorpay</button>
                        </form>@endadminroute
                    @else
                        @adminroute('admin.settings.payment-gateway.razorpay.enable')<form method="POST" action="{{ route('admin.settings.payment-gateway.razorpay.enable') }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            @if ($mode === 'live')
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="confirm_live" value="1" id="enable_confirm_live">
                                    <label class="form-check-label" for="enable_confirm_live">I understand customers will be charged real money.</label>
                                </div>
                                <label class="form-label" for="enable_current_password">Your admin password</label>
                                <input type="password" class="form-control mb-2" id="enable_current_password" name="current_password" autocomplete="current-password">
                            @endif
                            <button type="submit" class="btn btn-success" @disabled(! $status[$mode]['complete'])><i class="ph ph-power" aria-hidden="true"></i> Enable Razorpay ({{ ucfirst($mode) }} Mode)</button>
                            @unless ($status[$mode]['complete'])
                                <small class="d-block text-muted mt-1">Save the {{ ucfirst($mode) }} Key ID, Key Secret and Webhook Secret first.</small>
                            @endunless
                        </form>@endadminroute
                    @endif
                </div>

                <div class="col-lg-6">
                    @if ($mode === 'live')
                        @adminroute('admin.settings.payment-gateway.razorpay.mode')<form method="POST" action="{{ route('admin.settings.payment-gateway.razorpay.mode') }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <input type="hidden" name="mode" value="test">
                            <button type="submit" class="btn btn-outline-warning"><i class="ph ph-flask" aria-hidden="true"></i> Switch to Test Mode</button>
                        </form>@endadminroute
                    @else
                        @adminroute('admin.settings.payment-gateway.razorpay.mode')<form method="POST" action="{{ route('admin.settings.payment-gateway.razorpay.mode') }}" data-switch-live>
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <input type="hidden" name="mode" value="live">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="confirm_live" value="1" id="mode_confirm_live">
                                <label class="form-check-label" for="mode_confirm_live">I understand that in Live Mode customers are charged real money.</label>
                            </div>
                            <label class="form-label" for="mode_current_password">Your admin password</label>
                            <input type="password" class="form-control mb-2" id="mode_current_password" name="current_password" autocomplete="current-password">
                            <button type="submit" class="btn btn-danger" @disabled(! $status['live']['complete'])><i class="ph ph-lightning" aria-hidden="true"></i> Switch to Live Mode</button>
                            @unless ($status['live']['complete'])
                                <small class="d-block text-muted mt-1">Save the Live Key ID, Key Secret and Webhook Secret first.</small>
                            @endunless
                        </form>@endadminroute
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Credentials --}}
    @adminroute('admin.settings.payment-gateway.razorpay.update')<form method="POST" action="{{ route('admin.settings.payment-gateway.razorpay.update') }}" autocomplete="off" data-razorpay-credentials>
        @csrf
        @method('PUT')
        <input type="hidden" name="revision" value="{{ $revision }}">

        <div class="row">
            @foreach (['test' => 'Test credentials', 'live' => 'Live credentials'] as $credMode => $heading)
                <div class="col-lg-6">
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">{{ $heading }}</h5>
                            @if ($status[$credMode]['complete'])
                                <span class="badge bg-success">Complete</span>
                            @else
                                <span class="badge bg-light text-dark">Incomplete</span>
                            @endif
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label" for="{{ $credMode }}_key_id">{{ ucfirst($credMode) }} API Key ID</label>
                                <input type="text" class="form-control @error($credMode.'_key_id') is-invalid @enderror" id="{{ $credMode }}_key_id" name="{{ $credMode }}_key_id"
                                       placeholder="{{ $status[$credMode]['key_id'] ?: 'rzp_'.$credMode.'_…' }}" spellcheck="false" autocomplete="off" readonly data-no-autofill>
                                <small class="text-muted">Saved: {{ $status[$credMode]['key_id'] ?: 'none' }}. Must start with <code>rzp_{{ $credMode }}_</code>.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="{{ $credMode }}_key_secret">{{ ucfirst($credMode) }} API Key Secret</label>
                                <input type="password" class="form-control @error($credMode.'_key_secret') is-invalid @enderror" id="{{ $credMode }}_key_secret" name="{{ $credMode }}_key_secret"
                                       placeholder="{{ $status[$credMode]['key_secret_set'] ? '•••••••• saved — leave blank to keep' : 'Not set' }}" autocomplete="new-password" readonly data-no-autofill>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="{{ $credMode }}_webhook_secret">{{ ucfirst($credMode) }} Webhook Secret</label>
                                <input type="password" class="form-control @error($credMode.'_webhook_secret') is-invalid @enderror" id="{{ $credMode }}_webhook_secret" name="{{ $credMode }}_webhook_secret"
                                       placeholder="{{ $status[$credMode]['webhook_secret_set'] ? '•••••••• saved — leave blank to keep' : 'Not set' }}" autocomplete="new-password" readonly data-no-autofill>
                            </div>
                            <button type="submit" form="test-{{ $credMode }}" class="btn btn-outline-primary btn-sm" @disabled($status[$credMode]['key_id'] === '' || ! $status[$credMode]['key_secret_set'])>
                                <i class="ph ph-plugs-connected" aria-hidden="true"></i> Test {{ ucfirst($credMode) }} connection
                            </button>
                            <small class="d-block text-muted mt-1">Checks the saved credentials with a read-only request. No order or payment is created.</small>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <label class="form-label" for="credentials_current_password">Your admin password <span class="text-muted">(required only when changing Live credentials)</span></label>
                <input type="password" class="form-control mb-3" id="credentials_current_password" name="current_password" autocomplete="current-password" style="max-width:360px;">
                <button type="submit" class="btn btn-primary"><i class="ph ph-floppy-disk" aria-hidden="true"></i> Save configuration</button>
                <small class="d-block text-muted mt-2">Secrets are encrypted before they are stored and are never shown again. Leave a secret blank to keep the saved one; type a new value to replace it.</small>
            </div>
        </div>
    </form>@endadminroute

    @foreach (['test', 'live'] as $credMode)
        @adminroute('admin.settings.payment-gateway.razorpay.test')<form id="test-{{ $credMode }}" method="POST" action="{{ route('admin.settings.payment-gateway.razorpay.test') }}" class="d-none">
            @csrf
            <input type="hidden" name="mode" value="{{ $credMode }}">
        </form>@endadminroute
    @endforeach

    {{-- Webhook --}}
    <div class="card mb-4" data-razorpay-webhook>
        <div class="card-header"><h5>Webhook</h5></div>
        <div class="card-body">
            <label class="form-label" for="webhook_url">Webhook URL</label>
            <div class="input-group mb-3" style="max-width:640px;">
                <input type="text" class="form-control" id="webhook_url" value="{{ $webhookUrl }}" readonly>
                <button type="button" class="btn btn-outline-secondary" data-copy-target="webhook_url"><i class="ph ph-copy" aria-hidden="true"></i> Copy</button>
            </div>
            <span class="text-success small d-none" data-copy-status role="status">Webhook URL copied.</span>
            <ol class="mb-0 mt-2">
                <li>In the Razorpay Dashboard, switch to the mode you are configuring (Test or Live) and open <strong>Account &amp; Settings → Webhooks → Add New Webhook</strong>.</li>
                <li>Paste the Webhook URL above and enter a secret of your choice. Save the same secret here as that mode's Webhook Secret.</li>
                <li>Select the events <code>payment.captured</code>, <code>payment.failed</code> and <code>order.paid</code>, then save.</li>
                <li>Test and Live webhooks are separate in Razorpay: repeat for the other mode with its own secret.</li>
            </ol>
        </div>
    </div>

    {{-- Audit log --}}
    <div class="card mb-4" data-razorpay-audit>
        <div class="card-header"><h5>Recent changes</h5></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th></tr></thead>
                    <tbody>
                        @forelse ($audits as $audit)
                            <tr>
                                <td class="text-nowrap">{{ $audit->created_at?->inStoreTime()->format('d M Y, h:i A') }}</td>
                                <td>{{ $audit->user?->name ?? '—' }}</td>
                                <td>{{ str_replace('_', ' ', $audit->action) }}</td>
                                <td><small>
                                    @foreach ((array) $audit->details as $key => $value)
                                        {{ str_replace('_', ' ', $key) }}: {{ is_scalar($value) ? $value : json_encode($value) }}@if (! $loop->last); @endif
                                    @endforeach
                                </small></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center py-3">No changes recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<script>
    (function () {
        document.querySelectorAll('[data-copy-target]').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.getElementById(button.getAttribute('data-copy-target'));
                var status = document.querySelector('[data-copy-status]');
                var done = function () { if (status) { status.classList.remove('d-none'); } };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(input.value).then(done, function () { input.select(); });
                } else {
                    input.select();
                    try { document.execCommand('copy'); done(); } catch (e) { /* the text stays selected */ }
                }
            });
        });
    })();
</script>

</x-admin-layout>
