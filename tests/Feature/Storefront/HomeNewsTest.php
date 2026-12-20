<?php

namespace Tests\Feature\Storefront;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Literal relative "/" URL (not route()) — see HomeTest for why: APP_URL
 * points at a XAMPP subdirectory in this env.
 */
class HomeNewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.newsdata.key' => 'test-key']);
        Cache::flush();
    }

    private function successResponse(array $overrides = []): array
    {
        return [
            'status' => 'success',
            'results' => [array_merge([
                'title' => 'Zero-waste living gains popularity in cities',
                'link' => 'https://example.com/zero-waste-cities',
                'description' => 'A report on zero-waste and sustainable urban living.',
                'image_url' => 'https://example.com/zero-waste.jpg',
                'pubDate' => now()->subHours(3)->format('Y-m-d H:i:s'),
                'source_name' => 'Example Green News',
                'category' => ['environment'],
            ], $overrides)],
        ];
    }

    public function test_homepage_renders_real_news_article(): void
    {
        Http::fake(['newsdata.io/*' => Http::response($this->successResponse(), 200)]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Zero-waste living gains popularity in cities');
        $response->assertSee('Example Green News');
    }

    public function test_external_article_link_opens_in_new_tab_with_safe_rel(): void
    {
        Http::fake(['newsdata.io/*' => Http::response($this->successResponse(), 200)]);

        $response = $this->get('/');

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('href="https://example.com/zero-waste-cities" class="blog-title', $content);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $content);
    }

    public function test_real_image_and_relative_time_are_rendered(): void
    {
        Http::fake(['newsdata.io/*' => Http::response($this->successResponse(), 200)]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('https://example.com/zero-waste.jpg', false);
        $response->assertSee('3 hours ago');
    }

    /**
     * The old fallback was three hardcoded template cards with Latin placeholder
     * text ("Curabitur porttitor…") that reached production. When the external
     * feed has nothing, the section now shows the store's own published blog
     * posts, and is hidden entirely when there are none — never placeholders.
     */
    public function test_first_ever_api_failure_shows_real_blog_posts_or_hides_the_section_never_placeholders(): void
    {
        Http::fake(['newsdata.io/*' => Http::response([], 500)]);

        $this->get('/')->assertOk()->assertDontSee('Curabitur')->assertDontSee('Latest News');

        $category = BlogCategory::create(['name' => 'Eco', 'slug' => 'eco-'.uniqid(), 'status' => 'active']);
        Blog::create([
            'blog_category_id' => $category->id, 'title' => 'Our Own Published Post', 'slug' => 'our-own-published-post',
            'short_description' => 'Short.', 'content' => '<p>Body</p>', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);

        $this->get('/')->assertOk()->assertSee('Latest News')->assertSee('Our Own Published Post')->assertDontSee('Curabitur');
    }

    public function test_malformed_api_response_does_not_break_homepage(): void
    {
        Http::fake(['newsdata.io/*' => Http::response('not json', 200)]);

        $this->get('/')->assertOk();
    }

    public function test_stale_cache_is_preferred_over_static_fallback_on_api_failure(): void
    {
        Http::fake(['newsdata.io/*' => Http::response($this->successResponse(), 200)]);
        $this->get('/'); // populates fresh + stale cache

        $this->travel(25)->hours();

        Http::fake(['newsdata.io/*' => Http::response([], 500)]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Zero-waste living gains popularity in cities');
        $response->assertDontSee('Curabitur porttitor orci eget neque accumsan venenatis');
    }

    public function test_news_section_does_not_affect_unrelated_homepage_sections(): void
    {
        Http::fake(['newsdata.io/*' => Http::response($this->successResponse(), 200)]);

        $category = Category::create([
            'name' => 'News Regression Category',
            'slug' => 'news-regression-category',
            'status' => 'active',
        ]);

        // Product sections appear only when they have a product to show.
        $product = Product::create(['category_id' => $category->id, 'name' => 'Real Popular', 'slug' => 'real-popular', 'status' => 'active', 'is_returnable' => false, 'return_days' => 7, 'is_featured' => true]);
        $product->variants()->create(['variant_name' => 'One', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 50, 'stock_quantity' => 5, 'low_stock_quantity' => 1, 'stock_status' => 'in_stock', 'is_default' => true, 'status' => 'active', 'sort_order' => 0]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('News Regression Category');
        $response->assertSee('Shop by category');
        $response->assertSee('Real Popular');
        $response->assertSee('Popular products');
        $response->assertSee('Featured Products');
    }
}
