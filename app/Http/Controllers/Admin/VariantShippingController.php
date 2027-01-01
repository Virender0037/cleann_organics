<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Services\Admin\SpreadsheetImportReader;
use App\Services\CsvExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Catalog → Variants → Weights and sizes: the packed weight and parcel size of every variant on one page, or as a file
 * that can be filled in and uploaded. Only these four figures are ever changed here. A blank means "leave as it is".
 */
class VariantShippingController extends Controller
{
    /** Field => [lowest, highest]. A parcel over 32 kg is refused by NimbusPost; kilograms, so 250 g is 0.25. */
    private const LIMITS = ['weight' => [0.01, 32], 'length_cm' => [0.5, 500], 'width_cm' => [0.5, 500], 'height_cm' => [0.5, 500]];

    private const COLUMNS = ['sku', 'product', 'variant', 'status', 'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'missing'];

    public function index(): View
    {
        $variants = $this->variants();

        return view('admin.catalog.variants.shipping', ['variants' => $variants, 'ready' => $variants->filter(fn ($variant) => self::missing($variant) === [])->count()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = ['variants' => ['required', 'array', 'max:2000']];

        foreach (self::LIMITS as $field => [$min, $max]) {
            $rules["variants.*.{$field}"] = ['nullable', 'numeric', "min:{$min}", "max:{$max}"];
        }

        $data = $request->validate($rules, [], collect(array_keys(self::LIMITS))->mapWithKeys(fn ($field) => ["variants.*.{$field}" => str_replace(['_cm', 'weight'], ['', 'weight in kg'], $field)])->all())['variants'];
        $changed = DB::transaction(fn () => ProductVariant::whereKey(array_keys($data))->get()->sum(fn ($variant) => $this->save($variant, $data[$variant->id])));

        return back()->with('success', $changed.' '.($changed === 1 ? 'variant' : 'variants').' updated.');
    }

    public function export(CsvExporter $exporter): StreamedResponse
    {
        return $exporter->stream('weights-and-sizes.csv', self::COLUMNS, $this->variants()->map(fn ($variant) => [
            $variant->sku, $variant->product?->name, $variant->variant_name, $variant->status,
            $variant->weight, $variant->length_cm, $variant->width_cm, $variant->height_cm, implode(', ', self::missing($variant)),
        ]));
    }

    /** All or nothing: one wrong line and nothing is changed. */
    public function import(Request $request, SpreadsheetImportReader $reader): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:2048']]);

        try {
            ['header' => $header, 'rows' => $rows] = $reader->parse($request->file('file'));
        } catch (RuntimeException $e) {
            return back()->with('error', 'The file could not be read: '.$e->getMessage());
        }

        if ($absent = array_diff(['sku', 'weight_kg', 'length_cm', 'width_cm', 'height_cm'], $header)) {
            return back()->with('error', 'These columns are missing: '.implode(', ', $absent).'. Start from the downloaded file.');
        }

        $problems = [];
        $accepted = [];

        foreach ($rows as ['row' => $number, 'data' => $row]) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $values = ['weight' => $row['weight_kg'] ?? null, 'length_cm' => $row['length_cm'] ?? null, 'width_cm' => $row['width_cm'] ?? null, 'height_cm' => $row['height_cm'] ?? null];
            $check = Validator::make($values, array_map(fn ($limit) => ['nullable', 'numeric', "min:{$limit[0]}", "max:{$limit[1]}"], self::LIMITS), [], ['weight' => 'weight in kg']);

            if ($sku === '' || isset($accepted[$sku])) {
                $problems[] = "Row {$number}: ".($sku === '' ? 'no SKU.' : "SKU {$sku} appears twice.");
            } elseif ($check->fails()) {
                $problems[] = "Row {$number} ({$sku}): ".$check->errors()->first();
            } else {
                $accepted[$sku] = $values;
            }
        }

        $variants = ProductVariant::whereIn('sku', array_map(strval(...), array_keys($accepted)))->get();

        foreach (array_diff(array_map(strval(...), array_keys($accepted)), $variants->pluck('sku')->all()) as $unknown) {
            $problems[] = "SKU {$unknown} does not exist.";
        }

        if ($problems !== []) {
            return back()->with('error', 'Nothing was changed.')->with('shipping_problems', array_slice($problems, 0, 50));
        }

        $changed = DB::transaction(fn () => $variants->sum(fn ($variant) => $this->save($variant, $accepted[$variant->sku])));

        return back()->with('success', $changed.' '.($changed === 1 ? 'variant' : 'variants').' updated from the file.');
    }

    private function save(ProductVariant $variant, array $values): int
    {
        $variant->fill(array_filter(array_intersect_key($values, self::LIMITS), filled(...)));

        return $variant->isDirty() && $variant->save() ? 1 : 0;
    }

    /** @return Collection<int, ProductVariant> */
    private function variants(): Collection
    {
        return ProductVariant::with('product:id,name')->whereHas('product')->orderBy('product_id')->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return list<string> */
    public static function missing(ProductVariant $variant): array
    {
        return array_values(array_filter([
            (float) $variant->weight > 0 ? null : 'weight',
            (float) $variant->length_cm > 0 ? null : 'length',
            (float) $variant->width_cm > 0 ? null : 'width',
            (float) $variant->height_cm > 0 ? null : 'height',
        ]));
    }
}
