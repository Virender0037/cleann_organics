<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Setting;
use App\Models\User;
use App\Services\Storefront\PricePresenter;
use App\Services\Storefront\StorefrontSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * R8: admin-managed comparison price (MRP) with "% OFF", and the rating pill — one presenter for every listing,
 * independent display switches, approved customer reviews as the only rating source.
 */
class ComparisonPricingAndRatingTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name = 'Glass Water Jug', array $variant = []): Product
    {
        $category = Category::create(['name' => 'Kitchen', 'slug' => 'kitchen-'.uniqid(), 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => $name, 'slug' => Str::slug($name).'-'.uniqid(),
            'status' => 'active', 'is_returnable' => false, 'return_days' => 7,
        ]);
        $product->variants()->create(array_merge([
            'variant_name' => '1 L', 'sku' => 'SKU-'.uniqid(), 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 189,
            'stock_quantity' => 10, 'low_stock_quantity' => 2, 'stock_status' => 'in_stock', 'is_default' => true, 'status' => 'active', 'sort_order' => 0,
        ], $variant));

        return $product;
    }

    private function presenter(): PricePresenter
    {
        return app(PricePresenter::class);
    }

    private function settings(array $values): void
    {
        Setting::setMany('storefront', $values);
        Setting::forget('storefront');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'superadmin']);
    }

    private function review(Product $product, int $rating, string $status = 'approved'): ProductReview
    {
        return ProductReview::create([
            'user_id' => User::factory()->create()->id, 'product_id' => $product->id,
            'rating' => $rating, 'title' => 'Nice', 'review' => 'Works well.', 'status' => $status,
        ]);
    }

    // ------------------------------------------------------------------ pricing formula

    public function test_discount_is_rounded_half_up_to_a_whole_percent(): void
    {
        $this->assertSame(53, PricePresenter::discountPercent(189, 399)); // 52.63 → 53
        $this->assertSame(50, PricePresenter::discountPercent(50, 100));
        $this->assertSame(1, PricePresenter::discountPercent(99.5, 100)); // 0.5 → 1 (half up)
        $this->assertSame(0, PricePresenter::discountPercent(100, 100));
        $this->assertSame(0, PricePresenter::discountPercent(120, 100));
        $this->assertSame(0, PricePresenter::discountPercent(10, 0));
    }

    public function test_enabled_mrp_above_the_selling_price_is_shown_with_its_discount(): void
    {
        $product = $this->product(variant: ['mrp' => 399, 'mrp_enabled' => true]);

        $this->assertSame(['price' => 189.0, 'compare' => 399.0, 'percent' => 53, 'from' => false], $this->presenter()->forVariant($product->variants->first()));

        $html = $this->get('/shop')->assertOk()->getContent();
        $this->assertStringContainsString('53% OFF', $html);
        $this->assertStringContainsString('₹399.00', $html);
        $this->assertStringContainsString('₹189.00', $html);
    }

    public function test_mrp_equal_to_below_or_disabled_is_never_shown(): void
    {
        foreach ([['mrp' => 189, 'mrp_enabled' => true], ['mrp' => 150, 'mrp_enabled' => true], ['mrp' => 399, 'mrp_enabled' => false], ['mrp' => null, 'mrp_enabled' => true]] as $case) {
            $variant = $this->product(variant: $case)->variants->first();
            $shown = $this->presenter()->forVariant($variant);

            $this->assertNull($shown['compare'], json_encode($case));
            $this->assertNull($shown['percent'], json_encode($case));
            $this->assertSame(189.0, $shown['price']);
        }
    }

    public function test_the_comparison_switch_hides_mrp_without_deleting_it(): void
    {
        $product = $this->product(variant: ['mrp' => 399, 'mrp_enabled' => true]);
        $this->settings(['show_comparison_price' => '0']);

        $this->assertNull($this->presenter()->forVariant($product->variants->first())['compare']);
        // The product page's bulk-tier strikethrough follows the same switch.
        $payload = $this->get('/products/'.$product->slug)->viewData('variantsPayload');
        $this->assertFalse($payload[$product->variants->first()->id]['compare_allowed']);
        $this->assertStringNotContainsString('% OFF', $this->get('/shop')->getContent());
        $this->assertEquals(399, $product->variants->first()->fresh()->mrp);
    }

    public function test_card_uses_the_cheapest_variant_and_says_from_when_prices_differ(): void
    {
        $product = $this->product('Jug Set', ['single_price' => 500, 'mrp' => 600, 'mrp_enabled' => true]);
        $product->variants()->create([
            'variant_name' => 'Small', 'sku' => 'SKU-S', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 189,
            'mrp' => 399, 'mrp_enabled' => true, 'stock_quantity' => 5, 'low_stock_quantity' => 1, 'stock_status' => 'in_stock',
            'is_default' => false, 'status' => 'active', 'sort_order' => 1,
        ]);
        $product->load('variants');

        $card = $this->presenter()->forProduct($product);

        $this->assertSame(189.0, $card['price']);
        $this->assertSame(53, $card['percent']);
        $this->assertTrue($card['from']);
    }

    public function test_price_filter_uses_the_same_starting_price_as_the_card_not_a_bulk_tier(): void
    {
        // ₹120 each for 1+, ₹40 each for 50+: the card says ₹120, so "max ₹50" must not list it.
        $this->product('Bulk Soap', ['enable_tiered_pricing' => true, 'single_quantity' => 1, 'single_price' => 120, 'standard_quantity' => 50, 'standard_price' => 40, 'discount_quantity' => 100, 'discount_price' => 35]);
        $this->product('Cheap Sponge', ['single_price' => 30]);

        $html = $this->get('/shop?max_price=50')->assertOk()->getContent();

        $this->assertStringContainsString('Cheap Sponge', $html);
        $this->assertStringNotContainsString('Bulk Soap', $html);
    }

    public function test_product_page_ships_each_variants_comparison_for_the_variant_switch(): void
    {
        $product = $this->product(variant: ['mrp' => 399, 'mrp_enabled' => true]);

        $response = $this->get('/products/'.$product->slug);

        $response->assertOk()->assertSee('53% OFF')->assertSee('₹399.00');
        $payload = $response->viewData('variantsPayload');
        $this->assertSame(53, $payload[$product->variants->first()->id]['presentation']['percent']);
    }

    // ------------------------------------------------------------------ integrity

    public function test_cart_and_checkout_charge_the_selling_price_never_the_mrp(): void
    {
        $variant = $this->product(variant: ['mrp' => 399, 'mrp_enabled' => true])->variants->first();

        $this->withHeaders(['Accept' => 'application/json'])
            ->post('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('subtotal', 378);
    }

    public function test_existing_marketplace_comparison_is_unaffected_by_the_mrp(): void
    {
        $product = $this->product(variant: ['mrp' => 399, 'mrp_enabled' => true]);

        // No marketplace rows: the marketplace "Compare prices" UI stays absent; the MRP is a separate thing.
        $this->get('/products/'.$product->slug)->assertOk()->assertDontSee('id="compare-heading"', false);
    }

    // ------------------------------------------------------------------ admin

    private function variantPayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'product_id' => $product->id, 'variant_name' => 'Edited', 'enable_tiered_pricing' => '0',
            'single_quantity' => 1, 'single_price' => '189', 'stock_status' => 'in_stock', 'is_default' => '1', 'status' => 'active',
        ], $overrides);
    }

    public function test_admin_saves_a_valid_comparison_price(): void
    {
        $product = $this->product();
        $variant = $product->variants->first();

        $this->actingAs($this->admin())
            ->put("/admin/catalog/variants/{$variant->id}", $this->variantPayload($product, ['mrp_enabled' => '1', 'mrp' => '399.00']))
            ->assertSessionHasNoErrors();

        $this->assertTrue($variant->fresh()->mrp_enabled);
        $this->assertEquals(399, $variant->fresh()->mrp);
    }

    public function test_admin_rejects_misleading_or_invalid_comparison_prices(): void
    {
        $product = $this->product();
        $variant = $product->variants->first();
        $admin = $this->admin();

        foreach (['189' => 'equal', '150' => 'below', '0' => 'zero', '-5' => 'negative', '399.999' => 'three decimals', 'abc' => 'text', '' => 'missing'] as $mrp => $label) {
            $this->actingAs($admin)
                ->put("/admin/catalog/variants/{$variant->id}", $this->variantPayload($product, ['mrp_enabled' => '1', 'mrp' => (string) $mrp]))
                ->assertSessionHasErrors('mrp', $label);
        }

        $this->assertFalse((bool) $variant->fresh()->mrp_enabled);
    }

    public function test_switching_the_mrp_off_keeps_the_stored_value(): void
    {
        $product = $this->product(variant: ['mrp' => 399, 'mrp_enabled' => true]);
        $variant = $product->variants->first();

        // Unticked switch: only the hidden "0" is sent.
        $this->actingAs($this->admin())
            ->put("/admin/catalog/variants/{$variant->id}", $this->variantPayload($product, ['mrp_enabled' => '0', 'mrp' => '399']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($variant->fresh()->mrp_enabled);
        $this->assertEquals(399, $variant->fresh()->mrp);
    }

    public function test_only_admins_can_change_prices_or_display_switches(): void
    {
        $product = $this->product();
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->put("/admin/catalog/variants/{$product->variants->first()->id}", $this->variantPayload($product, ['mrp_enabled' => '1', 'mrp' => '399']))
            ->assertRedirect();
        $this->actingAs($customer)->put('/admin/settings/storefront', ['show_rating' => '0'])->assertRedirect();

        $this->assertFalse((bool) $product->variants->first()->fresh()->mrp_enabled);
        $this->assertSame([], Setting::group('storefront'));
    }

    public function test_admin_saves_the_three_display_switches(): void
    {
        $this->actingAs($this->admin())->put('/admin/settings/storefront', [
            'free_shipping_threshold' => 399, 'gift_voucher_threshold' => 999, 'voucher_value' => 150,
            'show_comparison_price' => '1', 'show_rating' => '0', 'show_rating_count' => '1',
        ])->assertSessionHasNoErrors();

        $settings = app(StorefrontSettings::class);
        $this->assertTrue($settings->showComparisonPrice());
        $this->assertFalse($settings->showRating());
        $this->assertTrue($settings->showRatingCount());
    }

    // ------------------------------------------------------------------ ratings

    public function test_rating_comes_from_approved_reviews_only(): void
    {
        $product = $this->product();
        $this->review($product, 5);
        $this->review($product, 4);
        $this->review($product, 1, 'pending');
        $this->review($product, 1, 'rejected');

        $html = $this->get('/shop')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/rating-badge__score[^>]*>4\.5</', $html);
        $this->assertMatchesRegularExpression('/rating-badge__count[^>]*>2</', $html);
    }

    public function test_unrated_products_show_no_stars_on_cards_and_a_no_reviews_note_on_the_product_page(): void
    {
        $product = $this->product();

        $this->assertStringNotContainsString('rating-badge', $this->get('/shop')->getContent());
        $this->get('/products/'.$product->slug)->assertSee('No reviews yet');
    }

    /** Every combination of the two rating switches (comparison is covered above). */
    public function test_rating_switch_combinations(): void
    {
        $product = $this->product();
        $this->review($product, 4);

        foreach ([['1', '1', true, true], ['1', '0', true, false], ['0', '1', false, true], ['0', '0', false, false]] as [$rating, $count, $seeScore, $seeCount]) {
            $this->settings(['show_rating' => $rating, 'show_rating_count' => $count]);
            $html = $this->get('/shop')->getContent();

            $this->assertSame($seeScore, str_contains($html, 'rating-badge__score'), "rating=$rating count=$count");
            $this->assertSame($seeCount, str_contains($html, 'rating-badge__count'), "rating=$rating count=$count");
        }

        // Switching off never removes reviews.
        $this->assertSame(1, ProductReview::count());
    }

    public function test_historical_order_items_keep_their_charged_price(): void
    {
        $product = $this->product();
        $variant = $product->variants->first();
        $item = OrderItem::make(['unit_price' => 189, 'total_price' => 189]);

        $variant->update(['mrp' => 399, 'mrp_enabled' => true]);

        // The MRP lives only on the variant; nothing about it is copied into order items.
        $this->assertArrayNotHasKey('mrp', $item->getAttributes());
        $this->assertEquals(189, $item->unit_price);
    }
}
