<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Storefront\PricePresenter;
use App\Services\Storefront\ProductCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Suggestions for the header search box. Public catalogue data only; the browser renders it as plain text. */
class SearchSuggestController extends Controller
{
    public function __invoke(Request $request, ProductCatalogService $catalog, PricePresenter $prices): JsonResponse
    {
        $term = $request->query('q');
        $term = is_string($term) ? mb_substr(trim($term), 0, 60) : '';

        if (mb_strlen($term) < 2) {
            return response()->json(['products' => [], 'categories' => []]);
        }

        $found = $catalog->suggest($term);

        return response()->json([
            'products' => $found['products']->map(function ($product) use ($prices) {
                $price = $prices->forProduct($product);

                return [
                    'name' => $product->name,
                    'category' => $product->category?->name,
                    'url' => route('products.show', $product->slug),
                    'image' => storage_image_url($product->thumbnailImage()?->image, asset('images/placeholders/product.svg')),
                    'price' => $price ? ($price['from'] ? 'From ' : '').'₹'.number_format($price['price'], 2) : null,
                ];
            })->values(),
            'categories' => $found['categories']->map(fn ($category) => [
                'name' => $category->name,
                'url' => route('category.show', $category->slug),
            ])->values(),
        ]);
    }
}
