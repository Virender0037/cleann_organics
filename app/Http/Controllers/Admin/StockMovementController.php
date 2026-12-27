<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\CsvExporter;
use App\Services\Inventory\InsufficientStock;
use App\Services\Inventory\StockService;
use App\Support\StoreTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockMovementController extends Controller
{
    public const REASONS = ['stock_received' => 'New stock received', 'count_correction' => 'Stock count correction', 'damaged' => 'Damaged or expired', 'lost' => 'Lost', 'sample' => 'Given as a sample or gift', 'other' => 'Other'];

    public function index(Request $request): View
    {
        $query = $this->filtered($request);
        $totals = (clone $query)->selectRaw('COALESCE(SUM(CASE WHEN `change` > 0 THEN `change` ELSE 0 END), 0) as units_in, COALESCE(SUM(CASE WHEN `change` < 0 THEN -`change` ELSE 0 END), 0) as units_out')->toBase()->first();

        return view('admin.inventory.movements.index', ['movements' => $query->with('order:id,order_number')->latest('id')->paginate(30)->withQueryString(), 'totals' => $totals]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        return $exporter->stream('stock-movements.csv', ['time', 'product', 'sku', 'before', 'change', 'after', 'type', 'reason', 'source', 'person', 'order_id', 'return_id'],
            $this->filtered($request)->lazyByIdDesc(500)->map(fn (StockMovement $row) => [
                $row->created_at->inStoreTime()->format('Y-m-d H:i:s'), $row->product_name, $row->sku, $row->quantity_before, $row->change, $row->quantity_after,
                $row->type, $row->reason, $row->source, $row->actor_name, $row->order_id, $row->return_id,
            ]));
    }

    public function show(ProductVariant $variant): View
    {
        return view('admin.inventory.movements.show', ['variant' => $variant->load('product'), 'movements' => StockMovement::with('order:id,order_number')->where('product_variant_id', $variant->id)->latest('id')->paginate(30)]);
    }

    public function store(Request $request, ProductVariant $variant, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:add,remove'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'in:'.implode(',', array_keys(self::REASONS))],
            'note' => ['required', 'string', 'max:300'],
            'request_key' => ['required', 'uuid'], // made with the form, so a double click counts once
        ]);

        try {
            $movement = $stock->change($variant->id, $data['direction'] === 'add' ? (int) $data['quantity'] : -(int) $data['quantity'], 'adjustment', ['reason' => self::REASONS[$data['reason']].': '.$data['note'], 'source' => 'admin', 'once_key' => 'adjust:'.$data['request_key']]);
        } catch (InsufficientStock $e) {
            return back()->withInput()->with('error', $e->getMessage().' Nothing was changed.');
        }

        // "Out of stock" is also a switch on the variant, which adding units deliberately does not touch.
        $hidden = $variant->refresh()->stock_status === 'out_of_stock' && $variant->stock_quantity > 0;

        return back()->with('success', ($movement ? "Stock is now {$movement->quantity_after}." : 'This change was already recorded.')
            .($hidden ? ' Customers still cannot buy it: the variant is marked "Out of stock". Change that on the variant page.' : ''));
    }

    private function filtered(Request $request): Builder
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', 'in:'.implode(',', array_keys(StockMovement::TYPES))], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, StoreTime::zone());

        return StockMovement::query()
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('created_at', '>=', $day($date)->utc()))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('created_at', '<', $day($date)->addDay()->utc()))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';
                $query->where(fn ($query) => $query->where('sku', 'like', $like)->orWhere('product_name', 'like', $like)->orWhere('actor_name', 'like', $like));
            });
    }
}
