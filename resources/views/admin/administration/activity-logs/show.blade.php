<x-admin-layout title="Activity entry">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Activity logs', 'url' => route('admin.administration.activity-logs.index')], ['label' => 'Entry '.$log->id]]" />
    <x-admin.page-header title="{{ $log->actionLabel() }}" subtitle="{{ $log->created_at->inStoreTime()->format('d M Y, g:i:s A') }}" />

    <section class="card"><div class="card-body">
        <dl class="mb-0">
            <dt>Who</dt><dd>{{ $log->actor_name }}{{ $log->actor_role ? ' ('.$log->actor_role.')' : '' }}</dd>
            <dt>Record</dt><dd>{{ $log->subject_label ?? 'None' }}{{ $log->subject_type ? ' · '.$log->subject_type.' #'.$log->subject_id : '' }}</dd>
            <dt>Result</dt><dd><x-admin.status-badge :status="$log->outcome" :map="['success' => 'success', 'denied' => 'danger']" /></dd>
            @if ($log->note)<dt>Note</dt><dd>{{ $log->note }}</dd>@endif
            <dt>IP address</dt><dd>{{ $log->ip_address ?? 'Not recorded' }}</dd>
            <dt>Correlation ID</dt><dd><code>{{ $log->correlation_id }}</code></dd>
        </dl>
    </div></section>

    @if ($log->old_values || $log->new_values)
        <x-admin.table-card title="Values">
            <x-slot:head><th>Field</th><th>Before</th><th>After</th></x-slot:head>
            @foreach (array_unique(array_merge(array_keys($log->old_values ?? []), array_keys($log->new_values ?? []))) as $field)
                <tr>
                    <th scope="row" class="fw-normal">{{ $field }}</th>
                    @foreach ([$log->old_values, $log->new_values] as $side)
                        @php($value = $side[$field] ?? null)
                        <td class="text-break">{{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : ($value === null ? '—' : (is_bool($value) ? ($value ? 'yes' : 'no') : $value)) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </x-admin.table-card>
    @endif

    @if ($related->isNotEmpty())
        <section class="card"><div class="card-body"><h2 class="h5">Done in the same request</h2>@include('admin.administration.activity-logs._table', ['logs' => $related])</div></section>
    @endif
</main>
</x-admin-layout>
