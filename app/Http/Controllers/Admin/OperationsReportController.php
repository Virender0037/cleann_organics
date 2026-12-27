<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CsvExporter;
use App\Services\Reports\Report;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shows and exports every report in Report::ALL. Which one follows from the route, never from the request. */
class OperationsReportController extends Controller
{
    public function index(Request $request): View
    {
        [$slug, $report] = $this->report($request);

        return view('admin.reports.operations', ['slug' => $slug, 'report' => $report, 'rows' => $report->query()->paginate(25)->withQueryString()]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        [$slug, $report] = $this->report($request);
        $columns = $report->columns();

        return $exporter->stream($slug.'-report.csv', array_keys($columns), (function () use ($report, $columns) {
            foreach ($report->rows() as $row) {
                yield array_map(fn (array $column) => $report->exported($column[1], $column[1] === 'order' ? $column[2]($row)?->order_number : $column[2]($row)), array_values($columns));
            }
        })());
    }

    /** @return array{0: string, 1: Report} */
    private function report(Request $request): array
    {
        $slug = (string) $request->route()->defaults['report'];

        return [$slug, app(Report::ALL[$slug])->read($request)];
    }
}
