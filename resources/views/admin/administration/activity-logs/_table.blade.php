<div class="table-responsive">
<table class="table table-hover align-middle">
    <thead><tr><th>When</th><th>Who</th><th>Area</th><th>What</th><th>Record</th><th>Result</th><th><span class="visually-hidden">Details</span></th></tr></thead>
    <tbody>
    @forelse ($logs as $log)
        <tr>
            <td>{{ $log->created_at->inStoreTime()->format('d M Y, g:i:s A') }}</td>
            <td>{{ $log->actor_name }}<br><small class="text-muted">{{ $log->actor_role }}</small></td>
            <td>{{ \App\Http\Controllers\Admin\ActivityLogController::modules()[$log->module] ?? $log->module }}</td>
            <td>{{ $log->actionLabel() }}</td>
            <td>{{ $log->subject_label ?? '—' }}<br><small class="text-muted">{{ $log->subject_type ? $log->subject_type.' #'.$log->subject_id : '' }}</small></td>
            <td><x-admin.status-badge :status="$log->outcome" :map="['success' => 'success', 'denied' => 'danger']" /></td>
            <td>@adminroute('admin.administration.activity-logs.show')<a class="btn btn-sm btn-light-secondary" href="{{ route('admin.administration.activity-logs.show', $log) }}">Details<span class="visually-hidden"> of entry {{ $log->id }}</span></a>@endadminroute</td>
        </tr>
    @empty
        <tr><td colspan="7"><x-admin.empty-state>No activity recorded.</x-admin.empty-state></td></tr>
    @endforelse
    </tbody>
</table>
</div>
