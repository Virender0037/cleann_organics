<?php

namespace Tests\Feature\Shipping;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VariantShippingDataTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $comb;

    private ProductVariant $cup;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $product = Product::create(['name' => 'Comb', 'slug' => 'comb', 'category_id' => Category::create(['name' => 'Care', 'slug' => 'care', 'status' => 'active'])->id, 'status' => 'active']);
        $make = fn (string $sku, array $with) => ProductVariant::create($with + ['product_id' => $product->id, 'sku' => $sku, 'variant_name' => $sku, 'stock_quantity' => 7, 'enable_tiered_pricing' => false, 'single_price' => 60, 'stock_status' => 'in_stock', 'is_default' => false, 'status' => 'active']);
        $this->comb = $make('COMB', ['weight' => 0.25]);
        $this->cup = $make('CUP', []);
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
    }

    private function upload(string $csv)
    {
        return $this->post(route('admin.catalog.variants.shipping.import'), ['file' => UploadedFile::fake()->createWithContent('sizes.csv', $csv)]);
    }

    public function test_the_page_lists_what_is_missing_and_saves_only_what_was_filled_in(): void
    {
        $this->get(route('admin.catalog.variants.shipping.index'))->assertOk()->assertSee('0 of 2 variants are ready')->assertSee('No length, width, height')->assertSee('No weight, length, width, height');

        $this->put(route('admin.catalog.variants.shipping.update'), ['variants' => [
            $this->comb->id => ['weight' => '', 'length_cm' => '18', 'width_cm' => '6.5', 'height_cm' => '2', 'single_price' => '1', 'stock_quantity' => '0'],
            $this->cup->id => ['weight' => '', 'length_cm' => '', 'width_cm' => '', 'height_cm' => ''],
        ]])->assertSessionHas('success', '1 variant updated.');

        $comb = $this->comb->fresh();
        $this->assertEquals([0.25, 18, 6.5, 2, 60, 7], [$comb->weight, $comb->length_cm, $comb->width_cm, $comb->height_cm, $comb->single_price, $comb->stock_quantity]);
        $this->assertNull($this->cup->fresh()->weight);
        $this->get(route('admin.catalog.variants.shipping.index'))->assertSee('1 of 2 variants are ready');
    }

    public function test_the_downloaded_file_can_be_filled_in_and_uploaded(): void
    {
        $csv = $this->get(route('admin.catalog.variants.shipping.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('CUP,Comb,CUP,active,,,,,"weight, length, width, height"', $csv);
        $this->upload(str_replace('CUP,Comb,CUP,active,,,,,', 'CUP,Comb,CUP,active,0.4,9,9,12,', $csv))->assertSessionHas('success', '1 variant updated from the file.');
        $this->assertEquals([0.4, 9, 9, 12], array_values($this->cup->fresh()->only(['weight', 'length_cm', 'width_cm', 'height_cm'])));
        $this->assertEquals(0.25, $this->comb->fresh()->weight);
    }

    public function test_one_wrong_line_changes_nothing(): void
    {
        $head = "sku,weight_kg,length_cm,width_cm,height_cm\n";

        foreach (['CUP,400,9,9,12' => 'weight in kg', 'CUP,-1,9,9,12' => 'weight in kg', 'CUP,0,9,9,12' => 'weight in kg', 'CUP,abc,9,9,12' => 'number', 'GONE,1,9,9,12' => 'does not exist', ',1,9,9,12' => 'no SKU', "CUP,1,9,9,12\nCUP,1,9,9,12" => 'twice'] as $bad => $why) {
            $this->upload($head."COMB,0.3,9,9,9\n".$bad)->assertSessionHas('error', 'Nothing was changed.');
            $this->assertStringContainsString($why, implode(' ', session('shipping_problems')));
        }

        $this->upload("sku,weight_kg\nCOMB,1")->assertSessionHas('error');
        $this->assertEquals([0.25, null], [$this->comb->fresh()->weight, $this->comb->fresh()->length_cm]);
    }

    public function test_an_unlikely_weight_has_to_be_confirmed_before_anything_is_booked(): void
    {
        $order = Order::forceCreate(['user_id' => User::factory()->create()->id, 'order_number' => 'ORD-1', 'subtotal' => 120, 'grand_total' => 120, 'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'confirmed']);
        OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $this->comb->product_id, 'product_variant_id' => $this->comb->id, 'product_name' => 'Comb', 'weight' => 0.25, 'quantity' => 2, 'unit_price' => 60, 'total_price' => 120]);
        $parcel = ['package_weight_grams' => 50, 'package_length_cm' => 10, 'package_width_cm' => 10, 'package_height_cm' => 5];
        $url = route('admin.sales.orders.shipments.store', $order);

        $this->post($url, $parcel)->assertSessionHasErrorsIn('shipment', ['package_weight_grams']);
        $this->assertDatabaseCount('shipments', 0);
        $this->post($url, ['package_weight_grams' => 500] + $parcel)->assertSessionDoesntHaveErrors([], null, 'shipment');
        $this->post($url, ['weight_confirmed' => 1] + $parcel)->assertSessionDoesntHaveErrors([], null, 'shipment');
        $this->post($url, ['package_height_cm' => ''] + $parcel)->assertSessionHasErrorsIn('shipment', ['package_height_cm']);
    }

    public function test_a_typed_cart_address_leads_to_the_cart(): void
    {
        $this->get('/cart')->assertRedirect('/shopping-cart');
    }
}
