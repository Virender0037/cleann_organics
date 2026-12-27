<?php

namespace Tests\Feature\Storefront;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\SlugRedirect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlugHistoryAndHomeSeoTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Bottles', 'slug' => 'bottles', 'status' => 'active']);
    }

    private function product(string $slug, string $status = 'active'): Product
    {
        return Product::create(['name' => $slug, 'slug' => $slug, 'category_id' => $this->category->id, 'status' => $status]);
    }

    public function test_a_renamed_product_redirects_in_one_step_however_often_it_was_renamed(): void
    {
        $product = $this->product('first-name');
        $product->update(['slug' => 'second-name']);
        $product->update(['slug' => 'third-name']);

        foreach (['first-name', 'second-name'] as $old) {
            $this->get("/products/$old?utm=x&variant=7")->assertStatus(301)->assertRedirect(url('/products/third-name?utm=x&variant=7'));
        }
        $this->get('/products/third-name')->assertOk();
    }

    public function test_renaming_back_makes_no_loop_and_a_reused_address_belongs_to_the_new_owner(): void
    {
        $product = $this->product('alpha');
        $product->update(['slug' => 'beta']);
        $product->update(['slug' => 'alpha']);
        $this->get('/products/alpha')->assertOk();
        $this->get('/products/beta')->assertRedirect(url('/products/alpha'));

        $other = $this->product('beta');
        $this->get('/products/beta')->assertOk()->assertSee($other->name);
    }

    public function test_a_change_of_capitals_only_keeps_its_redirect(): void
    {
        $product = $this->product('Bamboo-Diary');
        $product->update(['slug' => 'bamboo-diary']);
        $this->assertDatabaseHas('slug_redirects', ['old_slug' => 'Bamboo-Diary', 'target_id' => $product->id]);
        $this->get('/products/Bamboo-Diary')->assertStatus(301)->assertRedirect(url('/products/bamboo-diary'));
    }

    public function test_redirects_never_reveal_a_hidden_record(): void
    {
        $product = $this->product('old');
        $product->update(['slug' => 'new', 'status' => 'inactive']);
        $this->get('/products/old')->assertNotFound();
    }

    public function test_categories_and_blog_posts_redirect_too(): void
    {
        $this->category->update(['slug' => 'steel-bottles']);
        $this->get('/category/bottles')->assertStatus(301)->assertRedirect(url('/category/steel-bottles'));

        $blog = Blog::forceCreate(['title' => 'Post', 'slug' => 'Old Post', 'content' => 'x', 'status' => 'published', 'published_at' => now()->subDay(),
            'blog_category_id' => BlogCategory::create(['name' => 'C', 'slug' => 'c', 'status' => 'active'])->id, 'user_id' => User::factory()->create()->id]);
        $blog->update(['slug' => 'new-post']);
        $this->get('/singleblog/Old%20Post')->assertStatus(301)->assertRedirect(url('/singleblog/new-post'));
        $this->get('/singleblog/nothing')->assertNotFound();
    }

    public function test_the_command_covers_all_types_reports_clashes_and_writes_nothing_without_force(): void
    {
        $this->product('Bamboo Diary');
        $first = $this->product('Steel Bottle');
        $second = $this->product('Steel_Bottle');
        $this->category->update(['slug' => 'Zero-Waste-Gifts']);
        SlugRedirect::query()->delete();
        $report = tempnam(sys_get_temp_dir(), 'slug');

        $this->artisan('products:normalize-slugs', ['--report' => $report])->assertSuccessful();
        $this->assertDatabaseCount('slug_redirects', 0);
        $csv = file_get_contents($report);
        unlink($report);
        $this->assertStringContainsString('category,'.$this->category->id.',Zero-Waste-Gifts,zero-waste-gifts,"would update"', $csv);
        $this->assertStringContainsString('SKIPPED: already used by product '.$first->id, $csv);

        $this->artisan('products:normalize-slugs --force')->assertSuccessful();
        $this->assertSame('steel-bottle', $first->fresh()->slug);
        $this->assertSame('Steel_Bottle', $second->fresh()->slug);
        $this->get('/products/Bamboo%20Diary')->assertStatus(301)->assertRedirect(url('/products/bamboo-diary'));
        $this->get('/category/Zero-Waste-Gifts')->assertStatus(301);
    }

    public function test_homepage_metadata_uses_facts_and_the_admin_text_wins(): void
    {
        config(['app.canonical_host' => 'cleannorganics.com']);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="https://cleannorganics.com', $html);
        $this->assertStringContainsString('<meta name="description" content="Shop online at Cleann Organics: Bottles. Free shipping on orders of ₹499', $html);
        $this->assertDoesNotMatchRegularExpression('/og:description" content=""/', $html);

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $found);
        $types = array_map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR)['@type'], $found[1]);
        $this->assertSame(['Organization', 'WebSite'], $types);

        Setting::setMany('seo', ['meta_title' => 'My title', 'meta_description' => 'My words']);
        Setting::forget('seo');
        $this->get('/')->assertSee('<title>My title</title>', false)->assertSee('content="My words"', false);
    }

    public function test_every_public_page_describes_itself_and_private_ones_stay_out_of_search_engines(): void
    {
        $category = Category::create(['name' => 'Care', 'slug' => 'care', 'status' => 'active']);
        $product = Product::create(['name' => 'Soap </script>', 'slug' => 'soap', 'category_id' => $category->id, 'status' => 'active']);
        $blogCategory = BlogCategory::create(['name' => 'C', 'slug' => 'c', 'status' => 'active']);
        Blog::forceCreate(['title' => 'Drying bamboo', 'slug' => 'drying-bamboo', 'short_description' => 'How to do it', 'content' => 'x', 'status' => 'published', 'published_at' => now()->subDay(), 'blog_category_id' => $blogCategory->id, 'user_id' => User::factory()->create()->id]);

        foreach (['/shop' => 'Shop', '/category/care' => 'Care', '/products/soap' => 'Soap', '/singleblog/drying-bamboo' => 'Drying bamboo', '/bloglist' => 'Blog', '/faq' => 'FAQ'] as $url => $last) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('~<link rel="canonical" href="[^"]+'.preg_quote($url).'"~', $html, $url);
            $this->assertSame(1, substr_count($html, '<h1'), $url);
            preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $found);
            $trail = collect($found[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR))->firstWhere('@type', 'BreadcrumbList');
            $this->assertStringContainsString($last, end($trail['itemListElement'])['name'], $url);
        }

        $this->get('/singleblog/drying-bamboo')->assertSee('How to do it')->assertSee('"BlogPosting"', false)->assertSee('property="og:type" content="article"', false);

        foreach (['/shop?search=soap', '/shopping-cart', '/sign-in', '/create-account', '/forgot-password'] as $url) {
            $this->get($url)->assertSee('name="robots" content="noindex', false);
        }
    }
}
