<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\ProductController as StorefrontProductController;
use App\Models\Product;
use App\Models\ProductRelation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Which products staff show together on a product page, in what order. */
class ProductRelationController extends Controller
{
    public const MOST = 12;

    public function index(Request $request, Product $product): View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) $request->query('q'));
        $with = ['category:id,name,status', 'variants' => fn ($query) => $query->where('status', 'active')->orderByDesc('is_default')->orderBy('sort_order'), 'variants.images'];
        $like = '%'.addcslashes($search, '%_\\').'%';

        return view('admin.catalog.products.relations', [
            'product' => $product,
            'groups' => ProductRelation::with(['related' => fn ($query) => $query->withTrashed()->with($with)])->where('product_id', $product->id)->orderBy('sort_order')->orderBy('id')->get()->groupBy('type'),
            'search' => $search,
            'found' => $search === '' ? null : Product::with($with)->whereKeyNot($product->id)
                ->where(fn ($query) => $query->where('name', 'like', $like)->orWhereHas('variants', fn ($variant) => $variant->where('sku', 'like', $like)))
                ->orderBy('name')->limit(20)->get(),
        ]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ProductRelation::TYPES))],
            'related_product_id' => ['required', 'integer', Rule::notIn([$product->id]), Rule::exists('products', 'id')->whereNull('deleted_at')],
        ], ['related_product_id.not_in' => 'A product cannot be shown together with itself.']);

        $error = DB::transaction(function () use ($product, $data) {
            Product::whereKey($product->id)->lockForUpdate()->first();
            $existing = ProductRelation::where('product_id', $product->id)->where('type', $data['type'])->get();

            if ($existing->contains('related_product_id', (int) $data['related_product_id'])) {
                return 'This product is already in that list.';
            }

            if ($existing->count() >= self::MOST) {
                return 'A list holds at most '.self::MOST.' products. Remove one first.';
            }

            ProductRelation::create($data + ['product_id' => $product->id, 'sort_order' => (int) $existing->max('sort_order') + 1]);

            return null;
        });

        return back()->with($error ? 'error' : 'success', $error ?? 'Product added to “'.ProductRelation::TYPES[$data['type']].'”.');
    }

    public function update(Request $request, Product $product, ProductRelation $relation): RedirectResponse
    {
        abort_unless($relation->product_id === $product->id, 404);
        $do = $request->validate(['do' => ['required', 'in:up,down,show,hide']])['do'];

        if ($do === 'show' || $do === 'hide') {
            $relation->update(['is_active' => $do === 'show']);

            return back()->with('success', $do === 'show' ? 'The product is shown again.' : 'The product is hidden from this list.');
        }

        DB::transaction(function () use ($product, $relation, $do) {
            Product::whereKey($product->id)->lockForUpdate()->first();
            $ids = ProductRelation::where('product_id', $product->id)->where('type', $relation->type)->orderBy('sort_order')->orderBy('id')->pluck('id')->all();
            $at = array_search($relation->id, $ids, true);
            $to = $at + ($do === 'up' ? -1 : 1);

            if (isset($ids[$to])) {
                [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
            }

            foreach ($ids as $position => $id) {
                ProductRelation::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return back()->with('success', 'Order changed.');
    }

    public function destroy(Product $product, ProductRelation $relation): RedirectResponse
    {
        abort_unless($relation->product_id === $product->id, 404);
        $relation->delete();

        return back()->with('success', 'Product removed from the list.');
    }

    /** The product page as shoppers see it, also for a product that is not published yet. */
    public function preview(Request $request, Product $product): Response
    {
        return ContentVersionController::staffOnly(app(StorefrontProductController::class)->viewFor($request, $product), $product->status === 'active' ? 'the product page' : 'a product that is not published');
    }
}
