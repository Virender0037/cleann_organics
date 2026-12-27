<x-admin-layout title="Email notifications">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Email', 'url' => route('admin.settings.email.index')], ['label' => 'Notifications']]" />
    <x-admin.page-header title="Email notifications" subtitle="Everything here is optional and off until you switch it on. Password resets are always sent.">
        <x-slot:actions>@adminroute('admin.settings.email.deliveries.index')<a href="{{ route('admin.settings.email.deliveries.index') }}" class="btn btn-light-secondary">Sending history{{ $failed ? ' ('.$failed.' failed)' : '' }}</a>@endadminroute</x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')
    @if ($problem)<div class="alert alert-warning" role="alert">{{ $problem }}</div>@endif

    <x-admin.form-card title="Admin recipients" :action="route('admin.settings.email.notifications.recipients')" method="PUT">
        <div class="mb-3">
            <label for="recipients" class="form-label">Who receives the admin notifications</label>
            <input id="recipients" name="recipients" class="form-control @error('recipients') is-invalid @enderror" value="{{ old('recipients', $recipients) }}" maxlength="1000" aria-describedby="recipients-help">
            @error('recipients') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            <small id="recipients-help" class="text-muted">Up to ten addresses, separated by commas.</small>
        </div>
        <x-slot:actions><button type="submit" class="btn btn-primary">Save recipients</button></x-slot:actions>
    </x-admin.form-card>

    @foreach (['customer' => 'To customers', 'admin' => 'To admins'] as $audience => $heading)
        <x-admin.table-card :title="$heading">
            <x-slot:head><th>Notification</th><th>Subject</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></x-slot:head>
            @foreach (array_filter($types, fn ($item) => $item['audience'] === $audience) as $type => $item)
                @php($on = $templates->enabled($type))
                @php($text = $templates->text($type))
                <tr>
                    <td><strong>{{ $item['label'] }}</strong>@if ($text['customised']) <small class="text-muted">Own wording</small>@endif</td>
                    <td>{{ $text['subject'] }}</td>
                    <td><x-admin.status-badge :status="$on ? 'active' : 'inactive'" :label="$on ? 'On' : 'Off'" /></td>
                    <td class="text-end text-nowrap">
                        @adminroute('admin.settings.email.notifications.switch')
                            <form method="POST" action="{{ route('admin.settings.email.notifications.switch', $type) }}" class="d-inline">@csrf<input type="hidden" name="enabled" value="{{ $on ? 0 : 1 }}"><button type="submit" class="btn btn-sm btn-light-secondary">{{ $on ? 'Switch off' : 'Switch on' }}<span class="visually-hidden">: {{ $item['label'] }}</span></button></form>
                        @endadminroute
                        <a href="{{ route('admin.settings.email.notifications.edit', $type) }}" class="btn btn-sm btn-light-secondary">Wording<span class="visually-hidden"> of {{ $item['label'] }}</span></a>
                    </td>
                </tr>
            @endforeach
        </x-admin.table-card>
    @endforeach
</main>
</x-admin-layout>
