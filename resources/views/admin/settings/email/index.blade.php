<x-admin-layout title="Email">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Email']]" />
    <x-admin.page-header title="Email" subtitle="The mail server this shop sends with">
        <x-slot:actions>@adminroute('admin.settings.email.notifications.index')<a href="{{ route('admin.settings.email.notifications.index') }}" class="btn btn-light-secondary">Notifications</a>@endadminroute</x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')
    @error('revision') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror

    <section class="card"><div class="card-body">
        <h2 class="h5">Status</h2>
        <dl class="ap-facts">
            <div><dt>Sending with</dt><dd>@if ($source === 'admin')<x-admin.status-badge status="active" label="These settings" />@elseif ($source === 'off')<x-admin.status-badge status="inactive" label="Off" />@else<x-admin.status-badge status="pending" label="The server's .env file" />@endif</dd></div>
            <div><dt>Last connection test</dt><dd>@if ($settings?->checked_at)<x-admin.status-badge :status="$settings->check_status" :map="['connected' => 'success']" /> {{ $settings->checked_at->inStoreTime()->format('d M Y, g:i A') }}<small>{{ $settings->check_message }}</small>@else Never tested @endif</dd></div>
        </dl>
        @if ($problem)<div class="alert alert-warning" role="alert">{{ $problem }}</div>@endif
        <div class="d-flex flex-wrap gap-2">
            @adminroute('admin.settings.email.check')
                <form method="POST" action="{{ route('admin.settings.email.check') }}">@csrf<button type="submit" class="btn btn-light-secondary" @disabled(! $passwordSaved)>Test connection</button></form>
            @endadminroute
            @adminroute('admin.settings.email.test')
                <form method="POST" action="{{ route('admin.settings.email.test') }}">@csrf<button type="submit" class="btn btn-light-secondary" @disabled((bool) $problem)>Send a test to {{ auth()->user()->email }}</button></form>
            @endadminroute
        </div>
        <p class="ap-note">Testing the connection signs in and disconnects; it sends nothing.</p>
    </div></section>

    <x-admin.form-card title="Mail server" :action="route('admin.settings.email.update')" method="PUT">
        <input type="hidden" name="revision" value="{{ (int) $settings?->revision }}">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="host" class="form-label">SMTP server</label>
                <input id="host" type="text" name="host" class="form-control @error('host') is-invalid @enderror" value="{{ old('host', $settings?->option('host')) }}" maxlength="253" placeholder="smtp.hostinger.com" autocomplete="off" spellcheck="false" required>
                @error('host') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6 mb-3">
                <label for="port" class="form-label">Port</label>
                <select id="port" name="port" class="form-select @error('port') is-invalid @enderror">
                    @foreach ([465 => '465 (SSL)', 587 => '587 (TLS)', 2525 => '2525 (TLS)'] as $port => $label)<option value="{{ $port }}" @selected((int) old('port', $settings?->option('port') ?? 465) === $port)>{{ $label }}</option>@endforeach
                </select>
                @error('port') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6 mb-3">
                <label for="username" class="form-label">User name</label>
                <input id="username" readonly data-no-autofill type="text" name="username" class="form-control @error('username') is-invalid @enderror" value="{{ old('username', $settings?->option('username')) }}" maxlength="255" autocomplete="off" spellcheck="false" required aria-describedby="username-help">
                @error('username') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                <small class="text-muted" id="username-help">Usually the full mailbox address.</small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="password" class="form-label">Password</label>
                <input id="password" readonly data-no-autofill type="password" name="password" class="form-control @error('password') is-invalid @enderror" placeholder="{{ $passwordSaved ? 'Saved (leave blank to keep)' : '' }}" maxlength="255" autocomplete="new-password" aria-describedby="password-help">
                @error('password') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                <small class="text-muted" id="password-help">Stored encrypted and never shown again.</small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="from_name" class="form-label">Sender name</label>
                <input id="from_name" type="text" name="from_name" class="form-control @error('from_name') is-invalid @enderror" value="{{ old('from_name', $settings?->option('from_name') ?? 'Cleann Organics') }}" maxlength="100" required>
                @error('from_name') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6 mb-3">
                <label for="from_address" class="form-label">Sender email</label>
                <input id="from_address" type="email" name="from_address" class="form-control @error('from_address') is-invalid @enderror" value="{{ old('from_address', $settings?->option('from_address')) }}" maxlength="255" required aria-describedby="from_address-help">
                @error('from_address') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                <small class="text-muted" id="from_address-help">Most mail servers accept only the mailbox you sign in with.</small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="reply_to" class="form-label">Reply-to email</label>
                <input id="reply_to" type="email" name="reply_to" class="form-control @error('reply_to') is-invalid @enderror" value="{{ old('reply_to', $settings?->option('reply_to')) }}" maxlength="255" aria-describedby="reply_to-help">
                @error('reply_to') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                <small class="text-muted" id="reply_to-help">Optional. Where customers' replies go.</small>
            </div>
        </div>
        @include('admin.administration.users._confirm', ['id' => 'settings'])
        <x-slot:actions><button type="submit" class="btn btn-primary">Save settings</button></x-slot:actions>
    </x-admin.form-card>

    @adminroute('admin.settings.email.switch')
    <x-admin.form-card :title="$source !== 'off' ? 'Switch off' : 'Switch on'" :action="route('admin.settings.email.switch')">
        <input type="hidden" name="enabled" value="{{ $source !== 'off' ? 0 : 1 }}">
        <input type="hidden" name="revision" value="{{ (int) $settings?->revision }}">
        @if ($source !== 'off' && $relying > 0)
            <div class="alert alert-warning" role="alert">{{ $relying }} {{ $relying === 1 ? 'customer signs' : 'customers sign' }} in with Google and has no password. If Google Sign-In stops working, a password-reset email is the only way back in.</div>
            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input @error('confirm_lockout') is-invalid @enderror" id="confirm_lockout" name="confirm_lockout" value="1">
                <label class="form-check-label" for="confirm_lockout">I understand that these customers could be locked out.</label>
                @error('confirm_lockout') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            </div>
        @endif
        @include('admin.administration.users._confirm', ['id' => 'switch'])
        <x-slot:actions><button type="submit" class="btn {{ $source !== 'off' ? 'btn-danger' : 'btn-primary' }}">{{ $source !== 'off' ? 'Switch off' : 'Switch on' }}</button></x-slot:actions>
    </x-admin.form-card>
    @endadminroute
    <x-admin.table-card title="History">
        <x-slot:head><th>When</th><th>Who</th><th>What</th><th>Details</th></x-slot:head>
        @forelse ($history as $entry)
            <tr>
                <td>{{ $entry->created_at->inStoreTime()->format('d M Y, g:i A') }}</td>
                <td>{{ $entry->admin_name ?? 'System' }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', $entry->action)) }}</td>
                <td>{{ collect($entry->details ?? [])->flatten()->map(fn ($value) => str_replace('_', ' ', $value))->implode(', ') ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="4"><x-admin.empty-state>Nothing has been changed yet.</x-admin.empty-state></td></tr>
        @endforelse
    </x-admin.table-card>
</main>
</x-admin-layout>
