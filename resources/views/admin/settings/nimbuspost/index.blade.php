@php($from = ['admin' => 'Saved here', 'environment' => 'From the server\'s .env file', null => 'Missing'])
<x-admin-layout title="NimbusPost">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'NimbusPost']]" />
    <x-admin.page-header title="NimbusPost" subtitle="Courier booking, tracking and delivery checks" />
    @include('admin.partials.alerts')
    @error('revision') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror

    <section class="card"><div class="card-body">
        <h2 class="h5">Status</h2>
        <dl class="ap-facts">
            <div><dt>New bookings</dt><dd>@if (! $enabled)<x-admin.status-badge status="inactive" label="Off" />@elseif ($configured)<x-admin.status-badge status="active" label="On" />@else<x-admin.status-badge status="pending" label="On, not complete" />@endif</dd></div>
            <div><dt>Last connection test</dt><dd>@if ($settings?->checked_at)<x-admin.status-badge :status="$settings->check_status" :map="['connected' => 'success']" /> {{ $settings->checked_at->inStoreTime()->format('d M Y, g:i A') }}<small>{{ $settings->check_message }}</small>@else Never tested @endif</dd></div>
            <div><dt>API key</dt><dd>{{ $maskedKey ?: 'None' }}<small>{{ $from[$sources['api_key']] }}</small></dd></div>
            <div><dt>API secret</dt><dd>{{ $secretSaved ? 'Saved' : 'None' }}<small>{{ $from[$sources['api_secret']] }}</small></dd></div>
            <div><dt>Pickup warehouse</dt><dd>{{ $warehouseId ?: 'None' }}<small>{{ $from[$sources['warehouse_id']] }}</small></dd></div>
            <div><dt>Pickup PIN code</dt><dd>{{ $pincode ?: 'None' }}<small>{{ $from[$sources['pickup_pincode']] }}</small></dd></div>
        </dl>
        <p class="ap-note">Switching off stops new bookings and the PIN code check. Shipments that exist can still be tracked and cancelled.</p>
        <div class="d-flex flex-wrap gap-2 align-items-end">
            @adminroute('admin.settings.nimbuspost.check')
                <form method="POST" action="{{ route('admin.settings.nimbuspost.check') }}">@csrf<button type="submit" class="btn btn-light-secondary" @disabled(! $maskedKey || ! $secretSaved)>Test connection and load warehouses</button></form>
            @endadminroute
            @adminroute('admin.settings.nimbuspost.serviceability')
                <form method="POST" action="{{ route('admin.settings.nimbuspost.serviceability') }}" class="d-flex gap-2 align-items-end">@csrf
                    <div><label for="pincode" class="form-label">Check a delivery PIN code</label><input id="pincode" name="pincode" class="form-control" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div>
                    <button type="submit" class="btn btn-light-secondary" @disabled(! $enabled || ! $configured)>Check</button>
                </form>
            @endadminroute
        </div>
        <p class="ap-note">Both only read from NimbusPost. They book nothing and cost nothing.</p>
    </div></section>

    <x-admin.form-card title="Settings" :action="route('admin.settings.nimbuspost.update')" method="PUT">
        <input type="hidden" name="revision" value="{{ (int) $settings?->revision }}">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="api_key" class="form-label">API key</label>
                <input id="api_key" readonly data-no-autofill type="text" name="api_key" class="form-control @error('api_key') is-invalid @enderror" placeholder="{{ $maskedKey ? $maskedKey.' (leave blank to keep)' : 'npk_…' }}" maxlength="255" autocomplete="off" spellcheck="false">
                @error('api_key') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6 mb-3">
                <label for="api_secret" class="form-label">API secret</label>
                <input id="api_secret" readonly data-no-autofill type="password" name="api_secret" class="form-control @error('api_secret') is-invalid @enderror" placeholder="{{ $secretSaved ? 'Saved (leave blank to keep)' : '' }}" maxlength="255" autocomplete="new-password" aria-describedby="api_secret-help">
                @error('api_secret') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                <small class="text-muted" id="api_secret-help">Stored encrypted and never shown again.</small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="warehouse_id" class="form-label">Pickup warehouse</label>
                @if ($warehouses)
                    <select id="warehouse_id" name="warehouse_id" class="form-select">
                        <option value="">Choose a warehouse</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse['id'] }}" @selected(old('warehouse_id', $warehouseId) === $warehouse['id'])>{{ $warehouse['name'] ?: $warehouse['id'] }}{{ $warehouse['address'] ? ' · '.$warehouse['address'] : '' }}</option>
                        @endforeach
                        @if ($warehouseId && ! in_array($warehouseId, array_column($warehouses, 'id'), true))<option value="{{ $warehouseId }}" selected>{{ $warehouseId }} (not in this account)</option>@endif
                    </select>
                @else
                    <input id="warehouse_id" name="warehouse_id" class="form-control" value="{{ old('warehouse_id', $settings?->option('warehouse_id')) }}" maxlength="100" aria-describedby="warehouse-help">
                    <small class="text-muted" id="warehouse-help">Save the key and secret, then test the connection to choose from a list.</small>
                @endif
            </div>
            <div class="col-md-6 mb-3">
                <label for="pickup_pincode" class="form-label">Pickup PIN code</label>
                <input id="pickup_pincode" type="text" name="pickup_pincode" class="form-control @error('pickup_pincode') is-invalid @enderror" value="{{ old('pickup_pincode', $settings?->option('pickup_pincode')) }}" inputmode="numeric" maxlength="6" aria-describedby="pickup_pincode-help">
                @error('pickup_pincode') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                <small class="text-muted" id="pickup_pincode-help">Leave blank to use the chosen warehouse's own PIN code.</small>
            </div>
        </div>
        <div class="form-check mb-3">
            <input type="checkbox" class="form-check-input" id="auto_pickup" name="auto_pickup" value="1" @checked(old('auto_pickup', $autoPickup))>
            <label class="form-check-label" for="auto_pickup">Ask for a courier pickup as soon as a shipment is booked</label>
        </div>
        @include('admin.administration.users._confirm', ['id' => 'settings'])
        <x-slot:actions><button type="submit" class="btn btn-primary">Save settings</button></x-slot:actions>
    </x-admin.form-card>

    @adminroute('admin.settings.nimbuspost.switch')
    <x-admin.form-card :title="$enabled ? 'Switch off' : 'Switch on'" :action="route('admin.settings.nimbuspost.switch')">
        <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
        <input type="hidden" name="revision" value="{{ (int) $settings?->revision }}">
        @include('admin.administration.users._confirm', ['id' => 'switch'])
        <x-slot:actions><button type="submit" class="btn {{ $enabled ? 'btn-danger' : 'btn-primary' }}">{{ $enabled ? 'Switch off' : 'Switch on' }}</button></x-slot:actions>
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
