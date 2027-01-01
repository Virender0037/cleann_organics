<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminSearchController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\BlogTagController;
use App\Http\Controllers\Admin\CancellationController;
use App\Http\Controllers\Admin\CategoriesReportController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\ContentReviewController;
use App\Http\Controllers\Admin\ContentVersionController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CouponsReportController;
use App\Http\Controllers\Admin\CustomerAddressController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerWishlistController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmailSettingsController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\GoogleSignInController;
use App\Http\Controllers\Admin\HomeBannerController;
use App\Http\Controllers\Admin\IntegrationStatusController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\InventoryReportController;
use App\Http\Controllers\Admin\NimbusPostSettingsController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OperationsReportController;
use App\Http\Controllers\Admin\OrderPolicyController;
use App\Http\Controllers\Admin\OrderShipmentController;
use App\Http\Controllers\Admin\OrdersReportController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PaymentGatewayController;
use App\Http\Controllers\Admin\PaymentsReportController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductMarketplacePriceController;
use App\Http\Controllers\Admin\ProductRelationController;
use App\Http\Controllers\Admin\ProductReviewController;
use App\Http\Controllers\Admin\ProductsReportController;
use App\Http\Controllers\Admin\ProductVariantController;
use App\Http\Controllers\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Admin\ReelController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\ReturnController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SalesOrderController;
use App\Http\Controllers\Admin\SalesPaymentController;
use App\Http\Controllers\Admin\SalesReportController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\ShipmentsReportController;
use App\Http\Controllers\Admin\ShippingMethodController;
use App\Http\Controllers\Admin\ShippingRateController;
use App\Http\Controllers\Admin\ShippingZoneController;
use App\Http\Controllers\Admin\StockMovementController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\TaxRateController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\UnpaidOrderController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VariantShippingController;
use App\Http\Controllers\FaqPageController;
use App\Http\Controllers\PageController as PublicPageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Storefront\AccountController;
use App\Http\Controllers\Storefront\AddressController;
use App\Http\Controllers\Storefront\BlogController as StorefrontBlogController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CategoryController as StorefrontCategoryController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\ContactController;
use App\Http\Controllers\Storefront\DeliveryCheckController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\ManualUpiPaymentController;
use App\Http\Controllers\Storefront\MarketplaceRedirectController;
use App\Http\Controllers\Storefront\OrderController as StorefrontOrderController;
use App\Http\Controllers\Storefront\OrderRequestController;
use App\Http\Controllers\Storefront\ProductController as StorefrontProductController;
use App\Http\Controllers\Storefront\ProductReviewController as StorefrontProductReviewController;
use App\Http\Controllers\Storefront\RazorpayPaymentController;
use App\Http\Controllers\Storefront\SearchSuggestController;
use App\Http\Controllers\Storefront\ShopController;
use App\Http\Controllers\Storefront\SitemapController;
use App\Http\Controllers\Storefront\WishlistController;
use App\Services\Reports\Report;
use Illuminate\Support\Facades\Route;

// Breeze's scaffold dashboard is not the storefront's customer dashboard: the
// Shopery page at /user-dashboard is. This route is kept (rather than removed)
// because route('dashboard') is Breeze's conventional post-auth target and is
// still referenced by EmailVerificationPromptController. Middleware is
// unchanged, so guests continue to be sent to /sign-in.
Route::get('/dashboard', function () {
    return redirect()->route('user-dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    // Phase J: /profile and /account-setting are the same consolidated
    // "Account Settings" page. profile.edit stays a named route (Breeze's
    // ProfileController::update()/PasswordController::update() redirect to
    // it, and Breeze's own scaffold navigation references it) but now
    // renders the Shopery account page. update/destroy stay on Breeze's
    // ProfileController unchanged.
    Route::get('/profile', [AccountController::class, 'settings'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:password-check')->name('profile.destroy');
});

Route::get('/', [HomeController::class, 'index'])->name('home');

// Canonical Contact Us URL. The old /contact path is kept working via a
// permanent redirect below rather than left as a second live 200 page, since
// it may already be bookmarked/linked externally.
//
// Uses redirect()->route() rather than Route::permanentRedirect() because the
// latter builds a root-relative Location header, which breaks when the app
// isn't served from the domain root (e.g. this env's APP_URL points at
// /cleann_organics/public) — redirect()->route() builds the destination via
// the url() helper instead, so it resolves correctly under any base path.
Route::get('/contact-us', [PublicPageController::class, 'contact'])->name('contact');
Route::post('/contact-us', [ContactController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact.store');
Route::get('/contact', fn () => redirect()->route('contact', [], 301));

// Canonical About Us URL. Mirrors the /contact-us pattern: the old /aboutus
// path is kept working via a permanent redirect rather than left as a second
// live 200 page. redirect()->route() is used (not Route::permanentRedirect())
// so the Location header resolves correctly under any base path — see the
// /contact route above for the full explanation.
Route::get('/about-us', [PublicPageController::class, 'aboutUs'])->name('aboutus');
Route::get('/aboutus', fn () => redirect()->route('aboutus', [], 301));

// Real, database-driven blog (Blog/BlogCategory/BlogTag — admin CRUD lives
// under admin.cms.blogs.*). {slug} is looked up manually inside
// BlogController::show() rather than via {blog:slug} implicit binding, same
// convention as CategoryController::show()/ProductController::show() — the
// admin catalog routes already bind a numeric {blog} for edit/update/destroy.
Route::get('/bloglist', [StorefrontBlogController::class, 'index'])->middleware('throttle:storefront-search')->name('bloglist');
Route::get('/singleblog/{slug}', [StorefrontBlogController::class, 'show'])->name('singleblog');

// Customer-only storefront pages. Grouped under auth so a guest is redirected
// to /sign-in instead of seeing another customer's account UI. Real per-order
// viewing is /orders/{order} (ownership-checked); the legacy parameterless
// /order-details now just redirects here (see below).
// no-store: after signing out, the browser's Back button can't show these pages from its cache.
Route::middleware(['auth', 'no-store'])->group(function () {
    // Customer account area (Phase J) — real, Auth::user()-scoped.
    Route::get('/user-dashboard', [AccountController::class, 'dashboard'])->name('user-dashboard');
    Route::get('/order-history', [AccountController::class, 'orderHistory'])->name('order-history');

    // Consolidated "Account Settings" — profile + password + My Addresses,
    // same page as /profile (see the profile.edit route above).
    Route::get('/account-setting', [AccountController::class, 'settings'])->name('account-setting');

    // My Addresses CRUD — unchanged from Phase I.
    Route::post('/addresses', [AddressController::class, 'store'])->name('addresses.store');
    Route::put('/addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
    Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');

    // Real order confirmation/detail page (Phase I). {order} ownership is
    // re-verified inside OrderController::show() — never assumed from the
    // route parameter alone.
    Route::get('/orders/{order}', [StorefrontOrderController::class, 'show'])->name('orders.show');

    // Cancelling and returning. Every switch behind these is off by default (Admin → Settings → Order policies).
    Route::post('/orders/{order}/cancel', [OrderRequestController::class, 'cancel'])->middleware('throttle:10,1')->name('orders.cancel');
    Route::post('/orders/{order}/again', [OrderRequestController::class, 'again'])->middleware('throttle:10,1')->name('orders.again');
    Route::get('/orders/{order}/return', [OrderRequestController::class, 'createReturn'])->name('orders.return');
    Route::post('/orders/{order}/return', [OrderRequestController::class, 'storeReturn'])->middleware('throttle:10,1')->name('orders.return.store');
    Route::get('/orders/{order}/returns/{return}/photos/{evidence}', [OrderRequestController::class, 'evidence'])->name('orders.return.photo');

    // Checkout (Phase I). Authenticated-only — an Address belongs to a
    // customer, so there is no meaningful guest checkout without inventing
    // account-less order ownership. CheckoutService reuses CartService for
    // lines/subtotal/stock, exactly as the mini-cart and cart page do.
    // (Coupon apply/remove are NOT here — see the guest-accessible cart
    // routes below; a coupon only touches the session + cart subtotal, so
    // it never needed the auth gate the rest of checkout does.)
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:place-order')->name('checkout.store');

    // Razorpay payment page for orders placed with payment_method=razorpay —
    // {order} ownership is re-verified inside the controller, same pattern
    // as /orders/{order} above. verify/cancel are called from the browser
    // (Razorpay Checkout's success handler / modal.ondismiss), not the
    // gateway itself — the gateway's own notification arrives via the
    // signed webhook in routes/api.php instead.
    Route::get('/orders/{order}/pay', [RazorpayPaymentController::class, 'show'])->name('orders.pay');
    Route::post('/orders/{order}/pay/verify', [RazorpayPaymentController::class, 'verify'])->name('orders.pay.verify');
    Route::post('/orders/{order}/pay/cancel', [RazorpayPaymentController::class, 'cancel'])->name('orders.pay.cancel');

    // Manual UPI payment page for orders placed with payment_method=manual_upi
    // — {order} ownership is re-verified inside the controller, same pattern
    // as /orders/{order}/pay above. The proof route streams the customer's
    // own uploaded screenshot from the private disk; it is never a public URL.
    Route::get('/orders/{order}/pay-upi', [ManualUpiPaymentController::class, 'show'])->name('orders.manual-upi.pay');
    Route::post('/orders/{order}/pay-upi', [ManualUpiPaymentController::class, 'store'])->name('orders.manual-upi.pay.store');
    Route::get('/orders/{order}/pay-upi/proof', [ManualUpiPaymentController::class, 'proof'])->name('orders.manual-upi.proof');

    // Real wishlist (Phase H). Deliberately inside this auth group, not a
    // standalone route with its own middleware call — a guest hitting any
    // of these is redirected to /sign-in by redirectGuestsTo() in
    // bootstrap/app.php, and Laravel's own redirect()->guest()/->intended()
    // get them back afterwards (to the referring page for the POST/DELETE
    // routes, since those aren't safely replayable after login; straight
    // back to /wishlist itself for the GET). No custom redirect code needed.
    Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist');
    Route::post('/wishlist', [WishlistController::class, 'store'])->name('wishlist.store');
    Route::delete('/wishlist/{product}', [WishlistController::class, 'destroy'])->name('wishlist.destroy');

    // Review submission (Phase H). Moderation stays entirely with the
    // existing admin ProductReviewController — this only ever creates a
    // status=pending row.
    Route::post('/reviews', [StorefrontProductReviewController::class, 'store'])->middleware('throttle:review')->name('reviews.store');
});

// Legacy static order page (never carried an {order} parameter or any
// order context). Superseded by /orders/{order}; kept as a plain redirect
// for stray bookmarks. Not a 301 — there is no specific order to point a
// permanent redirect at.
Route::get('/order-details', fn () => redirect()->route('order-history'))->name('order-details');

// The old static product page is superseded by /products/{slug} (see
// StorefrontProductController below). It's kept as a redirect rather than
// removed outright since it may already be bookmarked/linked externally,
// and it has no product slug of its own to redirect to a specific product.
Route::get('/product-details', fn () => redirect()->route('shop'))->name('product-details');

// Real cart (Phase G). Open to guests and authenticated customers alike —
// CartService resolves a session-based cart for guests and the
// carts/cart_items tables for authenticated users, so no auth middleware
// gates these. Ownership of an authenticated customer's cart_items is
// re-verified inside the service on every mutation, never assumed from the
// route parameter alone.
Route::get('/delivery-check', DeliveryCheckController::class)->middleware('throttle:20,1')->name('delivery-check');
Route::get('/search/suggest', SearchSuggestController::class)->middleware('throttle:search-suggest')->name('search.suggest');

Route::get('/shopping-cart', [CartController::class, 'index'])->name('shopping-cart');
Route::redirect('/cart', '/shopping-cart');
Route::prefix('cart')->name('cart.')->group(function () {
    Route::get('/mini', [CartController::class, 'mini'])->name('mini');
    Route::post('/items', [CartController::class, 'store'])->name('items.store');
    Route::patch('/items/{item}', [CartController::class, 'update'])->name('items.update');
    Route::delete('/items/{item}', [CartController::class, 'destroy'])->name('items.destroy');
    Route::delete('/', [CartController::class, 'clear'])->name('clear');
});

// Coupon apply/remove — shared by both the cart page and checkout (see
// CheckoutService, which is the single place the session-stored coupon code
// is read/written). Deliberately guest-accessible, same as the cart routes
// above: a coupon only needs a subtotal, which a guest's session cart
// already provides — gating it behind auth would silently strand a guest
// who fills in a code on the cart page.
Route::post('/checkout/coupon', [CheckoutController::class, 'applyCoupon'])->middleware('throttle:coupon')->name('checkout.coupon.apply');
Route::delete('/checkout/coupon', [CheckoutController::class, 'removeCoupon'])->name('checkout.coupon.remove');

Route::get('/sign-in', function () {
    return view('sign-in');
})->middleware('guest')->name('sign-in');

Route::get('/create-account', function () {
    return view('create-account');
})->middleware('guest')->name('create-account');

Route::get('/faq', [FaqPageController::class, 'index'])->name('faq');

// Public CMS pages. Prefixed with /page/ so it can never shadow an existing
// or future top-level route (/shop, /faq, /contact, ...). The controller
// restricts to status=active and SoftDeletes excludes trashed rows, so a
// missing, inactive or deleted page all 404 alike.
//
// contact-us has its own canonical route (see /contact-us above) backed by a
// custom Blade design rather than the generic page.blade.php, so /page/{slug}
// must not also serve it — that would be a second indexable 200 page with
// different content for the same topic. Redirecting it here, before the
// wildcard, closes that off without special-casing the slug inside the
// PublicPageController::show() query used by every other managed page.
// See the /contact route above for why redirect()->route() is used instead
// of Route::permanentRedirect().
Route::get('/page/contact-us', fn () => redirect()->route('contact', [], 301));

// Same reasoning as /page/contact-us above: about-us has its own canonical
// route with a custom Blade design, so /page/{slug} must not also serve it.
Route::get('/page/about-us', fn () => redirect()->route('aboutus', [], 301));

// Canonical root-level URLs for the 7 managed CMS pages that use the
// generic page.blade.php template (unlike about-us/contact-us, which have
// custom Blade designs). Each route reuses PublicPageController::show()
// unchanged — Route::defaults() injects the slug even though the URI has
// no {slug} placeholder — so there's no per-page controller method, and
// page.blade.php / the pages table stay the single source of truth for
// content and metadata. The old /page/{slug} URL for each is redirected
// here, before the wildcard, so it never becomes a second indexable copy.
foreach ([
    'privacy-policy',
    'terms-and-conditions',
    'refund-return-policy',
    'shipping-policy',
    'our-mission',
    'our-story',
    'disclaimer',
] as $managedPageSlug) {
    Route::get("/{$managedPageSlug}", [PublicPageController::class, 'show'])
        ->name($managedPageSlug)
        ->defaults('slug', $managedPageSlug);

    Route::get("/page/{$managedPageSlug}", fn () => redirect()->route($managedPageSlug, [], 301));
}

Route::get('/page/{slug}', [PublicPageController::class, 'show'])->name('page.show');

Route::get('/404', fn () => abort(404))->name('404');

Route::get('/shop', [ShopController::class, 'index'])->middleware('throttle:storefront-search')->name('shop');

// Canonical category browsing URL. Category navigation/filters must link
// here directly rather than to /shop?category=slug, so a category never has
// two indexable URLs. Looked up manually inside the controller (not via
// {category:slug} implicit binding) — see CategoryController::show().
Route::get('/category/{slug}', [StorefrontCategoryController::class, 'show'])->middleware('throttle:storefront-search')->name('category.show');

// Looked up manually inside the controller (not via {product:slug} implicit
// binding) — see StorefrontProductController::show().
Route::get('/products/{slug}', [StorefrontProductController::class, 'show'])->name('products.show');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
// Outbound marketplace links: logs the click, then redirects ONLY to the URL stored on the active record (never a URL from the request).
Route::get('/out/marketplace/{marketplacePrice}', MarketplaceRedirectController::class)->whereNumber('marketplacePrice')->middleware('throttle:60,1')->name('marketplace.out');

// Admin login/logout are intentionally outside the protected group below —
// the login form must be reachable by guests, and logout only needs `auth`.
// Both use the separate `admin` guard (see App\Support\Auth\GuardSession):
// a storefront sign-in neither opens nor closes the admin panel.
Route::prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/login', [AdminAuthController::class, 'create'])
            ->middleware('guest:admin')
            ->name('login');
        Route::post('/login', [AdminAuthController::class, 'store'])->middleware('throttle:sign-in')
            ->middleware('guest:admin')
            ->name('login.store');
        Route::post('/logout', [AdminAuthController::class, 'destroy'])
            ->middleware('auth:admin')
            ->name('logout');
    });

// auth:admin also makes `admin` the default guard for these routes, so
// auth()->user() / $request->user() in admin code is the signed-in admin.
// admin.session = idle + absolute admin limits; auth.session = sign out
// other sessions after a password change.
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth:admin', 'admin.session', 'superadmin', 'auth.session', 'no-admin-cache'])
    ->group(function () {
        Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('admin');
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/search', AdminSearchController::class)->name('search');
        // Catalog routes...
        Route::prefix('catalog')->name('catalog.')->group(function () {
            // Categories
            Route::prefix('categories')->name('categories.')->controller(CategoryController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/import', 'importForm')->name('import');
                Route::post('/import', 'import')->name('import.store');
                Route::get('/import/template', 'downloadTemplate')->name('import.template');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{category}/edit', 'edit')->name('edit');
                Route::put('/{category}', 'update')->name('update');
                Route::delete('/{category}', 'destroy')->name('destroy');
                Route::delete('/{category}/image', 'destroyImage')->name('image.destroy');
            });
            // Products
            Route::prefix('products')->name('products.')->controller(ProductController::class)->group(function () {
                Route::patch('/bulk', 'bulk')->name('bulk');
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/import', 'importForm')->name('import');
                Route::post('/import', 'import')->name('import.store');
                Route::get('/import/template', 'downloadTemplate')->name('import.template');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{product}/edit', 'edit')->name('edit');
                Route::put('/{product}', 'update')->name('update');
                Route::delete('/{product}', 'destroy')->name('destroy');
                // Marketplace Pricing card on the product edit page (independent forms; the product form is not involved)
                Route::post('/{product}/marketplace-prices', [ProductMarketplacePriceController::class, 'store'])->name('marketplace-prices.store');
                Route::put('/{product}/marketplace-prices/{marketplacePrice}', [ProductMarketplacePriceController::class, 'update'])->name('marketplace-prices.update');
                Route::patch('/{product}/marketplace-prices/{marketplacePrice}/toggle', [ProductMarketplacePriceController::class, 'toggle'])->name('marketplace-prices.toggle');
                Route::delete('/{product}/marketplace-prices/{marketplacePrice}', [ProductMarketplacePriceController::class, 'destroy'])->name('marketplace-prices.destroy');
                Route::controller(ProductRelationController::class)->group(function () {
                    Route::get('/{product}/preview', 'preview')->name('preview');
                    Route::get('/{product}/related', 'index')->name('relations.index');
                    Route::post('/{product}/related', 'store')->name('relations.store');
                    Route::patch('/{product}/related/{relation}', 'update')->name('relations.update');
                    Route::delete('/{product}/related/{relation}', 'destroy')->name('relations.destroy');
                });
            });
            // Variants
            Route::prefix('variants/shipping')->name('variants.shipping.')->controller(VariantShippingController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::put('/', 'update')->name('update');
                Route::get('/export', 'export')->name('export');
                Route::post('/import', 'import')->name('import');
            });
            Route::prefix('variants')->name('variants.')->controller(ProductVariantController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/import', 'importForm')->name('import');
                Route::post('/import', 'import')->name('import.store');
                Route::get('/import/template', 'downloadTemplate')->name('import.template');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{variant}/edit', 'edit')->name('edit');
                Route::put('/{variant}', 'update')->name('update');
                Route::delete('/{variant}', 'destroy')->name('destroy');
                Route::delete('/{variant}/images/{image}', 'destroyImage')->name('images.destroy');
            });
            // Reviews
            Route::prefix('reviews')->name('reviews.')->controller(ProductReviewController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::patch('/{review}/status', 'updateStatus')->name('status');
                Route::delete('/{review}', 'destroy')->name('destroy');
            });
            // Tax Rates
            Route::prefix('tax-rates')->name('tax-rates.')->controller(TaxRateController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{taxRate}/edit', 'edit')->name('edit');
                Route::put('/{taxRate}', 'update')->name('update');
                Route::delete('/{taxRate}', 'destroy')->name('destroy');
            });
            // Tags
            Route::prefix('tags')->name('tags.')->controller(TagController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/import', 'importForm')->name('import');
                Route::post('/import', 'import')->name('import.store');
                Route::get('/import/template', 'downloadTemplate')->name('import.template');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{tag}/edit', 'edit')->name('edit');
                Route::put('/{tag}', 'update')->name('update');
                Route::delete('/{tag}', 'destroy')->name('destroy');
            });
        });
        // Inventory routes...
        Route::prefix('inventory')->name('inventory.')->controller(InventoryController::class)->group(function () {
            Route::get('/stock-levels', 'stockLevels')->name('stock-levels.index');
            Route::get('/stock-levels/export', 'exportStockLevels')->name('stock-levels.export');
            Route::get('/low-stock', 'lowStock')->name('low-stock.index');
            Route::get('/low-stock/export', 'exportLowStock')->name('low-stock.export');
            Route::get('/out-of-stock', 'outOfStock')->name('out-of-stock.index');
            Route::get('/out-of-stock/export', 'exportOutOfStock')->name('out-of-stock.export');
        });
        Route::prefix('inventory/movements')->name('inventory.movements.')->controller(StockMovementController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export');
            Route::get('/variants/{variant}', 'show')->name('show');
            Route::post('/variants/{variant}', 'store')->name('adjust');
        });
        // Sales routes...
        Route::prefix('sales')->name('sales.')->group(function () {
            Route::get('/orders', [SalesOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/export', [SalesOrderController::class, 'export'])->name('orders.export');
            Route::get('/orders/{order}', [SalesOrderController::class, 'show'])->name('orders.show');
            Route::get('/orders/{order}/print', [SalesOrderController::class, 'print'])->name('orders.print');
            Route::get('/orders/{order}/packing-slip', [SalesOrderController::class, 'packingSlip'])->name('orders.packing-slip');
            Route::patch('/orders/{order}/status', [SalesOrderController::class, 'updateStatus'])->name('orders.status.update');
            Route::patch('/orders/{order}/note', [SalesOrderController::class, 'updateNote'])->name('orders.note.update');
            // Shipping / fulfilment (NimbusPost). Each action re-checks that the shipment belongs to the order.
            Route::post('/orders/{order}/shipments', [OrderShipmentController::class, 'store'])->name('orders.shipments.store');
            Route::post('/orders/{order}/shipments/{shipment}/refresh', [OrderShipmentController::class, 'refresh'])->name('orders.shipments.refresh');
            Route::post('/orders/{order}/shipments/{shipment}/cancel', [OrderShipmentController::class, 'cancel'])->name('orders.shipments.cancel');
            Route::post('/orders/{order}/shipments/{shipment}/release', [OrderShipmentController::class, 'release'])->name('orders.shipments.release');
            Route::get('/payments', [SalesPaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/export', [SalesPaymentController::class, 'export'])->name('payments.export');
            Route::get('/payments/{payment}', [SalesPaymentController::class, 'show'])->name('payments.show');
            Route::patch('/payments/{payment}/verify', [SalesPaymentController::class, 'verify'])->name('payments.verify');
            Route::patch('/payments/{payment}/collect', [SalesPaymentController::class, 'collect'])->name('payments.collect');
            Route::patch('/payments/{payment}/reject', [SalesPaymentController::class, 'reject'])->name('payments.reject');
            Route::get('/payments/{payment}/proof', [SalesPaymentController::class, 'proof'])->name('payments.proof');
            Route::prefix('coupons')->name('coupons.')->controller(CouponController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/import', 'importForm')->name('import');
                Route::post('/import', 'import')->name('import.store');
                Route::get('/import/template', 'downloadTemplate')->name('import.template');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{coupon}/edit', 'edit')->name('edit');
                Route::put('/{coupon}', 'update')->name('update');
                Route::delete('/{coupon}', 'destroy')->name('destroy');
            });
            Route::prefix('returns')->name('returns.')->controller(ReturnController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/create', 'create')->name('create');
                Route::post('/order/{order}', 'store')->name('store');
                Route::get('/{return}', 'show')->whereNumber('return')->name('show');
                Route::patch('/{return}/status', 'updateStatus')->name('status');
                Route::post('/{return}/review', 'review')->name('review');
                Route::post('/{return}/logistics', 'logistics')->name('logistics');
                Route::post('/{return}/inspect', 'inspect')->name('inspect');
                Route::post('/{return}/refund', 'refund')->name('refund');
                Route::post('/{return}/close', 'close')->name('close');
                Route::get('/{return}/evidence/{evidence}', 'evidence')->name('evidence');
            });
            Route::name('cancellations.')->controller(CancellationController::class)->group(function () {
                Route::get('/cancellations', 'index')->name('index');
                Route::get('/cancellations/{cancellation}', 'show')->name('show');
                Route::post('/orders/{order}/cancellations', 'store')->name('store');
                Route::post('/cancellations/{cancellation}/approve', 'approve')->name('approve');
                Route::post('/cancellations/{cancellation}/reject', 'reject')->name('reject');
                Route::post('/cancellations/{cancellation}/recover', 'recover')->name('recover');
            });
            Route::name('unpaid.')->controller(UnpaidOrderController::class)->group(function () {
                Route::get('/unpaid-orders', 'index')->name('index');
                Route::post('/unpaid-orders/{order}/check', 'check')->middleware('throttle:staff-change')->name('check');
                Route::post('/unpaid-orders/{order}/release', 'release')->middleware('throttle:staff-change')->name('release');
            });
            Route::name('refunds.')->controller(RefundController::class)->group(function () {
                Route::get('/refunds', 'index')->name('index');
                Route::get('/refunds/export', 'export')->name('export');
                Route::get('/refunds/{refund}', 'show')->whereNumber('refund')->name('show');
                Route::middleware('throttle:staff-change')->group(function () {
                    Route::post('/payments/{payment}/refunds', 'store')->name('store');
                    Route::post('/refunds/{refund}/approve', 'approve')->name('approve');
                    Route::post('/refunds/{refund}/reject', 'reject')->name('reject');
                    Route::post('/refunds/{refund}/send', 'send')->name('send');
                    Route::post('/refunds/{refund}/payout', 'payout')->name('payout');
                    Route::post('/refunds/{refund}/check', 'check')->name('check');
                });
            });
        });
        // Customer routes...
        Route::prefix('customers')->name('customers.')->group(function () {
            Route::get('/', [CustomerController::class, 'index'])->name('index');
            Route::get('/export', [CustomerController::class, 'export'])->name('export');
            Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
            Route::get('/{customer}/edit', [CustomerController::class, 'edit'])->name('edit');
            Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
            Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy');

            Route::prefix('{customer}/addresses')->name('addresses.')->controller(CustomerAddressController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{address}/edit', 'edit')->name('edit');
                Route::put('/{address}', 'update')->name('update');
                Route::delete('/{address}', 'destroy')->name('destroy');
            });

            Route::prefix('{customer}/wishlists')->name('wishlists.')->controller(CustomerWishlistController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::delete('/{wishlist}', 'destroy')->name('destroy');
            });
        });
        // Shipping routes...
        Route::prefix('shipping')->name('shipping.')->group(function () {
            // Zones
            Route::prefix('zones')->name('zones.')->controller(ShippingZoneController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/import', 'importForm')->name('import');
                Route::post('/import', 'import')->name('import.store');
                Route::get('/import/template', 'downloadTemplate')->name('import.template');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{zone}/edit', 'edit')->name('edit');
                Route::put('/{zone}', 'update')->name('update');
                Route::delete('/{zone}', 'destroy')->name('destroy');
            });
            // Methods
            Route::prefix('methods')->name('methods.')->controller(ShippingMethodController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{method}/edit', 'edit')->name('edit');
                Route::put('/{method}', 'update')->name('update');
                Route::delete('/{method}', 'destroy')->name('destroy');
            });
            // Rates
            Route::prefix('rates')->name('rates.')->controller(ShippingRateController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{rate}/edit', 'edit')->name('edit');
                Route::put('/{rate}', 'update')->name('update');
                Route::delete('/{rate}', 'destroy')->name('destroy');
            });
        });

        // CMS routes...
        Route::prefix('cms')->name('cms.')->group(function () {
            Route::get('/review', [ContentReviewController::class, 'index'])->name('review.index');
            Route::post('/review/brand', [ContentReviewController::class, 'brand'])->name('review.brand');
            Route::prefix('pages')->name('pages.')->controller(PageController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{page}/edit', 'edit')->name('edit');
                Route::put('/{page}', 'update')->name('update');
                Route::delete('/{page}', 'destroy')->name('destroy');
                Route::controller(ContentVersionController::class)->group(function () {
                    Route::get('/{page}/preview', 'page')->name('preview');
                    Route::post('/{page}/versions/{version}/restore', 'restorePage')->name('versions.restore');
                    Route::delete('/{page}/draft', 'discardPage')->name('draft.discard');
                });
            });
            Route::prefix('blogs')->name('blogs.')->controller(BlogController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{blog}/edit', 'edit')->name('edit');
                Route::put('/{blog}', 'update')->name('update');
                Route::delete('/{blog}', 'destroy')->name('destroy');
                Route::controller(ContentVersionController::class)->group(function () {
                    Route::get('/{blog}/preview', 'blog')->name('preview');
                    Route::post('/{blog}/versions/{version}/restore', 'restoreBlog')->name('versions.restore');
                    Route::delete('/{blog}/draft', 'discardBlog')->name('draft.discard');
                });
            });
            Route::prefix('blog-categories')->name('blog-categories.')->controller(BlogCategoryController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{blogCategory}/edit', 'edit')->name('edit');
                Route::put('/{blogCategory}', 'update')->name('update');
                Route::delete('/{blogCategory}', 'destroy')->name('destroy');
            });
            Route::prefix('blog-tags')->name('blog-tags.')->controller(BlogTagController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{blogTag}/edit', 'edit')->name('edit');
                Route::put('/{blogTag}', 'update')->name('update');
                Route::delete('/{blogTag}', 'destroy')->name('destroy');
            });
            Route::prefix('faqs')->name('faqs.')->controller(FaqController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{faq}/edit', 'edit')->name('edit');
                Route::put('/{faq}', 'update')->name('update');
                Route::delete('/{faq}', 'destroy')->name('destroy');
            });
            Route::prefix('team-members')->name('team-members.')->controller(TeamMemberController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{teamMember}/edit', 'edit')->name('edit');
                Route::put('/{teamMember}', 'update')->name('update');
                Route::delete('/{teamMember}', 'destroy')->name('destroy');
            });
            Route::prefix('testimonials')->name('testimonials.')->controller(TestimonialController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{testimonial}/edit', 'edit')->name('edit');
                Route::put('/{testimonial}', 'update')->name('update');
                Route::delete('/{testimonial}', 'destroy')->name('destroy');
            });
            Route::prefix('banners')->name('banners.')->controller(HomeBannerController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{banner}/edit', 'edit')->name('edit');
                Route::put('/{banner}', 'update')->name('update');
                Route::patch('/{banner}/toggle', 'toggle')->name('toggle');
                Route::delete('/{banner}', 'destroy')->name('destroy');
            });
            Route::prefix('reels')->name('reels.')->controller(ReelController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{reel}/edit', 'edit')->name('edit');
                Route::put('/{reel}', 'update')->name('update');
                Route::delete('/{reel}', 'destroy')->name('destroy');
            });
            Route::prefix('contact-messages')->name('contact-messages.')->controller(ContactMessageController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{message}', 'show')->name('show');
                Route::put('/{message}/status', 'updateStatus')->name('update-status');
                Route::delete('/{message}', 'destroy')->name('destroy');
            });
        });
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/sales', [SalesReportController::class, 'index'])->name('sales.index');
            Route::get('/sales/export', [SalesReportController::class, 'export'])->name('sales.export');
            Route::get('/orders', [OrdersReportController::class, 'index'])->name('orders.index');
            Route::get('/orders/export', [OrdersReportController::class, 'export'])->name('orders.export');
            Route::get('/products', [ProductsReportController::class, 'index'])->name('products.index');
            Route::get('/products/export', [ProductsReportController::class, 'export'])->name('products.export');
            Route::get('/customers', [CustomerController::class, 'report'])->name('customers.index');
            Route::get('/customers/export', [CustomerController::class, 'exportReport'])->name('customers.export');
            Route::get('/inventory', [InventoryReportController::class, 'index'])->name('inventory.index');
            Route::get('/inventory/export', [InventoryReportController::class, 'export'])->name('inventory.export');
            Route::get('/categories', [CategoriesReportController::class, 'index'])->name('categories.index');
            Route::get('/categories/export', [CategoriesReportController::class, 'export'])->name('categories.export');
            Route::get('/shipments', [ShipmentsReportController::class, 'index'])->name('shipments.index');
            Route::get('/shipments/export', [ShipmentsReportController::class, 'export'])->name('shipments.export');
            Route::get('/payments', [PaymentsReportController::class, 'index'])->name('payments.index');
            Route::get('/payments/export', [PaymentsReportController::class, 'export'])->name('payments.export');
            Route::get('/coupons', [CouponsReportController::class, 'index'])->name('coupons.index');
            Route::get('/coupons/export', [CouponsReportController::class, 'export'])->name('coupons.export');
            Route::get('/returns', [ReturnController::class, 'report'])->name('returns.index');
            Route::get('/returns/export', [ReturnController::class, 'exportReport'])->name('returns.export');

            foreach (array_keys(Report::ALL) as $slug) {
                Route::get('/'.$slug, [OperationsReportController::class, 'index'])->defaults('report', $slug)->name($slug.'.index');
                Route::get('/'.$slug.'/export', [OperationsReportController::class, 'export'])->defaults('report', $slug)->name($slug.'.export');
            }
        });
        Route::prefix('administration')->name('administration.')->group(function () {
            Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->middleware('throttle:staff-change')->name('store');
                Route::get('/{user}', 'show')->whereNumber('user')->name('show');
                Route::get('/{user}/edit', 'edit')->whereNumber('user')->name('edit');
                Route::middleware('throttle:staff-change')->whereNumber('user')->group(function () {
                    Route::put('/{user}', 'update')->name('update');
                    Route::put('/{user}/password', 'password')->name('password');
                    Route::post('/{user}/suspend', 'suspend')->name('suspend');
                    Route::post('/{user}/activate', 'activate')->name('activate');
                });
            });
            Route::prefix('roles')->name('roles.')->controller(RoleController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::get('/{role}/edit', 'edit')->whereNumber('role')->name('edit');
                Route::middleware('throttle:staff-change')->group(function () {
                    Route::post('/', 'store')->name('store');
                    Route::put('/{role}', 'update')->whereNumber('role')->name('update');
                    Route::delete('/{role}', 'destroy')->whereNumber('role')->name('destroy');
                });
            });
            Route::get('/permissions', [RoleController::class, 'permissions'])->name('permissions.index');
            Route::prefix('activity-logs')->name('activity-logs.')->controller(ActivityLogController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/export', 'export')->name('export');
                Route::get('/{activityLog}', 'show')->whereNumber('activityLog')->name('show');
            });
        });
        Route::prefix('settings')->name('settings.')->controller(SettingController::class)->group(function () {
            Route::get('/integrations', [IntegrationStatusController::class, 'index'])->name('integrations.index');
            Route::post('/integrations/nimbuspost/check', [IntegrationStatusController::class, 'checkNimbus'])->middleware('throttle:integration-check')->name('integrations.nimbuspost.check');
            Route::get('/general', 'general')->name('general.index');
            Route::put('/general', 'updateGeneral')->name('general.update');
            Route::get('/seo', 'seo')->name('seo.index');
            Route::put('/seo', 'updateSeo')->name('seo.update');
            Route::get('/payment', 'payment')->name('payment.index');
            Route::put('/payment', 'updatePayment')->name('payment.update');
            Route::get('/storefront', 'storefront')->name('storefront.index');
            Route::put('/storefront', 'updateStorefront')->name('storefront.update');
        });
        // Settings → Email: mail server, then the optional notifications.
        Route::prefix('settings/email')->name('settings.email.')->group(function () {
            Route::controller(EmailSettingsController::class)->group(function () {
                Route::get('/', 'show')->name('index');
                Route::put('/', 'update')->middleware('throttle:integration-save')->name('update');
                Route::post('/switch', 'switch')->middleware('throttle:integration-save')->name('switch');
                Route::post('/check', 'check')->middleware('throttle:integration-check')->name('check');
                Route::post('/test', 'test')->middleware('throttle:integration-test-email')->name('test');
            });
            Route::controller(NotificationController::class)->group(function () {
                Route::get('/notifications', 'index')->name('notifications.index');
                Route::put('/notifications/recipients', 'recipients')->middleware('throttle:integration-save')->name('notifications.recipients');
                Route::get('/deliveries', 'deliveries')->name('deliveries.index');
                Route::post('/deliveries/{delivery}/retry', 'retry')->middleware('throttle:integration-check')->name('deliveries.retry');
                Route::get('/notifications/{type}', 'edit')->name('notifications.edit');
                Route::put('/notifications/{type}', 'update')->middleware('throttle:integration-save')->name('notifications.update');
                Route::post('/notifications/{type}/switch', 'switch')->middleware('throttle:integration-save')->name('notifications.switch');
                Route::post('/notifications/{type}/reset', 'reset')->middleware('throttle:integration-save')->name('notifications.reset');
                Route::match(['get', 'post'], '/notifications/{type}/preview', 'preview')->name('notifications.preview');
                Route::post('/notifications/{type}/test', 'test')->middleware('throttle:integration-test-email')->name('notifications.test');
            });
        });
        Route::get('settings/order-policies', [OrderPolicyController::class, 'index'])->name('settings.order-policies.index');
        Route::put('settings/order-policies', [OrderPolicyController::class, 'update'])->middleware('throttle:staff-change')->name('settings.order-policies.update');
        // Settings → NimbusPost.
        Route::prefix('settings/nimbuspost')->name('settings.nimbuspost.')->controller(NimbusPostSettingsController::class)->group(function () {
            Route::get('/', 'show')->name('index');
            Route::put('/', 'update')->middleware('throttle:integration-save')->name('update');
            Route::post('/switch', 'switch')->middleware('throttle:integration-save')->name('switch');
            Route::post('/check', 'check')->middleware('throttle:integration-check')->name('check');
            Route::post('/serviceability', 'serviceability')->middleware('throttle:integration-check')->name('serviceability');
        });
        // Settings → Payment Gateway → Razorpay (credentials, on/off, Test/Live, connection test).
        Route::prefix('settings/payment-gateway/razorpay')->name('settings.payment-gateway.')->controller(PaymentGatewayController::class)->group(function () {
            Route::get('/', 'show')->name('razorpay');
            Route::middleware('throttle:integration-save')->group(function () {
                Route::put('/', 'update')->name('razorpay.update');
                Route::post('/enable', 'enable')->name('razorpay.enable');
                Route::post('/disable', 'disable')->name('razorpay.disable');
                Route::post('/mode', 'switchMode')->name('razorpay.mode');
            });
            Route::post('/test', 'testConnection')->middleware('throttle:integration-check')->name('razorpay.test');
        });
        // Settings → Authentication → Google Sign-In (customers only; credentials, on/off, registration, access, check).
        Route::prefix('settings/authentication/google')->name('settings.authentication.')->controller(GoogleSignInController::class)->group(function () {
            Route::get('/', 'show')->name('google');
            Route::middleware('throttle:integration-save')->group(function () {
                Route::put('/', 'update')->name('google.update');
                Route::post('/enable', 'enable')->name('google.enable');
                Route::post('/disable', 'disable')->name('google.disable');
                Route::post('/registration', 'registration')->name('google.registration');
                Route::post('/access', 'access')->name('google.access');
                Route::post('/verify', 'verify')->name('google.verify');
            });
        });
        Route::prefix('profile')->name('profile.')->controller(AdminProfileController::class)->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::put('/password', 'updatePassword')->middleware('throttle:password-check')->name('password');
            Route::put('/theme', 'updateTheme')->name('theme');
            Route::delete('/avatar', 'destroyAvatar')->name('avatar.destroy');
        });
    });

require __DIR__.'/auth.php';
