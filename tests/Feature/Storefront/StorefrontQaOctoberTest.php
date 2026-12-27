<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\HomeBanner;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regressions for the Oct 2026 storefront QA pass: header heart divider, independent header/footer logos, FAQ image,
 * Shop sidebar (sale list, promo banner, price filter, mobile drawer), template leftovers, panels/back-cache, wishlist
 * for guests. Literal paths, not route() (APP_URL points at a sub-folder locally).
 */
class StorefrontQaOctoberTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'superadmin']);
    }

    private function product(string $name, array $variant = [], ?Category $category = null): Product
    {
        $category ??= Category::create(['name' => 'Home', 'slug' => 'home-'.uniqid(), 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => $name, 'slug' => Str::slug($name).'-'.uniqid(),
            'status' => 'active', 'is_returnable' => false, 'return_days' => 7, 'is_best_seller' => true,
        ]);
        $product->variants()->create(array_merge([
            'variant_name' => 'One', 'sku' => 'SKU-'.uniqid(), 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 100,
            'stock_quantity' => 10, 'low_stock_quantity' => 2, 'stock_status' => 'in_stock', 'is_default' => true, 'status' => 'active', 'sort_order' => 0,
        ], $variant));

        return $product;
    }

    private function css(): string
    {
        return file_get_contents(public_path('css/style.css'));
    }

    private function saveGeneral(array $data)
    {
        return $this->actingAs($this->admin())->put('/admin/settings/general', array_merge([
            'site_name' => 'Cleann Organics', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'language' => 'en',
        ], $data));
    }

    // ------------------------------------------------------------------ R1 header heart

    public function test_the_template_divider_no_longer_draws_a_line_beside_the_wishlist_heart(): void
    {
        $this->assertDoesNotMatchRegularExpression('/\.header__cart-item a \{[^}]*border-right: 1px solid/', $this->css());
        $this->assertStringNotContainsString('border-right: 1px solid color(gray-2)', file_get_contents(public_path('scss/layout/_header.scss')));

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="fav[^"]*"[^>]*aria-label="Wishlist/', $html);
        $this->assertMatchesRegularExpression('/class="fav[^>]*>\s*<svg[^>]*stroke="currentColor"/', $html);
    }

    // ------------------------------------------------------------------ R2 logos

    public function test_header_and_footer_logos_are_independent_and_fall_back_to_the_default_logo(): void
    {
        Storage::fake('public');
        // The visible page only: the structured data for search engines names the logo too.
        $visible = fn () => preg_replace('#<script type="application/ld\+json">.*?</script>#s', '', $this->get('/')->getContent());

        $this->saveGeneral(['logo' => UploadedFile::fake()->image('default.png', 800, 200)])->assertSessionHasNoErrors();
        $default = Setting::group('general')['logo'];

        $html = $visible();
        $this->assertSame(2, substr_count($html, Storage::url($default)), 'both slots use the default logo');
        $this->assertStringNotContainsString('footer__brand-info-logo--own', $html);

        $this->saveGeneral(['header_logo' => UploadedFile::fake()->image('header.png', 800, 200)])->assertSessionHasNoErrors();
        $header = Setting::group('general')['header_logo'];

        $html = $visible();
        $this->assertSame(1, substr_count($html, Storage::url($header)), 'only the header uses the header logo');
        $this->assertSame(1, substr_count($html, Storage::url($default)), 'the footer keeps the default logo');

        $this->saveGeneral(['footer_logo' => UploadedFile::fake()->image('footer.png', 800, 200)])->assertSessionHasNoErrors();
        $html = $visible();
        $this->assertStringContainsString(Storage::url(Setting::group('general')['footer_logo']), $html);
        $this->assertStringContainsString('footer__brand-info-logo--own', $html);
        $this->assertStringContainsString(Storage::url($header), $html, 'replacing the footer logo leaves the header alone');
    }

    public function test_replacing_and_removing_a_logo_cleans_up_files_and_falls_back(): void
    {
        Storage::fake('public');
        $this->saveGeneral(['header_logo' => UploadedFile::fake()->image('a.png', 800, 200)]);
        $first = Setting::group('general')['header_logo'];

        $this->saveGeneral(['header_logo' => UploadedFile::fake()->image('b.png', 800, 200)]);
        $second = Setting::group('general')['header_logo'];
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->saveGeneral(['remove_header_logo' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(Setting::group('general')['header_logo']);
        Storage::disk('public')->assertMissing($second);
        $this->get('/')->assertSee('images/vertical-logo.jpeg', false);
    }

    public function test_logo_uploads_reject_disguised_and_out_of_range_files_and_keep_the_current_logo(): void
    {
        Storage::fake('public');
        $this->saveGeneral(['header_logo' => UploadedFile::fake()->image('ok.png', 800, 200)]);
        $kept = Setting::group('general')['header_logo'];

        $svg = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->saveGeneral(['header_logo' => $svg])->assertSessionHasErrors('header_logo');
        $this->saveGeneral(['header_logo' => UploadedFile::fake()->image('tiny.png', 20, 10)])->assertSessionHasErrors('header_logo');

        $this->assertSame($kept, Setting::group('general')['header_logo']);
        Storage::disk('public')->assertExists($kept);
    }

    public function test_images_too_large_to_decode_safely_are_refused_before_processing(): void
    {
        Storage::fake('public');

        $this->saveGeneral(['header_logo' => UploadedFile::fake()->image('huge.png', 4500, 1200)])->assertSessionHasErrors('header_logo');
        $this->saveGeneral(['faq_image' => UploadedFile::fake()->image('huge.jpg', 4200, 4200)])->assertSessionHasErrors('faq_image');
    }

    public function test_oversized_logos_are_scaled_down_without_distortion(): void
    {
        Storage::fake('public');
        $this->saveGeneral(['header_logo' => UploadedFile::fake()->image('big.jpg', 4000, 1000)])->assertSessionHasNoErrors();

        [$w, $h] = getimagesize(Storage::disk('public')->path(Setting::group('general')['header_logo']));
        $this->assertSame(1200, $w);
        $this->assertSame(300, $h); // 4:1 kept
    }

    // ------------------------------------------------------------------ R6 FAQ image

    public function test_faq_image_is_admin_managed_in_a_fixed_frame_with_a_fallback(): void
    {
        Storage::fake('public');

        $html = $this->get('/faq')->assertOk()->getContent();
        $this->assertStringContainsString('images/banner/banner-lg-09.png', $html);
        $this->assertStringContainsString('class="faq__img-frame"', $html);
        $this->assertStringContainsString('width="800" height="1000"', $html);

        $this->saveGeneral(['faq_image' => UploadedFile::fake()->image('faq.jpg', 1200, 800)])->assertSessionHasNoErrors();
        $this->get('/faq')->assertSee(Storage::url(Setting::group('general')['faq_image']), false)->assertDontSee('banner-lg-09.png', false);

        $this->saveGeneral(['remove_faq_image' => '1']);
        $this->get('/faq')->assertSee('images/banner/banner-lg-09.png', false);
        $this->assertStringContainsString('.faq__img-frame img { display: block; width: 100%; height: 100%; object-fit: cover;', $this->css());
    }

    // ------------------------------------------------------------------ R7 shop

    public function test_sale_products_lists_only_genuinely_discounted_priced_products(): void
    {
        $this->product('Plain Bottle');
        $this->product('Unpriced Thing', ['single_price' => null]);
        $this->product('Discounted Jug', ['single_price' => 189, 'mrp' => 399, 'mrp_enabled' => true]);

        $sale = $this->get('/shop')->assertOk()->viewData('saleProducts');

        $this->assertSame(['Discounted Jug'], $sale->pluck('name')->all());
    }

    public function test_sale_products_widget_is_hidden_when_nothing_is_on_sale(): void
    {
        $this->product('Plain Bottle');

        $this->get('/shop')->assertOk()->assertDontSee('Sale Products')->assertDontSee('Price unavailable');
    }

    public function test_shop_promo_banner_is_admin_managed_and_hidden_when_absent(): void
    {
        Storage::fake('public');
        $this->get('/shop')->assertDontSee('shop-promo__frame', false);

        $this->actingAs($this->admin())->post('/admin/cms/banners', [
            'section' => 'shop_promo', 'title' => 'Monsoon picks', 'image' => UploadedFile::fake()->image('promo.jpg', 624, 590),
            'link_type' => 'url', 'link_url' => '/shop?tag=monsoon', 'status' => 'active', 'alt_text' => 'Monsoon picks',
        ])->assertSessionHasNoErrors();

        $html = $this->get('/shop')->getContent();
        $this->assertStringContainsString('shop-promo__frame', $html);
        $this->assertStringContainsString('href="/shop?tag=monsoon"', $html);
        $this->assertStringContainsString('alt="Monsoon picks"', $html);

        HomeBanner::query()->update(['status' => 'inactive']);
        $this->get('/shop')->assertDontSee('shop-promo__frame', false);
    }

    public function test_banner_links_refuse_protocol_relative_and_script_urls(): void
    {
        Storage::fake('public');
        foreach (['//evil.example/x', '/\evil.example/x', 'javascript:alert(1)'] as $url) {
            $this->actingAs($this->admin())->post('/admin/cms/banners', [
                'section' => 'shop_promo', 'image' => UploadedFile::fake()->image('p.jpg', 624, 590),
                'link_type' => 'url', 'link_url' => $url, 'status' => 'active',
            ])->assertSessionHasErrors('link_url');
        }
    }

    public function test_price_filter_ignores_invalid_values_and_swaps_an_inverted_range(): void
    {
        $this->product('Cheap One', ['single_price' => 40]);
        $this->product('Pricey One', ['single_price' => 400]);

        $this->get('/shop?min_price=abc&max_price=-5')->assertSee('Cheap One')->assertSee('Pricey One')->assertDontSee('NaN');
        $this->get('/shop?min_price[]=1')->assertOk()->assertSee('Cheap One');

        $response = $this->get('/shop?min_price=500&max_price=100');
        $response->assertSee('Pricey One')->assertDontSee('Cheap One');
        $this->assertSame(['min' => 100.0, 'max' => 500.0], $response->viewData('priceFilter'));
    }

    public function test_array_shaped_query_parameters_never_crash_the_shop(): void
    {
        $this->product('Cheap One', ['single_price' => 40]);

        foreach (['search[]=a', 'tag[]=a', 'category[]=a', 'sort[]=a', 'rating[]=a', 'max_price[]=1', 'page[]=1'] as $query) {
            $this->get('/shop?'.$query)->assertOk();
        }
    }

    public function test_shop_links_the_slider_stylesheet_and_offers_a_mobile_filter_drawer_and_clear_filters(): void
    {
        $this->product('Cheap One', ['single_price' => 40]);

        $html = $this->get('/shop?max_price=50')->assertOk()->getContent();

        $this->assertStringContainsString('lib/css/nouislider.min.css', $html);
        $this->assertStringContainsString('data-panel-open="filter"', $html);
        $this->assertStringContainsString('aria-controls="shop-filters"', $html);
        $this->assertStringContainsString('data-panel-close aria-label="Close filters"', $html);
        $this->assertStringContainsString('Clear all filters (1)', $html);
        $this->assertStringNotContainsString('data-bs-parent="#shop"', $html);
    }

    // ------------------------------------------------------------------ template leftovers

    public function test_no_storefront_page_carries_the_template_purchase_button_or_a_premature_body_close(): void
    {
        foreach (['/', '/shop', '/faq', '/aboutus', '/contact', '/bloglist', '/sign-in', '/create-account', '/shopping-cart'] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertStringNotContainsString('templatecookie-btn', $html, $url);
            $this->assertStringNotContainsString('envato.market', $html, $url);
            $this->assertSame(1, substr_count($html, '</body>'), $url);
        }
    }

    // ------------------------------------------------------------------ R5 panels / back-cache / wishlist

    public function test_panel_controller_handles_back_cache_scroll_lock_and_has_no_duplicate_filter_handlers(): void
    {
        $js = file_get_contents(public_path('js/main.js'));

        $this->assertStringContainsString("window.addEventListener('pageshow'", $js);
        $this->assertStringContainsString("document.documentElement.classList.add('panel-lock')", $js);
        $this->assertStringNotContainsString("document.querySelector('.filter__sidebar')", $js);
        $this->assertSame(0, substr_count($js, "querySelector('button.filter')"));
        $this->assertStringContainsString('html.panel-lock, html.panel-lock body { overflow: hidden; }', $this->css());
    }

    public function test_mini_cart_endpoint_returns_json_for_the_back_cache_refresh(): void
    {
        $this->get('/', ['Accept' => 'text/html'])->assertSee('data-refresh-url=', false);

        $this->getJson('/cart/mini')->assertOk()->assertJsonStructure(['itemCount', 'subtotal', 'miniCartHtml'])->assertHeader('Cache-Control');
    }

    public function test_guest_wishlist_hearts_carry_the_sign_in_url_and_the_script_follows_it(): void
    {
        $this->product('Heart Me');

        $this->get('/shop')->assertSee('data-login-url=', false);
        $this->assertStringContainsString('response.status === 401', file_get_contents(public_path('js/wishlist.js')));

        $this->actingAs(User::factory()->create(['role' => 'customer']))->get('/shop')->assertDontSee('data-login-url=', false);
    }

    public function test_cart_and_wishlist_messages_render_on_screen_as_text(): void
    {
        foreach (['cart.js', 'wishlist.js'] as $file) {
            $js = file_get_contents(public_path('js/'.$file));
            $this->assertStringContainsString("wrapper.className = 'site-notice'", $js, $file);
            $this->assertStringContainsString('document.createTextNode(message)', $js, $file);
            $this->assertStringNotContainsString('message +', $js, $file);
        }
    }

    public function test_product_page_free_shipping_line_follows_the_real_threshold(): void
    {
        $product = $this->product('Shipping Check');

        $this->get('/products/'.$product->slug)->assertSee('Free shipping on orders of ₹499 or more')->assertDontSee('Free shipping on all your order');
    }
}
