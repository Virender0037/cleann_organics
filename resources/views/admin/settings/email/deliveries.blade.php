<x-admin-layout title="Email history">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Email', 'url' => route('admin.settings.email.index')], ['label' => 'Notifications', 'url' => route('admin.settings.email.notifications.index')], ['label' => 'History']]" />
    <x-admin.page-header title="Sending history" subtitle="“Accepted by the mail server” is as far as the shop can see. It does not prove that a message reached the inbox." />
    @include('admin.partials.alerts')

    <x-admin.table-card title="Notifications">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.settings.email.deliveries.index') }}">
                <div class="col-md-4"><select name="type" class="form-select" aria-label="Notification"><option value="">All notifications</option>@foreach ($types as $type => $item)<option value="{{ $type }}" @selected(request('type') === $type)>{{ $item['label'] }}</option>@endforeach</select></div>
                <div class="col-md-3"><select name="status" class="form-select" aria-label="Status"><option value="">Any status</option>@foreach (\App\Models\EmailDelivery::LABELS as $status => $label)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $label }}</option>@endforeach</select></div>
            </x-admin.filter-toolbar>
        </x-slot:toolbar>
        <x-slot:head><th>Recorded</th><th>Notification</th><th>To</th><th>Status</th><th>Attempts</th><th><span class="visually-hidden">Actions</span></th></x-slot:head>
        @forelse ($deliveries as $delivery)
            <tr>
                <td>{{ $delivery->created_at->inStoreTime()->format('d M Y, g:i A') }}</td>
                <td>{{ $types[$delivery->type]['label'] ?? $delivery->type }}</td>
                <td>{{ $delivery->maskedRecipient() }}</td>
                <td><x-admin.status-badge :status="$delivery->status" :label="\App\Models\EmailDelivery::LABELS[$delivery->status] ?? $delivery->status" :map="['accepted' => 'success', 'queued' => 'secondary', 'sending' => 'info', 'retrying' => 'warning']" />@if ($delivery->last_error)<small class="d-block text-muted">{{ $delivery->last_error }}</small>@endif</td>
                <td>{{ $delivery->attempts }}</td>
                <td>@if ($delivery->status === 'failed')@adminroute('admin.settings.email.deliveries.retry')<form method="POST" action="{{ route('admin.settings.email.deliveries.retry', $delivery) }}">@csrf<button type="submit" class="btn btn-sm btn-light-secondary">Send again</button></form>@endadminroute @endif</td>
            </tr>
        @empty
            <tr><td colspan="6"><x-admin.empty-state>Nothing has been sent yet.</x-admin.empty-state></td></tr>
        @endforelse
        <x-slot:pagination>{{ $deliveries->links() }}</x-slot:pagination>
    </x-admin.table-card>
</main>
</x-admin-layout>
