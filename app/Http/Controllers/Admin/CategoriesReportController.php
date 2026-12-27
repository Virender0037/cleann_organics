<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesReportFilters;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CsvExporter;
use App\Services\Finance\ItemSales;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sales per category, from PAID orders only (the same basis as the products report). */
class CategoriesReportController extends Controller
{
    use HandlesReportFilters;

    public function index(Request $request): View
    {
        $this->validatedFilters($request);
        $rows = $this->rows($request);

        return view('admin.reports.categories.index', ['rows' => $rows, 'total' => (float) $rows->sum('revenue')]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $this->validatedFilters($request);

        return $exporter->stream(
            'categories-report.csv',
            ['category', 'products_sold', 'units_sold', 'distinct_orders', 'sales_before_refunds', 'refunded', 'revenue'],
            $this->rows($request)->map(fn ($row) => [$row->name ?? 'No category', $row->products, $row->units, $row->orders, number_format($row->gross, 2, '.', ''), number_format($row->refunded, 2, '.', ''), number_format($row->revenue, 2, '.', '')]),
        );
    }

    private function rows(Request $request): Collection
    {
        [$from, $to] = $this->dateRange($request, defaultToCurrentMonth: false);

        $back = ItemSales::givenBack($this->applyDateRange(Order::query()->revenue(), $from, $to, 'orders.created_at'));
        $categoryOf = Product::withTrashed()->whereIn('id', array_filter(array_column($back, 'product_id')))->pluck('category_id', 'id');
        $perCategory = collect($back)->groupBy(fn (array $row) => (string) ($categoryOf[$row['product_id']] ?? ''))->map(fn ($rows) => (int) $rows->sum('paise'));

        return OrderItem::query()
            ->whereIn('order_items.order_id', $this->applyDateRange(Order::query()->revenue(), $from, $to, 'orders.created_at')->select('orders.id'))
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->when($request->filled('search'), fn ($query) => $query->where('categories.name', 'like', '%'.$request->string('search').'%'))
            ->selectRaw('categories.id as category_id, categories.name as name, COUNT(DISTINCT order_items.product_id) as products, SUM(order_items.quantity) as units, COUNT(DISTINCT order_items.order_id) as orders, SUM(order_items.total_price) as revenue')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->toBase()->get()
            ->map(function ($row) use ($perCategory) {
                $gross = Money::paise(round((float) $row->revenue, 2));
                $given = $perCategory[(string) $row->category_id] ?? 0;
                [$row->gross, $row->refunded, $row->revenue] = [Money::float($gross), Money::float($given), Money::float($gross - $given)];

                return $row;
            })->sortByDesc('revenue')->values();
    }
}
