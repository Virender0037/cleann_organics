<?php

namespace App\Providers;

use App\Listeners\MergeGuestCartOnLogin;
use App\Models\Category;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Auth\Google\GoogleAccountService;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Services\Payment\RazorpayConfig;
use App\Services\Storefront\CartService;
use App\Services\Storefront\ProductCatalogService;
use App\Services\Storefront\StorefrontSettings;
use App\Services\Storefront\VoucherService;
use App\Services\Storefront\WishlistService;
use App\Support\AdminAlerts;
use App\Support\StoreTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Singleton, not the CartService default of resolve-fresh: product
        // cards call WishlistService::isWishlisted() once per card (shop
        // grid, related products), and its internal once()-memoized id
        // lookup only avoids N+1 if every call in the request shares the
        // same instance — a fresh instance per app() call would re-run the
        // query once per card.
        $this->app->singleton(WishlistService::class);
        $this->app->singleton(StorefrontSettings::class);
        // One read of the Razorpay settings row per request (reset between requests and queue jobs).
        $this->app->scoped(RazorpayConfig::class);
        $this->app->scoped(GoogleSignInConfig::class); // same, for the Google Sign-In settings row
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('pagination::bootstrap-5');

        // $order->created_at->inStoreTime()->format(...): stored times are UTC, people read them in the shop's timezone.
        $inStoreTime = function () {
            /** @var CarbonInterface $this */
            return $this->copy()->setTimezone(StoreTime::zone());
        };
        Carbon::macro('inStoreTime', $inStoreTime);
        CarbonImmutable::macro('inStoreTime', $inStoreTime);

        View::composer('admin.partials.topbar', function ($view) {
            $view->with('alerts', AdminAlerts::all());
        });

        // Public product/blog search (`?search=` on /shop, /category/{slug}, /bloglist). Only requests that actually
        // carry a search term count, so browsing, filtering and pagination are never limited. 120/min per IP is far
        // above what a person types, while still capping scripted LIKE-query floods; shared (carrier-NAT) IPs fit.
        RateLimiter::for('storefront-search', function (Request $request) {
            return $request->filled('search')
                ? Limit::perMinute(120)->by('search:'.$request->ip())
                : Limit::none();
        });

        // Search-box suggestions: one request per pause in typing, so a fast typist stays far below this.
        RateLimiter::for('search-suggest', fn (Request $request) => Limit::perMinute(90)->by('suggest:'.$request->ip()));

        // Google Sign-In start and callback. One sign-in uses one of each, so 30/min per IP leaves room for shared
        // (carrier-NAT) addresses while stopping scripted floods.
        RateLimiter::for('google-sign-in', fn (Request $request) => Limit::perMinute(30)
            ->by('google:'.$request->route()?->getName().':'.$request->ip())
            ->response(fn () => redirect()->route('sign-in')->with('error', 'Too many Google sign-in attempts. Please wait a minute and try again.')));

        // Shared once per request (not per include) across the storefront's
        // header/footer, which both render on every page — cached across
        // requests via Setting::cached(), invalidated on admin save via
        // Setting::forget() in SettingController::updateGeneral().
        View::composer(
            ['components.layouts.header', 'components.layouts.footer'],
            function ($view) {
                $view->with('generalSettings', Setting::cached('general'));
            }
        );

        // SEO settings fallback (og:image, meta description) used by every
        // storefront page's <head> — same caching approach as above,
        // invalidated on admin save via Setting::forget() in
        // SettingController::updateSeo().
        View::composer(
            'components.layouts.header',
            function ($view) {
                $view->with('seoSettings', Setting::cached('seo'));
            }
        );

        // Mini-cart data for the header, shared on every page (the header
        // renders everywhere). CartService is resolved fresh per composer
        // call — cheap for an empty cart (session-only read for guests, a
        // single query for authenticated users) — and never cached
        // globally, since it's inherently per-visitor.
        View::composer(
            'components.layouts.header',
            function ($view) {
                $cart = app(CartService::class);
                $view->with('cartLines', $cart->lines());
                $view->with('cartSubtotal', $cart->subtotal());
                $view->with('cartItemCount', $count = $cart->itemCount());
                request()->attributes->set('storefront.cart-count', $count); // the phone tab bar in the footer shows the same number
            }
        );

        // Guest -> authenticated cart merge. Fires for both login and
        // registration (RegisteredUserController also calls Auth::login()),
        // so this single listener covers Phase G section 5 without any
        // change to Breeze's own controllers.
        Event::listen(Login::class, MergeGuestCartOnLogin::class);

        // A reset by email is how the owner of an address takes back an account someone else registered with it. That
        // person may have connected their own Google account, so the reset drops the link too; the owner can connect
        // theirs again with the new password.
        Event::listen(PasswordReset::class, fn (PasswordReset $event) => app(GoogleAccountService::class)->unlink($event->user));

        // Header wishlist count (Phase H) — 0 for guests, one COUNT query
        // for an authenticated customer, shared via the singleton above so
        // this and any product-card on the same page hit the database once.
        View::composer(
            'components.layouts.header',
            function ($view) {
                $view->with('wishlistCount', app(WishlistService::class)->count());
                $view->with('navCategories', app(ProductCatalogService::class)->navCategories(request()));
            }
        );

        // Footer "Categories" column (storefront real-data integration) —
        // real active categories replacing the old hardcoded 4-item list,
        // same active()/ordered() rule the Shop sidebar already uses. One
        // bounded, indexed query per page load via this composer, same cost
        // class as the wishlist count above; not cached like generalSettings
        // since categories change far less often than they're read anyway
        // and this keeps the same pattern simple.
        View::composer(
            'components.layouts.footer',
            function ($view) {
                $view->with('footerCategories', Category::query()->active()->ordered()->limit(4)->get());
            }
        );

        // Earned voucher (₹999+ offer): issued when an order first reaches
        // "delivered", through ANY path that saves the model (the admin
        // status action today, a courier webhook later). VoucherService is
        // idempotent, so a repeated save can never issue a second voucher.
        Order::updated(function (Order $order) {
            if ($order->wasChanged('order_status') && $order->order_status === 'delivered') {
                app(VoucherService::class)->issueForDeliveredOrder($order);
            }
        });
    }
}
