<?php

namespace Tests\Feature\Storefront;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Faq;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\FaqTopicSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Features added with the December 2026 storefront redesign: Buy Now, the delivery check, search suggestions, the
 * availability filter and combined shop filters.
 */
class StorefrontRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, float $price = 100, int $stock = 10, array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'home-care'], ['name' => 'Home Care', 'status' => 'active']);
        $product = Product::create(['category_id' => $category->id, 'name' => $name, 'slug' => str($name)->slug(), 'status' => 'active', 'is_returnable' => false, 'return_days' => 7, ...$attributes]);
        $product->variants()->create([
            'variant_name' => 'Single', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => $price, 'stock_quantity' => $stock,
            'low_stock_quantity' => 1, 'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock', 'is_default' => true, 'status' => 'active', 'sort_order' => 0,
        ]);

        return $product;
    }

    private function buyNow(ProductVariant $variant, int $quantity = 1)
    {
        return $this->post('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => $quantity, 'buy_now' => 1]);
    }

    // ------------------------------------------------------------ Buy Now

    public function test_buy_now_goes_to_checkout_without_creating_an_order(): void
    {
        $variant = $this->product('Floor Cleaner')->variants->first();
        $this->actingAs(User::factory()->create());

        $this->buyNow($variant, 2)->assertRedirect(route('checkout'))->assertSessionMissing('success');

        $this->assertSame(2, CartItem::sole()->quantity);
        $this->assertSame(0, Order::count());
    }

    public function test_buy_now_keeps_the_rest_of_the_cart_and_says_so(): void
    {
        $other = $this->product('Neem Comb')->variants->first();
        $variant = $this->product('Floor Cleaner')->variants->first();
        $this->actingAs(User::factory()->create());
        $this->postJson('/cart/items', ['product_variant_id' => $other->id, 'quantity' => 3])->assertOk();

        $this->buyNow($variant)->assertRedirect(route('checkout'))->assertSessionHas('success', 'This order also includes the 1 other item already in your cart.');

        $this->assertSame(3, CartItem::where('product_variant_id', $other->id)->sole()->quantity);
    }

    public function test_buy_now_twice_does_not_double_the_quantity(): void
    {
        $variant = $this->product('Floor Cleaner')->variants->first();
        $this->actingAs(User::factory()->create());

        $this->buyNow($variant, 2);
        $this->buyNow($variant, 2);
        $this->assertSame(2, CartItem::sole()->quantity);

        $this->buyNow($variant, 1); // less than what is already there: nothing is taken out
        $this->assertSame(2, CartItem::sole()->quantity);

        $this->buyNow($variant, 4);
        $this->assertSame(4, CartItem::sole()->quantity);
    }

    public function test_buy_now_for_a_sold_out_product_stays_on_the_page_with_an_error(): void
    {
        $product = $this->product('Floor Cleaner', stock: 0);
        $this->actingAs(User::factory()->create());

        $this->from('/products/'.$product->slug)->buyNow($product->variants->first())->assertRedirect('/products/'.$product->slug)->assertSessionHas('error');
        $this->assertSame(0, CartItem::count());
    }

    public function test_a_guest_who_buys_now_signs_in_first_and_keeps_the_item(): void
    {
        $variant = $this->product('Floor Cleaner')->variants->first();
        $user = User::factory()->create();

        $this->buyNow($variant, 2)->assertRedirect(route('checkout'));
        $this->get('/checkout')->assertRedirect(route('sign-in'));
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertSame(2, CartItem::sole()->quantity);
    }

    // ------------------------------------------------------------ Delivery check

    public function test_delivery_check_is_hidden_and_never_guesses_while_nimbuspost_is_not_connected(): void
    {
        Http::fake();
        $product = $this->product('Floor Cleaner');

        $this->get('/products/'.$product->slug)->assertOk()->assertDontSee('id="pincode-form"', false);
        $this->getJson('/delivery-check?pincode=411001')->assertOk()->assertJson(['status' => 'unknown']);
        Http::assertNothingSent();
    }

    public function test_delivery_check_reports_only_what_nimbuspost_answered(): void
    {
        config(['nimbuspost.enabled' => true, 'nimbuspost.base_url' => 'https://api-v2.nimbuspost.com', 'nimbuspost.api_key' => 'k', 'nimbuspost.api_secret' => 's',
            'nimbuspost.warehouse_id' => 'W', 'nimbuspost.pickup_pincode' => '122001', 'nimbuspost.serviceability_package_cm' => [10.0, 10.0, 10.0]]);
        Cache::flush();
        $reply = fn (array $couriers) => Http::response(['success' => true, 'data' => ['available' => $couriers], 'meta' => ['requestId' => 'r']]);
        Http::fake(['*/v2/serviceability' => Http::sequence([
            $reply([['courier_id' => '1', 'courier_name' => 'Test Courier']]), $reply([]), Http::response([], 500),
        ])]);
        $product = $this->product('Floor Cleaner');

        $this->get('/products/'.$product->slug)->assertOk()->assertSee('id="pincode-form"', false);
        $this->getJson('/delivery-check?pincode=411001')->assertJson(['status' => 'yes']);
        $this->getJson('/delivery-check?pincode=799999')->assertJson(['status' => 'no']);
        $this->getJson('/delivery-check?pincode=560001')->assertJson(['status' => 'unknown']);
    }

    public function test_delivery_check_validates_the_pin_code(): void
    {
        foreach (['', '12345', '011001', 'abcdef', '411001x'] as $bad) {
            $this->getJson('/delivery-check?pincode='.$bad)->assertStatus(422);
        }
    }

    // ------------------------------------------------------------ Search suggestions and shop filters

    public function test_search_suggestions_list_only_public_products(): void
    {
        $this->product('Bamboo Brush');
        $this->product('Bamboo Draft', attributes: ['status' => 'draft']);
        $this->product('Neem Comb');

        $body = $this->getJson('/search/suggest?q=bamboo')->assertOk()->getContent();

        $this->assertStringContainsString('Bamboo Brush', $body);
        $this->assertStringNotContainsString('Bamboo Draft', $body);
        $this->assertStringNotContainsString('Neem Comb', $body);
    }

    public function test_search_suggestions_survive_hostile_input(): void
    {
        $this->product('Bamboo Brush');
        foreach (['', 'a', '%', '_%', "' OR 1=1 --", '<script>', str_repeat('x', 500)] as $term) {
            $this->getJson('/search/suggest?q='.urlencode($term))->assertOk();
        }
        $this->getJson('/search/suggest?q[]=x')->assertOk();
    }

    public function test_availability_filter_combines_with_the_others_and_is_kept_in_the_links(): void
    {
        $tag = Tag::create(['name' => 'Bio Enzyme', 'slug' => 'bio-enzyme', 'status' => 'active']);
        foreach ([['Cheap Stocked', 50, 5], ['Cheap Sold Out', 50, 0], ['Costly Stocked', 900, 5]] as [$name, $price, $stock]) {
            $this->product($name, $price, $stock)->tags()->attach($tag);
        }
        $this->product('Untagged Stocked', 50, 5);

        $url = '/shop?in_stock=1&tag=bio-enzyme&max_price=100&sort=price_asc';
        $main = str($this->get($url)->assertOk()->getContent())->after('<main')->before('</main>')->value();
        $cards = implode(' ', array_map('strip_tags', preg_split('/<article class="pcard/', $main)));

        $this->assertStringContainsString('Cheap Stocked', $cards);
        $this->assertSame(1, substr_count($main, '<article class="pcard'));
        // Removing one filter keeps the others.
        $this->assertMatchesRegularExpression('~href="[^"]*in_stock=1[^"]*max_price=100[^"]*"|href="[^"]*max_price=100[^"]*in_stock=1[^"]*"~', html_entity_decode($main));
    }

    /** The shop has no newsletter and sends no order emails, so its FAQs must not promise them. */
    public function test_faqs_do_not_promise_services_that_do_not_exist(): void
    {
        $migration = require database_path('migrations/2026_12_20_110000_remove_promises_the_shop_does_not_keep_from_faqs.php');
        foreach ($migration::CHANGES as $question => [$old]) {
            Faq::create(['question' => $question, 'answer' => "Before. $old After.", 'status' => 'active']);
        }
        $own = Faq::create(['question' => 'How can I track my order?', 'answer' => 'Our own words about tracking.', 'status' => 'active']);

        $migration->up();
        $migration->up(); // running twice changes nothing more

        foreach ($migration::CHANGES as $question => [$old, $new]) {
            $this->assertSame("Before. $new After.", Faq::where('question', $question)->oldest('id')->value('answer'));
        }
        $this->assertSame('Our own words about tracking.', $own->fresh()->answer);

        Faq::query()->delete();
        $this->seed(FaqTopicSeeder::class);
        $this->get('/faq')->assertOk()->assertDontSee('newsletter')->assertDontSee('spam folder')->assertDontSee('you will receive a tracking number');
    }

    /** The compare dialog silently stopped opening when the card's class changed: the script must know the current one. */
    public function test_the_compare_script_looks_for_the_current_product_card(): void
    {
        $card = file_get_contents(resource_path('views/components/frontend/product-card.blade.php'));
        $script = file_get_contents(public_path('js/compare-prices.js'));

        $this->assertStringContainsString('data-compare-open', $card);
        $this->assertMatchesRegularExpression('/class="[^"]*\bpcard\b|\'pcard\'/', $card);
        $this->assertStringContainsString("trigger.closest('.pcard,", $script);
        $this->assertStringContainsString('template[data-compare-template]', $script);
    }
}
