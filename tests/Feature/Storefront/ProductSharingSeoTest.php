<?php

namespace Tests\Feature\Storefront;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Product URLs, share metadata, share UI, structured data and the sitemap (Dec 2026 audit).
 * Production finding behind this: 3 of 12 products declared canonical/og:url values that 404, so links shared to
 * Instagram/Facebook/WhatsApp previewed a dead page; slugs held spaces and capitals; there were no twitter tags,
 * og:type was "website" and /sitemap.xml was a 404.
 */
class ProductSharingSeoTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->category = Category::create(['name' => 'Home', 'slug' => 'home-care', 'status' => 'active']);
    }

    private function product(string $slug, array $overrides = []): Product
    {
        $product = Product::create(array_merge([
            'category_id' => $this->category->id,
            'name' => 'Bamboo Steel Bottle',
            'slug' => $slug,
            'status' => 'active',
            'is_returnable' => false,
            'return_days' => 7,
            'short_description' => 'A reusable bottle.',
        ], $overrides));

        $this->variant($product, ['is_default' => true, 'sku' => 'BSB-'.uniqid()]);

        return $product;
    }

    private function variant(Product $product, array $overrides = []): ProductVariant
    {
        return $product->variants()->create(array_merge([
            'variant_name' => 'Variant',
            'enable_tiered_pricing' => false,
            'single_quantity' => 1,
            'single_price' => 249.00,
            'stock_quantity' => 10,
            'low_stock_quantity' => 5,
            'stock_status' => 'in_stock',
            'is_default' => false,
            'status' => 'active',
            'sort_order' => 0,
        ], $overrides));
    }

    // ---------- Canonical / og:url ----------

    public function test_canonical_pointing_to_a_missing_product_falls_back_to_the_products_own_url(): void
    {
        $this->product('bamboo-steel-bottle', ['canonical_url' => url('/products/bamboo-insulated-water-bottle-tea-infuser')]);
        $own = route('products.show', 'bamboo-steel-bottle');

        $this->get($own)->assertOk()
            ->assertSee('<link rel="canonical" href="'.$own.'" />', false)
            ->assertSee('<meta property="og:url" content="'.$own.'" />', false)
            ->assertDontSee('bamboo-insulated-water-bottle-tea-infuser');
    }

    public function test_canonical_to_another_site_or_scheme_is_ignored(): void
    {
        foreach (['https://evil.example/products/x', 'javascript:alert(1)', '/products/relative'] as $i => $bad) {
            $this->product('p-'.$i, ['canonical_url' => $bad]);
            $this->get(route('products.show', 'p-'.$i))->assertOk()
                ->assertSee('<link rel="canonical" href="'.route('products.show', 'p-'.$i).'" />', false);
        }
    }

    public function test_canonical_to_another_live_product_on_this_site_is_honoured(): void
    {
        $this->product('main-bottle', ['name' => 'Main']);
        $this->product('duplicate-bottle', ['canonical_url' => url('/products/main-bottle')]);

        $this->get(route('products.show', 'duplicate-bottle'))->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('products.show', 'main-bottle').'" />', false);
    }

    public function test_canonical_to_an_inactive_product_is_not_honoured(): void
    {
        $this->product('draft-bottle', ['status' => 'draft']);
        $this->product('live-bottle', ['canonical_url' => url('/products/draft-bottle')]);

        $this->get(route('products.show', 'live-bottle'))->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('products.show', 'live-bottle').'" />', false);
    }

    // ---------- Slugs ----------

    public function test_messy_slug_url_redirects_permanently_to_the_tidy_slug_and_keeps_the_query(): void
    {
        $product = $this->product('bamboo-steel-bottle');
        $variant = $this->variant($product, ['sku' => 'BSB-2']);

        $this->get('/products/Bamboo%20Steel%20Bottle?variant='.$variant->id)
            ->assertStatus(301)
            ->assertRedirect(route('products.show', 'bamboo-steel-bottle').'?variant='.$variant->id);
    }

    public function test_tidy_url_reaches_a_product_whose_stored_slug_is_still_messy(): void
    {
        $this->product('Bamboo Steel Bottle');

        $this->get('/products/bamboo-steel-bottle')
            ->assertStatus(301)
            ->assertRedirect(route('products.show', 'Bamboo Steel Bottle'));
        $this->get(route('products.show', 'Bamboo Steel Bottle'))->assertOk();
    }

    public function test_unknown_or_inactive_slugs_still_404(): void
    {
        $this->product('hidden-bottle', ['status' => 'inactive']);

        $this->get('/products/no-such-product')->assertNotFound();
        $this->get('/products/Hidden%20Bottle')->assertNotFound();
        $this->get('/products/hidden-bottle')->assertNotFound();
    }

    public function test_normalize_slugs_command_is_a_dry_run_unless_forced_and_skips_collisions(): void
    {
        $messy = $this->product('Bamboo Diary');
        $this->product('Stainless Steel Bottle');
        $this->product('stainless-steel-bottle');

        $this->artisan('products:normalize-slugs')->assertSuccessful();
        $this->assertSame('Bamboo Diary', $messy->fresh()->slug);

        $this->artisan('products:normalize-slugs --force')->assertSuccessful();
        $this->assertSame('bamboo-diary', $messy->fresh()->slug);
        $this->assertTrue(Product::where('slug', 'Stainless Steel Bottle')->exists(), 'collision must be skipped');
    }

    public function test_admin_slug_is_normalized_and_canonical_must_be_a_url(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $base = [
            'name' => 'Neem Comb',
            'category_id' => $this->category->id,
            'status' => 'active',
            'is_returnable' => 0,
            'is_featured' => 0,
            'is_latest' => 0,
            'is_best_seller' => 0,
        ];

        $this->actingAs($admin)->post(route('admin.catalog.products.store'), $base + ['slug' => 'Neem Comb Large'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Product::where('slug', 'neem-comb-large')->exists());

        $this->actingAs($admin)->post(route('admin.catalog.products.store'), $base + ['slug' => 'x', 'canonical_url' => 'not a url'])
            ->assertSessionHasErrors('canonical_url');
    }

    public function test_admin_editing_a_legacy_messy_slug_keeps_it_when_unchanged(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $product = $this->product('Old Messy Slug');

        $this->actingAs($admin)->put(route('admin.catalog.products.update', $product), [
            'name' => $product->name,
            'slug' => 'Old Messy Slug',
            'category_id' => $this->category->id,
            'status' => 'active',
            'is_returnable' => 0,
            'is_featured' => 0,
            'is_latest' => 0,
            'is_best_seller' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Old Messy Slug', $product->fresh()->slug);
    }

    // ---------- Social metadata ----------

    public function test_product_page_has_complete_absolute_social_metadata(): void
    {
        Storage::fake('public');
        $product = $this->product('bamboo-steel-bottle', ['meta_title' => 'Bamboo "Steel" <Bottle>']);
        $path = UploadedFile::fake()->image('b.jpg', 1200, 630)->store('variants', 'public');
        $product->variants()->first()->images()->create(['image' => $path, 'is_primary' => true, 'media_type' => 'image', 'sort_order' => 0]);

        $html = $this->get(route('products.show', 'bamboo-steel-bottle'))->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:type" content="product" />', $html);
        $this->assertStringContainsString('<meta property="og:site_name"', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image" />', $html);
        $this->assertStringContainsString('<meta name="twitter:title" content="Bamboo &quot;Steel&quot; &lt;Bottle&gt;" />', $html);
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="https?://[^"]+/variants/[^"]+" />#', $html);
        $this->assertMatchesRegularExpression('#<meta name="twitter:image" content="https?://#', $html);
        $this->assertStringContainsString('<meta property="og:description" content="A reusable bottle." />', $html);
    }

    public function test_pages_without_an_image_get_a_summary_card_and_website_type(): void
    {
        $html = $this->get(route('shop'))->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:type" content="website" />', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary" />', $html);
        $this->assertStringNotContainsString('og:image" content=""', $html);
    }

    // ---------- Structured data ----------

    public function test_structured_data_has_real_price_and_no_rating_without_approved_reviews(): void
    {
        $product = $this->product('bamboo-steel-bottle');
        $user = User::factory()->create();
        ProductReview::create(['product_id' => $product->id, 'user_id' => $user->id, 'rating' => 5, 'title' => 't', 'review' => 'r', 'status' => 'pending']);

        $html = $this->get(route('products.show', 'bamboo-steel-bottle'))->assertOk()->getContent();
        preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
        $ld = json_decode($m[1] ?? '', true);

        $this->assertSame('Product', $ld['@type']);
        $this->assertSame('249.00', $ld['offers']['price']);
        $this->assertSame('INR', $ld['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $ld['offers']['availability']);
        $this->assertArrayNotHasKey('aggregateRating', $ld);
    }

    public function test_structured_data_rating_comes_from_approved_reviews_and_cannot_break_out_of_the_script(): void
    {
        $product = $this->product('bamboo-steel-bottle', ['short_description' => 'Nice </script><script>alert(1)</script>']);
        foreach ([4, 5] as $rating) {
            ProductReview::create(['product_id' => $product->id, 'user_id' => User::factory()->create()->id, 'rating' => $rating, 'title' => 't', 'review' => 'r', 'status' => 'approved']);
        }

        $html = $this->get(route('products.show', 'bamboo-steel-bottle'))->assertOk()->getContent();
        preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
        $ld = json_decode($m[1] ?? '', true);

        $this->assertSame(2, $ld['aggregateRating']['reviewCount']);
        $this->assertSame('4.5', $ld['aggregateRating']['ratingValue']);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    // ---------- Share UI ----------

    public function test_share_buttons_render_on_product_page_and_shop_cards_with_the_script(): void
    {
        $this->product('bamboo-steel-bottle');

        $this->get(route('products.show', 'bamboo-steel-bottle'))->assertOk()
            ->assertSee('data-share-open', false)
            ->assertSee('data-share-url="'.route('products.show', 'bamboo-steel-bottle').'"', false)
            ->assertSee('data-share-variant-input="#add-to-cart-variant-id"', false)
            ->assertSee('js/share.js', false);

        $this->get(route('shop'))->assertOk()
            ->assertSee('aria-label="Share Bamboo Steel Bottle"', false)
            ->assertSee('js/share.js', false);

        $this->get(route('category.show', 'home-care'))->assertOk()->assertSee('data-share-open', false);
    }

    public function test_share_script_has_no_fake_instagram_or_youtube_buttons_and_no_third_party_scripts(): void
    {
        $js = file_get_contents(public_path('js/share.js'));

        $this->assertStringNotContainsString('instagram.com', $js);
        $this->assertStringNotContainsString('youtube.com', $js);
        $this->assertStringContainsString('encodeURIComponent', $js);
        $this->assertStringContainsString('navigator.share', $js);
        $this->assertStringNotContainsString('<script', $js);
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString('.share-dialog {', $css);
        $this->assertStringContainsString('.share-dialog {', file_get_contents(public_path('scss/components/_storefront-offers.scss')));
    }

    // ---------- Sitemap / robots ----------

    public function test_sitemap_lists_only_public_urls(): void
    {
        $this->product('bamboo-steel-bottle');
        $this->product('draft-thing', ['status' => 'draft']);
        $blogCategory = BlogCategory::create(['name' => 'News', 'slug' => 'news', 'status' => 'active']);
        Blog::create(['blog_category_id' => $blogCategory->id, 'title' => 'Live', 'slug' => 'live-post', 'content' => 'x', 'status' => 'published', 'published_at' => now()->subDay()]);
        Blog::create(['blog_category_id' => $blogCategory->id, 'title' => 'Draft', 'slug' => 'draft-post', 'content' => 'x', 'status' => 'draft']);

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = $response->getContent();

        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<loc>'.route('products.show', 'bamboo-steel-bottle').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('category.show', 'home-care').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('singleblog', 'live-post').'</loc>', $xml);
        foreach (['draft-thing', 'draft-post', '/admin', '/checkout', '/orders', 'shopping-cart', 'user-dashboard', 'wishlist'] as $private) {
            $this->assertStringNotContainsString($private, $xml);
        }
    }

    public function test_sitemap_uses_the_canonical_host_when_configured(): void
    {
        config(['app.canonical_host' => 'cleannorganics.com']);
        $this->product('bamboo-steel-bottle');

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>https://cleannorganics.com/products/bamboo-steel-bottle</loc>', $xml);
        $this->assertDoesNotMatchRegularExpression('#<loc>(?!https://cleannorganics\.com)#', $xml);
    }

    public function test_robots_txt_points_to_the_sitemap_and_keeps_the_store_crawlable(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('Sitemap: https://cleannorganics.com/sitemap.xml', $robots);
        $this->assertStringContainsString('Disallow: /admin/', $robots);
        $this->assertDoesNotMatchRegularExpression('#^Disallow: /\s*$#m', $robots);
    }

    /** Live finding: the sitemap listed /page/privacy-policy and six others, which only redirect. */
    public function test_sitemap_lists_the_final_address_of_cms_pages(): void
    {
        Page::create(['title' => 'Privacy', 'slug' => 'privacy-policy', 'content' => 'x', 'status' => 'active']);
        Page::create(['title' => 'Careers', 'slug' => 'careers', 'content' => 'x', 'status' => 'active']);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>'.url('/privacy-policy').'</loc>', $xml);
        $this->assertStringNotContainsString('/page/privacy-policy', $xml);
        $this->assertStringContainsString('<loc>'.url('/page/careers').'</loc>', $xml);
    }
}
