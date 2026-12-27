<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\ContentVersion;
use App\Models\Faq;
use App\Models\HomeBanner;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductRelation;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

class ContentAndRelationsTest extends TestCase
{
    use MakesOrders;
    use RefreshDatabase;

    private function page(): Page
    {
        return Page::create(['title' => 'Shipping Policy', 'slug' => 'shipping-policy', 'content' => 'Live text', 'status' => 'active']);
    }

    // ---- Drafts, preview, history ----------------------------------------

    public function test_a_draft_is_seen_only_in_the_preview_until_it_is_published(): void
    {
        $page = $this->page();
        $this->actingAs($this->admin('Asha'));
        $form = ['title' => 'Shipping Policy', 'slug' => 'shipping-policy', 'content' => 'Draft text', 'status' => 'active'];

        $this->put(route('admin.cms.pages.update', $page), $form + ['save' => 'draft'])->assertRedirect(route('admin.cms.pages.edit', $page));
        $this->get('/shipping-policy')->assertSee('Live text')->assertDontSee('Draft text');
        $this->get(route('admin.cms.pages.edit', $page))->assertSee('Draft text')->assertSee('Publish draft')->assertSee('unpublished draft');
        $this->get(route('admin.cms.pages.preview', $page))->assertOk()->assertSee('Draft text')->assertSee('Only staff can see this page')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->put(route('admin.cms.pages.update', $page), $form)->assertRedirect(route('admin.cms.pages.index'));
        $this->get('/shipping-policy')->assertSee('Draft text')->assertDontSee('Only staff can see this page');
        $this->assertSame(0, ContentVersion::where('is_draft', true)->count());
        $this->assertTrue(ActivityLog::where('module', 'content')->where('actor_name', 'Asha')->exists());
    }

    public function test_an_old_version_comes_back_as_a_draft_with_its_picture(): void
    {
        Storage::fake('public');
        $page = $this->page();
        $this->actingAs($this->admin());
        $form = ['title' => 'Shipping Policy', 'slug' => 'shipping-policy', 'status' => 'active'];
        $this->put(route('admin.cms.pages.update', $page), $form + ['content' => 'Second', 'featured_image' => UploadedFile::fake()->image('a.png')]);
        $picture = $page->fresh()->featured_image;
        $this->put(route('admin.cms.pages.update', $page), $form + ['content' => 'Third', 'featured_image' => UploadedFile::fake()->image('b.png')]);
        Storage::disk('public')->assertExists($picture);

        $versions = ContentVersion::where('is_draft', false)->orderBy('id')->get();
        $this->assertSame(['Live text', 'Second', 'Third'], $versions->pluck('data.content')->all());

        $this->get(route('admin.cms.pages.preview', [$page, 'version' => $versions[1]->id]))->assertSee('Second')->assertDontSee('Third');
        $this->post(route('admin.cms.pages.versions.restore', [$page, $versions[1]]))->assertRedirect();
        $this->get('/shipping-policy')->assertSee('Third');
        $this->put(route('admin.cms.pages.update', $page), $form + ['content' => 'Second']);
        $this->assertSame($picture, $page->fresh()->featured_image);
    }

    public function test_versions_of_another_page_and_strangers_are_refused(): void
    {
        $page = $this->page();
        $other = Page::create(['title' => 'Other', 'slug' => 'other', 'content' => 'x', 'status' => 'active']);
        $version = ContentVersion::where('subject_id', $other->id)->firstOrFail();
        $this->get(route('admin.cms.pages.preview', $page))->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get(route('admin.cms.pages.preview', $page))->assertRedirect(route('admin.login'));
        $this->actingAs($this->admin());
        $this->get(route('admin.cms.pages.preview', [$page, 'version' => $version->id]))->assertNotFound();
        $this->post(route('admin.cms.pages.versions.restore', [$page, $version]))->assertNotFound();
    }

    public function test_a_blog_draft_keeps_the_live_post_and_can_be_thrown_away(): void
    {
        $category = BlogCategory::create(['name' => 'C', 'slug' => 'c', 'status' => 'active']);
        $blog = Blog::forceCreate(['title' => 'Post', 'slug' => 'post', 'content' => 'Live post', 'status' => 'published', 'published_at' => now()->subDay(), 'blog_category_id' => $category->id, 'user_id' => User::factory()->create()->id]);
        $this->actingAs($this->admin());
        $this->put(route('admin.cms.blogs.update', $blog), ['title' => 'Post', 'slug' => 'post', 'content' => 'New post text', 'status' => 'published', 'published_at' => now()->subDay()->format('Y-m-d'), 'blog_category_id' => $category->id, 'save' => 'draft'])->assertSessionHasNoErrors()->assertRedirect(route('admin.cms.blogs.edit', $blog));
        $this->get('/singleblog/post')->assertSee('Live post')->assertDontSee('New post text');
        $this->get(route('admin.cms.blogs.preview', $blog))->assertOk()->assertSee('New post text');
        $this->assertSame(1, (int) $blog->fresh()->view_count, 'a preview is not a view');
        $this->delete(route('admin.cms.blogs.draft.discard', $blog))->assertRedirect();
        $this->get(route('admin.cms.blogs.preview', $blog))->assertSee('Live post');
    }

    // ---- Chosen products --------------------------------------------------

    public function test_staff_choose_order_hide_and_remove_products(): void
    {
        [$soap, $oil, $brush, $draft] = array_map(fn ($name) => $this->variant(5, 100, ['name' => $name, 'slug' => strtolower($name)])->product, ['Soap', 'Oil', 'Brush', 'Hidden']);
        $draft->update(['status' => 'inactive']);
        $this->actingAs($this->admin());
        $add = fn (Product $item, string $type = 'complementary') => $this->post(route('admin.catalog.products.relations.store', $soap), ['type' => $type, 'related_product_id' => $item->id]);

        $add($soap)->assertSessionHasErrors('related_product_id');
        $add($oil)->assertSessionHas('success');
        $add($oil)->assertSessionHas('error');
        $add($brush);
        $add($draft);
        $this->get(route('admin.catalog.products.relations.index', [$soap, 'q' => 'Oil']))->assertOk()->assertSee('In Goes Well With')->assertSee('Product is not active, not shown');

        $names = fn () => $soap->fresh()->chosenProducts()->get('complementary', collect())->pluck('name')->all();
        $this->assertSame(['Oil', 'Brush'], $names());
        $relation = ProductRelation::where('related_product_id', $brush->id)->first();
        $this->patch(route('admin.catalog.products.relations.update', [$soap, $relation]), ['do' => 'up']);
        $this->assertSame(['Brush', 'Oil'], $names());

        $html = $this->get('/products/soap')->assertOk()->assertSee('Goes Well With')->assertDontSee('You May Also Like')->assertDontSee('Frequently Bought Together')->getContent();
        $this->assertSame(1, substr_count($html, 'data-product-id="'.$oil->id.'"'), 'not repeated under Related Products');

        $this->patch(route('admin.catalog.products.relations.update', [$soap, $relation]), ['do' => 'hide']);
        $this->assertSame(['Oil'], $names());
        $this->delete(route('admin.catalog.products.relations.destroy', [$soap, $relation]));
        $this->patch(route('admin.catalog.products.relations.update', [$oil, ProductRelation::first()]), ['do' => 'up'])->assertNotFound();
        $oil->delete();
        $this->assertSame([], $names());
    }

    public function test_the_product_page_uses_the_same_number_of_queries_for_two_or_ten_chosen_products(): void
    {
        $soap = $this->variant()->product;
        $count = function () use ($soap) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/products/'.$soap->slug)->assertOk();

            return count(DB::getQueryLog());
        };
        $choose = fn (int $many) => array_map(fn ($i) => ProductRelation::create(['product_id' => $soap->id, 'related_product_id' => $this->variant()->product_id, 'type' => $i % 2 ? 'similar' : 'complementary', 'sort_order' => $i]), range(1, $many));
        $choose(2);
        $count();
        $few = $count();
        $choose(8);
        $this->assertSame($few, $count());
    }

    public function test_an_unpublished_product_can_be_previewed_by_staff_only(): void
    {
        $product = $this->variant(5, 100, ['status' => 'inactive', 'name' => 'Secret Soap', 'slug' => 'secret-soap'])->product;
        $this->get('/products/secret-soap')->assertNotFound();
        $this->get(route('admin.catalog.products.preview', $product))->assertRedirect(route('admin.login'));
        $this->actingAs($this->admin())->get(route('admin.catalog.products.preview', $product))->assertOk()->assertSee('Secret Soap')->assertSee('not published');
    }

    // ---- Content review ---------------------------------------------------

    public function test_the_review_lists_what_needs_a_person_and_corrects_only_the_spelling(): void
    {
        Setting::setMany('shipping', ['free_shipping_threshold' => '499']);
        Page::create(['title' => 'Our Story', 'slug' => 'our-story', 'content' => '[PLACEHOLDER CONTENT] CleannOrganics, see cleannorganics.com and care@cleannorganics.com', 'status' => 'active']);
        Page::create(['title' => 'Hidden', 'slug' => 'hidden', 'content' => 'lorem ipsum', 'status' => 'inactive']);
        Faq::create(['question' => 'Shipping?', 'answer' => 'Free shipping on orders above ₹300.', 'status' => 'active']);
        Faq::create(['question' => 'Fine', 'answer' => 'Free shipping from ₹499.', 'status' => 'active']);
        HomeBanner::create(['section' => 'benefit', 'title' => 'Money Back Guarantee', 'subtitle' => '30 days money-back guarantee', 'status' => 'active', 'link_type' => 'none']);
        Testimonial::create(['name' => 'Rahul', 'message' => 'Her dentist was surprised', 'rating' => 5, 'status' => 'active']);

        $this->actingAs($this->admin());
        $counts = $this->get(route('admin.cms.review.index'))->assertOk()->assertSee('30 days money-back guarantee')->assertDontSee('lorem ipsum')->viewData('counts');
        $this->assertSame([1, 1, 1, 1, 1], [$counts['placeholder'], $counts['shipping'], $counts['brand'], $counts['testimonial'], $counts['health']]);
        $this->get(route('admin.cms.review.index', ['check' => 'shipping']))->assertSee('₹300')->assertDontSee('₹499.');

        $this->post(route('admin.cms.review.brand'))->assertSessionHas('success');
        $this->assertSame('[PLACEHOLDER CONTENT] Cleann Organics, see cleannorganics.com and care@cleannorganics.com', Page::where('slug', 'our-story')->value('content'));
        $this->post(route('admin.cms.review.brand'))->assertSessionHas('success', 'Nothing to correct.');
    }

    public function test_the_about_page_shows_the_text_saved_in_the_admin(): void
    {
        $page = Page::create(['title' => 'About Us', 'slug' => 'about-us', 'content' => 'x', 'status' => 'active']);
        $this->get('/about-us')->assertOk()->assertSee('OUR PROMISE TO YOU');
        $page->update(['content' => 'We make soap in Delhi. '.str_repeat('Every bar is cut by hand. ', 10)."\nWHAT WE DO:\n✔ Soap <b>bars</b>\n✔ Refills\nCome and see us."]);
        $this->get('/about-us')->assertOk()->assertSee('We make soap in Delhi.')->assertSee('<h6>WHAT WE DO:</h6>', false)->assertSee('Soap <b>bars</b>')->assertSee('Come and see us.')->assertDontSee('OUR PROMISE TO YOU');
    }
}
