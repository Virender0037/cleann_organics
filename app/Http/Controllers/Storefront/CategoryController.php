<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Storefront\ProductCatalogService;
use App\Support\SlugHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CategoryController extends Controller
{
    /**
     * Looks up the category manually (rather than via {category:slug}
     * implicit route-model binding) because the admin catalog routes bind
     * the same `{category}` parameter name to a numeric id — a model-level
     * resolveRouteBinding() override to scope this to active/by-slug would
     * silently break every admin category edit/update/delete route.
     */
    public function show(Request $request, string $slug, ProductCatalogService $catalog): View|RedirectResponse
    {
        $category = Category::query()->active()->where('slug', $slug)->first();
        $current = $category?->slug ?? SlugHistory::target(Category::class, $slug, fn ($query) => $query->active());
        abort_if($current === null, 404);

        if ($current !== $slug) {
            return SlugHistory::redirect($request, Category::class, $current);
        }

        return view('shop', $catalog->sidebar($request) + [
            'products' => $catalog->paginate($request, $category),
            'activeCategory' => $category,
            'metaTitle' => $category->meta_title ?: $category->name,
            'metaDescription' => $category->meta_description ?: Str::limit(trim(strip_tags((string) $category->description)) ?: $category->name.' from Cleann Organics.', 160),
            'canonicalUrl' => route('category.show', $category->slug),
        ]);
    }
}
