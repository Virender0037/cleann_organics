<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Storefront\ProductCatalogService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function index(Request $request, ProductCatalogService $catalog): View
    {
        return view('shop', $catalog->sidebar($request) + [
            'products' => $catalog->paginate($request),
            'activeCategory' => null,
            'metaTitle' => 'Shop',
            'canonicalUrl' => route('shop'),
        ]);
    }
}
