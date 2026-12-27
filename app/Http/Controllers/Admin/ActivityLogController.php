<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\CsvExporter;
use App\Support\AdminAccess;
use App\Support\StoreTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Read-only: there is no route that changes or deletes a log row, and the model refuses both. */
class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.administration.activity-logs.index', [
            'logs' => $this->filtered($request)->latest('id')->simplePaginate(30)->withQueryString(),
            'modules' => self::modules(),
        ]);
    }

    public function show(ActivityLog $activityLog): View
    {
        return view('admin.administration.activity-logs.show', [
            'log' => $activityLog,
            'related' => $activityLog->correlation_id
                ? ActivityLog::where('correlation_id', $activityLog->correlation_id)->whereKeyNot($activityLog->id)->orderBy('id')->limit(50)->get()
                : collect(),
        ]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $rows = $this->filtered($request)->orderByDesc('id')->lazyByIdDesc(500)->map(fn (ActivityLog $log) => [
            $log->created_at->inStoreTime()->format('Y-m-d H:i:s'),
            $log->actor_name, $log->actor_role, $log->module, $log->action, $log->subject_type, $log->subject_id, $log->subject_label,
            $log->outcome, $log->note,
            $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : null,
            $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : null,
            $log->correlation_id,
        ]);

        return $exporter->stream('activity-log.csv', ['time', 'person', 'role', 'module', 'action', 'record_type', 'record_id', 'record', 'outcome', 'note', 'before', 'after', 'correlation_id'], $rows);
    }

    /** @return array<string, string> */
    public static function modules(): array
    {
        return array_map(fn (array $module) => $module[0], AdminAccess::MODULES) + ['settings' => 'Saved settings', 'admin' => 'Admin panel', 'authentication' => 'Sign-in'];
    }

    private function filtered(Request $request): Builder
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'string', 'max:40'],
            'outcome' => ['nullable', 'in:success,failed,denied'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, StoreTime::zone());

        return ActivityLog::query()
            ->when($filters['module'] ?? null, fn ($query, $module) => $query->where('module', $module))
            ->when($filters['outcome'] ?? null, fn ($query, $outcome) => $query->where('outcome', $outcome))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('created_at', '>=', $day($date)->utc()))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('created_at', '<', $day($date)->addDay()->utc()))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';
                $query->where(fn ($query) => $query->where('actor_name', 'like', $like)->orWhere('subject_label', 'like', $like)
                    ->orWhere('action', 'like', $like)->orWhere('correlation_id', trim($search)));
            });
    }
}
