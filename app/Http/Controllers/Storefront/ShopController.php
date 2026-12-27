<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Storefront\ProductCatalogService;
use App\Services\Storefront\StorefrontSettings;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function index(Request $request, ProductCatalogService $catalog): View
    {
        return view('shop', $catalog->sidebar($request) + [
            'products' => $catalog->paginate($request),
            'activeCategory' => null,
            'metaTitle' => 'Shop all products | Cleann Organics',
            'metaDescription' => 'All products of Cleann Organics with prices and sizes. '.app(StorefrontSettings::class)->fillTokens('Free shipping on orders of ₹'.StorefrontSettings::THRESHOLD_TOKEN.' and above.'),
            'canonicalUrl' => route('shop'),
        ]);
    }
}
