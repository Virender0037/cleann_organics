<x-admin-layout title="Google Sign-In">

<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Authentication'], ['label' => 'Google Sign-In']]" />
    <x-admin.page-header title="Authentication — Google Sign-In" subtitle="Lets customers sign in with their Google account. Never used for the admin panel." />


    @include('admin.partials.alerts')

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $revision = (int) ($settings?->revision ?? 0);
        $verification = $settings?->verification_status;
        $date = fn ($value) => $value?->inStoreTime()->format('d M Y, h:i A') ?? '—';
    @endphp

    {{-- Status --}}
    <div class="card mb-4" data-google-status>
        <div class="card-header"><h5>Status</h5></div>
        <div class="card-body">
            <div class="row">
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Google Sign-In</span>
                    @if (! $enabled)
                        <span class="badge bg-secondary">OFF</span>
                    @elseif ($openToEveryone)
                        <span class="badge bg-success">ON</span> <small class="text-muted">for all customers</small>
                    @else
                        <span class="badge bg-warning text-dark">ON</span> <small class="text-muted">testers only</small>
                    @endif
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">New registration with Google</span>
                    <span class="badge {{ $allowRegistration ? 'bg-success' : 'bg-secondary' }}">{{ $allowRegistration ? 'ALLOWED' : 'NOT ALLOWED' }}</span>
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Last updated by</span>
                    {{ $settings?->updatedBy?->name ?? '—' }}
                </div>
                <div class="col-sm-6 col-lg-3 mb-3">
                    <span class="text-muted d-block">Last updated at</span>
                    {{ $date($settings?->updated_at) }}
                </div>
            </div>

            <h6 class="mt-2">Configuration checks</h6>
            <ul class="list-group mb-3" data-google-checks>
                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                    <span>Client ID and Client Secret saved</span>
                    <span class="badge {{ $hasCredentials ? 'bg-success' : 'bg-light text-dark' }}">{{ $hasCredentials ? 'Yes' : 'Missing' }}</span>
                </li>
                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                    <span>Client ID format</span>
                    <span class="badge {{ $clientIdValid ? 'bg-success' : 'bg-light text-dark' }}">{{ $clientIdValid ? 'Valid' : ($maskedClientId === '' ? 'Missing' : 'Not valid') }}</span>
                </li>
                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                    <span>Callback URL fits this site
                        @if ($callbackProblem) <small class="d-block text-danger">{{ $callbackProblem }}</small> @endif
                        <small class="d-block text-muted">Only a real sign-in shows whether the same URL is registered in Google Cloud.</small>
                    </span>
                    <span><span class="badge {{ $callbackProblem ? 'bg-danger' : 'bg-success' }}">{{ $callbackProblem ? 'Check' : 'Yes' }}</span></span>
                </li>
                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                    <span>Real Google sign-in
                        @if ($settings?->verification_message) <small class="d-block text-muted">{{ $settings->verification_message }}</small> @endif
                        <small class="d-block text-muted">Last verification: {{ $date($settings?->last_verified_at) }}</small>
                    </span>
                    <span>
                        @if ($verification === 'verified')
                            <span class="badge bg-success">Verified</span>
                        @elseif ($verification === 'failed')
                            <span class="badge bg-danger">Failed</span>
                        @else
                            <span class="badge bg-light text-dark">Not verified yet</span>
                        @endif
                    </span>
                </li>
            </ul>

            @adminroute('admin.settings.authentication.google.verify')<form method="POST" action="{{ route('admin.settings.authentication.google.verify') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary" @disabled(! $hasCredentials || ! $settings)><i class="ph ph-plugs-connected me-1" aria-hidden="true"></i> Verify configuration</button>
                <small class="d-block text-muted mt-1">Opens Google so you can sign in once with any Google account. No customer account is created and nobody is signed in to the shop. If Google itself shows an error (for example "redirect_uri_mismatch" or "invalid_client"), you will not return here: fix it in Google Cloud and try again.</small>
            </form>@endadminroute

            <p class="text-muted mt-3 mb-0" style="text-transform:none;letter-spacing:normal;"><small>Settings source:
                @if ($source === 'database')
                    this page (the server's GOOGLE_* credentials in .env are not used).
                @else
                    the server's <code>.env</code> file (nothing saved here yet). The first save takes those values over.
                @endif
            </small></p>
        </div>
    </div>

    {{-- Switches --}}
    <div class="card mb-4" data-google-actions>
        <div class="card-header"><h5>Switches</h5></div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-lg-4">
                    <h6>Google Sign-In</h6>
                    @if ($enabled)
                        <p class="text-muted" style="text-transform:none;letter-spacing:normal;">Switching off hides the button everywhere and refuses Google sign-ins at once. Customers stay signed in.
                            @if ($googleOnlyCustomers > 0) <strong>{{ $googleOnlyCustomers }}</strong> {{ Str::plural('customer', $googleOnlyCustomers) }} registered with Google and {{ $googleOnlyCustomers === 1 ? 'has' : 'have' }} no password: they would need the "Forget Password" email to sign in. To stop only new Google accounts, use "Disable new registration" instead. @endif
                            @if ($googleOnlyCustomers > 0 && $mailProblem) <strong class="d-block text-danger mt-1">That email does not work on this server now: {{ $mailProblem }} They would be locked out.</strong> @endif
                        </p>
                        @adminroute('admin.settings.authentication.google.disable')<form method="POST" action="{{ route('admin.settings.authentication.google.disable') }}" data-confirm="Switch Google Sign-In OFF?">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            @if ($googleOnlyCustomers > 0)
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" value="1" id="disable_confirm_lockout" name="confirm_lockout" required>
                                    <label class="form-check-label" for="disable_confirm_lockout">I understand that {{ $googleOnlyCustomers }} {{ Str::plural('customer', $googleOnlyCustomers) }} without a password will need a password-reset email to sign in.</label>
                                </div>
                            @endif
                            <button type="submit" class="btn btn-outline-danger"><i class="ph ph-power me-1" aria-hidden="true"></i> Disable Google Sign-In</button>
                        </form>@endadminroute
                    @else
                        <p class="text-muted" style="text-transform:none;letter-spacing:normal;">The button is hidden and Google sign-ins are refused.</p>
                        @adminroute('admin.settings.authentication.google.enable')<form method="POST" action="{{ route('admin.settings.authentication.google.enable') }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <label class="form-label" for="enable_current_password">Your admin password</label>
                            <input type="password" class="form-control mb-2" id="enable_current_password" name="current_password" autocomplete="current-password" required>
                            <button type="submit" class="btn btn-success" @disabled(! $hasCredentials)><i class="ph ph-power me-1" aria-hidden="true"></i> Enable Google Sign-In</button>
                            @unless ($hasCredentials) <small class="d-block text-muted mt-1">Save the Client ID and Client Secret first.</small> @endunless
                        </form>@endadminroute
                    @endif
                </div>

                <div class="col-lg-4">
                    <h6>Who can use it</h6>
                    @if ($openToEveryone)
                        <p class="text-muted" style="text-transform:none;letter-spacing:normal;">All customers see the button.</p>
                        @adminroute('admin.settings.authentication.google.access')<form method="POST" action="{{ route('admin.settings.authentication.google.access') }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <input type="hidden" name="mode" value="testers">
                            @if ($googleOnlyCustomers > 0)
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" value="1" id="testers_confirm_lockout" name="confirm_lockout" required>
                                    <label class="form-check-label" for="testers_confirm_lockout">I understand that {{ $googleOnlyCustomers }} {{ Str::plural('customer', $googleOnlyCustomers) }} without a password will need a password-reset email to sign in.</label>
                                </div>
                            @endif
                            <button type="submit" class="btn btn-outline-warning"><i class="ph ph-flask me-1" aria-hidden="true"></i> Limit to testers</button>
                        </form>@endadminroute
                    @else
                        <p class="text-muted" style="text-transform:none;letter-spacing:normal;">Testers only: the button shows only in browsers that opened the test link below, and only the listed Google addresses can finish.</p>
                        @adminroute('admin.settings.authentication.google.access')<form method="POST" action="{{ route('admin.settings.authentication.google.access') }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <input type="hidden" name="mode" value="everyone">
                            <label class="form-label" for="access_current_password">Your admin password</label>
                            <input type="password" class="form-control mb-2" id="access_current_password" name="current_password" autocomplete="current-password" required>
                            <button type="submit" class="btn btn-danger" @disabled($verification !== 'verified')><i class="ph ph-users me-1" aria-hidden="true"></i> Open to all customers</button>
                            @if ($verification !== 'verified') <small class="d-block text-muted mt-1">Verify the configuration first.</small> @endif
                        </form>@endadminroute
                    @endif
                </div>

                <div class="col-lg-4">
                    <h6>New registration</h6>
                    <p class="text-muted" style="text-transform:none;letter-spacing:normal;">{{ $allowRegistration ? 'People without an account can create one with Google.' : 'Only customers who are already registered can use Google.' }}</p>
                    @adminroute('admin.settings.authentication.google.registration')<form method="POST" action="{{ route('admin.settings.authentication.google.registration') }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <input type="hidden" name="allow" value="{{ $allowRegistration ? 0 : 1 }}">
                        <button type="submit" class="btn {{ $allowRegistration ? 'btn-outline-danger' : 'btn-success' }}">{{ $allowRegistration ? 'Disable' : 'Enable' }} new registration</button>
                    </form>@endadminroute
                </div>
            </div>
        </div>
    </div>

    {{-- Credentials --}}
    @adminroute('admin.settings.authentication.google.update')<form method="POST" action="{{ route('admin.settings.authentication.google.update') }}" autocomplete="off" data-google-credentials>
        @csrf
        @method('PUT')
        <input type="hidden" name="revision" value="{{ $revision }}">

        <div class="card mb-4">
            <div class="card-header"><h5>Configuration</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-6 mb-3">
                        <label class="form-label" for="client_id">Google Client ID</label>
                        <input type="text" class="form-control @error('client_id') is-invalid @enderror" id="client_id" readonly data-no-autofill name="client_id" maxlength="255" spellcheck="false" autocomplete="off"
                               placeholder="{{ $maskedClientId ?: '1234567890-abc123.apps.googleusercontent.com' }}">
                        <small class="text-muted text-break">Saved: {{ $maskedClientId ?: 'none' }}. Leave blank to keep it.</small>
                    </div>
                    <div class="col-lg-6 mb-3">
                        <label class="form-label" for="client_secret">Google Client Secret</label>
                        <input type="password" class="form-control @error('client_secret') is-invalid @enderror" id="client_secret" readonly data-no-autofill name="client_secret" maxlength="255" autocomplete="new-password"
                               placeholder="{{ $secretSet ? '•••••••• saved — leave blank to keep' : 'Not set' }}">
                        <small class="text-muted">Encrypted before it is stored, and never shown again.</small>
                    </div>
                    <div class="col-12 mb-3">
                        <label class="form-label" for="callback_url">Callback URL (Authorised redirect URI)</label>
                        <div class="input-group" style="max-width:640px;">
                            <input type="text" class="form-control" id="callback_url" value="{{ $callbackUrl }}" readonly>
                            <button type="button" class="btn btn-outline-secondary" data-copy-target="callback_url"><i class="ph ph-copy me-1" aria-hidden="true"></i> Copy</button>
                        </div>
                        <small class="text-muted">Must be registered in Google Cloud exactly as shown. <span class="text-success" data-copy-status="callback_url" role="status"></span></small>
                    </div>
                    <div class="col-12 mb-3">
                        <label class="form-label" for="tester_emails">Testers' Google addresses <span class="text-muted">(one per line)</span></label>
                        <textarea class="form-control @error('tester_emails') is-invalid @enderror" id="tester_emails" name="tester_emails" rows="3" maxlength="5000" spellcheck="false">{{ old('tester_emails', implode("\n", $testerEmails)) }}</textarea>
                    </div>
                    @unless ($openToEveryone)
                        <div class="col-12 mb-3">
                            <label class="form-label" for="test_access_url">Test link <span class="text-muted">(valid for 7 days)</span></label>
                            <div class="input-group" style="max-width:640px;">
                                <input type="text" class="form-control" id="test_access_url" value="{{ $testAccessUrl }}" readonly>
                                <button type="button" class="btn btn-outline-secondary" data-copy-target="test_access_url"><i class="ph ph-copy me-1" aria-hidden="true"></i> Copy</button>
                            </div>
                            <small class="text-muted">Open it in the browser or phone you test with: the Google button then appears there. Open it again after signing out. <span class="text-success" data-copy-status="test_access_url" role="status"></span></small>
                        </div>
                    @endunless
                    <div class="col-12">
                        <label class="form-label" for="credentials_current_password">Your admin password <span class="text-muted">(required only when changing the Client ID or Secret)</span></label>
                        <input type="password" class="form-control mb-3" id="credentials_current_password" name="current_password" autocomplete="current-password" style="max-width:360px;">
                        <button type="submit" class="btn btn-primary"><i class="ph ph-floppy-disk me-1" aria-hidden="true"></i> Save configuration</button>
                        <small class="d-block text-muted mt-2">Changing the credentials clears the verification and limits Google Sign-In to testers until you verify again.</small>
                    </div>
                </div>
            </div>
        </div>
    </form>@endadminroute

    {{-- Audit log --}}
    <div class="card mb-4" data-google-audit>
        <div class="card-header"><h5>Recent changes</h5></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th></tr></thead>
                    <tbody>
                        @forelse ($audits as $audit)
                            <tr>
                                <td class="text-nowrap">{{ $date($audit->created_at) }}</td>
                                <td>{{ $audit->user?->name ?? '—' }}</td>
                                <td>{{ str_replace('_', ' ', $audit->action) }}</td>
                                <td><small>{{ collect((array) $audit->details)->map(fn ($value, $key) => str_replace('_', ' ', $key).': '.$value)->implode('; ') }}</small></td>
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
                var id = button.getAttribute('data-copy-target');
                var input = document.getElementById(id);
                var done = function () { document.querySelector('[data-copy-status="' + id + '"]').textContent = 'Copied.'; };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(input.value).then(done, function () { input.select(); });
                } else {
                    input.select();
                    try { if (document.execCommand('copy')) { done(); } } catch (e) { /* the text stays selected */ }
                }
            });
        });
    })();
</script>

</x-admin-layout>
