<?php

namespace Tests\Feature\Orders;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory\InsufficientStock;
use App\Services\Inventory\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

class StockMovementTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function last(): StockMovement
    {
        return StockMovement::latest('id')->firstOrFail();
    }

    private function assertBalanced(ProductVariant $variant): void
    {
        $rows = StockMovement::where('product_variant_id', $variant->id)->orderBy('id')->get();
        $balance = 0;

        foreach ($rows as $row) {
            $this->assertSame($balance, $row->quantity_before);
            $this->assertSame($row->quantity_before + $row->change, $row->quantity_after);
            $balance = $row->quantity_after;
        }

        $this->assertSame($balance, $variant->fresh()->stock_quantity, 'The history adds up to the stock.');
    }

    private function variantForm(ProductVariant $variant, array $with = []): array
    {
        return $with + ['product_id' => $variant->product_id, 'sku' => $variant->sku, 'single_quantity' => 1, 'single_price' => 100, 'enable_tiered_pricing' => 0, 'low_stock_quantity' => 0, 'stock_status' => 'in_stock', 'status' => 'active', 'is_default' => 1];
    }

    public function test_a_new_variant_starts_its_history(): void
    {
        $variant = $this->variant(7);
        $this->actingAs($this->admin('Asha'))->post(route('admin.catalog.variants.store'), $this->variantForm($variant, ['sku' => 'NEW-1', 'stock_quantity' => 12, 'is_default' => 0]))->assertSessionHasNoErrors();
        $row = $this->last();
        $this->assertSame(['variant_created', 0, 12, 12, 'Asha', 'NEW-1', 'admin'], [$row->type, $row->quantity_before, $row->change, $row->quantity_after, $row->actor_name, $row->sku, $row->source]);
    }

    public function test_editing_stock_on_the_variant_page_is_recorded_and_never_undoes_an_order(): void
    {
        $variant = $this->variant(10);
        $admin = $this->admin();
        $save = fn (array $with) => $this->actingAs($admin)->put(route('admin.catalog.variants.update', $variant), $this->variantForm($variant, $with));

        $save(['stock_quantity' => 25, 'stock_was' => 10])->assertSessionHasNoErrors();
        $this->assertSame(['variant_edit', 15], [$this->last()->type, $this->last()->change]);

        app(StockService::class)->change($variant->id, -5, 'sale');                                      // an order while the page is open
        $save(['stock_quantity' => 25, 'stock_was' => 25, 'color' => 'Green'])->assertSessionHasNoErrors(); // only the colour was edited
        $this->assertSame([20, 'Green'], [$variant->fresh()->stock_quantity, $variant->fresh()->color]);
        $save(['stock_quantity' => 30, 'stock_was' => 25])->assertSessionHasErrors('stock_quantity');
        $this->assertSame(20, $variant->fresh()->stock_quantity);
        $this->assertBalanced($variant);
    }

    public function test_the_spreadsheet_import_is_recorded(): void
    {
        $variant = $this->variant(1);
        $csv = "product_slug,sku,single_quantity,single_price,enable_tiered_pricing,stock_quantity,stock_status,is_default,status\n{$variant->product->slug},IMP-1,1,50,0,40,in_stock,0,active\n{$variant->product->slug},IMP-2,1,50,0,-4,in_stock,0,active\n";
        $this->actingAs($this->admin())->post(route('admin.catalog.variants.import.store'), ['file' => UploadedFile::fake()->createWithContent('v.csv', $csv)]);
        $this->assertSame(40, ProductVariant::where('sku', 'IMP-1')->value('stock_quantity'));
        $this->assertDatabaseMissing('product_variants', ['sku' => 'IMP-2']);
        $this->assertDatabaseHas('stock_movements', ['sku' => 'IMP-1', 'type' => 'import', 'source' => 'import', 'change' => 40]);
    }

    public function test_a_manual_adjustment_needs_a_reason_counts_once_and_never_goes_below_zero(): void
    {
        $variant = $this->variant(10);
        $admin = $this->admin();
        $form = ['direction' => 'remove', 'quantity' => 4, 'reason' => 'damaged', 'note' => 'Box fell', 'request_key' => 'f47ac10b-58cc-4372-a567-0e02b2c3d479'];
        $url = route('admin.inventory.movements.adjust', $variant);
        $this->actingAs($admin)->post($url, ['note' => ''] + $form)->assertSessionHasErrors('note');
        $this->actingAs($admin)->post($url, $form)->assertSessionHas('success');
        $this->actingAs($admin)->post($url, $form)->assertSessionHas('success', 'This change was already recorded.');
        $this->assertSame(6, $variant->fresh()->stock_quantity);
        $this->actingAs($admin)->post($url, ['quantity' => 7, 'request_key' => 'f47ac10b-58cc-4372-a567-0e02b2c3d470'] + $form)->assertSessionHas('error');
        $this->assertSame(6, $variant->fresh()->stock_quantity);

        $this->actingAs($admin)->get(route('admin.inventory.movements.show', $variant))->assertOk()->assertSee('Box fell');
        $this->actingAs($admin)->get(route('admin.inventory.movements.index', ['type' => 'adjustment']))->assertOk()->assertSee('Out: <strong>4</strong>', false);
        $this->assertStringContainsString('Box fell', $this->actingAs($admin)->get(route('admin.inventory.movements.export'))->streamedContent());
        $this->assertBalanced($variant);
    }

    public function test_adding_units_to_a_variant_that_is_switched_off_says_so(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $variant = $this->variant(0, 100);
        $add = fn () => $this->actingAs($admin)->post(route('admin.inventory.movements.adjust', $variant), ['direction' => 'add', 'quantity' => 5, 'reason' => 'stock_received', 'note' => 'Delivery', 'request_key' => (string) Str::uuid()]);

        $add()->assertSessionHas('success', 'Stock is now 5.');
        $variant->update(['stock_status' => 'out_of_stock']);
        $this->assertStringContainsString('Customers still cannot buy it', $add()->getSession()->get('success'));
        $this->assertSame([10, 'out_of_stock'], [$variant->fresh()->stock_quantity, $variant->fresh()->stock_status]);
    }

    public function test_checkout_records_the_sale(): void
    {
        $variant = $this->variant(5, 600);
        $customer = User::factory()->create();
        $address = Address::forceCreate(['user_id' => $customer->id, 'type' => 'shipping', 'name' => 'A', 'phone' => '9999999999', 'address_line_1' => 'x', 'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001', 'is_default' => true]);
        $this->actingAs($customer)->post(route('cart.items.store'), ['variant_id' => $variant->id, 'product_variant_id' => $variant->id, 'quantity' => 2]);
        $this->actingAs($customer)->post(route('checkout.store'), ['address_id' => $address->id, 'payment_method' => 'cod'])->assertSessionHasNoErrors();
        $row = $this->last();
        $this->assertSame(['sale', -2, 3, 'storefront', $customer->id, 'Customer'], [$row->type, $row->change, $row->quantity_after, $row->source, $row->user_id, $row->actor_name]);
        $this->assertNotNull($row->order_id);
        $this->assertBalanced($variant);
    }

    public function test_a_cart_that_another_request_already_ordered_is_not_ordered_again(): void
    {
        $variant = $this->variant(5, 600);
        $customer = User::factory()->create();
        $address = Address::forceCreate(['user_id' => $customer->id, 'type' => 'shipping', 'name' => 'A', 'phone' => '9999999999', 'address_line_1' => 'x', 'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001', 'is_default' => true]);
        $this->actingAs($customer)->post(route('cart.items.store'), ['variant_id' => $variant->id, 'product_variant_id' => $variant->id, 'quantity' => 2]);

        // The other tab wins after this request has read the cart, just before it writes the order.
        $first = null;
        DB::listen(function ($query) use (&$first, $customer) {
            if ($first === null && str_contains($query->sql, 'from') && preg_match('/^select .?id.? from .?carts/', $query->sql)) {
                $first = true;
                CartItem::where('cart_id', $customer->cart->id)->delete();
            }
        });
        $this->actingAs($customer)->post(route('checkout.store'), ['address_id' => $address->id, 'payment_method' => 'cod'])->assertSessionHas('error');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(5, $variant->fresh()->stock_quantity);
    }

    public function test_a_change_saved_past_the_service_is_still_recorded(): void
    {
        $variant = $this->variant(5);
        $variant->update(['stock_quantity' => 9]);
        $variant->decrement('stock_quantity', 2);
        $this->assertSame(['direct', 'direct'], StockMovement::where('product_variant_id', $variant->id)->orderByDesc('id')->limit(2)->pluck('type')->all());
        $this->assertBalanced($variant);
    }

    public function test_once_means_once_and_history_is_final(): void
    {
        $variant = $this->variant(5);
        $stock = app(StockService::class);
        $this->assertNotNull($stock->change($variant->id, 2, 'return', ['once_key' => 'k']));
        $this->assertNull($stock->change($variant->id, 2, 'return', ['once_key' => 'k']));
        $this->assertSame(7, $variant->fresh()->stock_quantity);

        try {
            $stock->change($variant->id, -8, 'sale');
            $this->fail('Stock went below zero.');
        } catch (InsufficientStock) {
            $this->assertSame(7, $variant->fresh()->stock_quantity);
        }

        $this->expectException(LogicException::class);
        $this->last()->update(['change' => 1]);
    }

    /** Model events see every Eloquent save. A raw query would not be seen, so none may exist. */
    public function test_no_code_writes_stock_with_a_raw_query(): void
    {
        foreach (Finder::create()->files()->in([app_path(), base_path('routes')])->name('*.php') as $file) {
            $this->assertDoesNotMatchRegularExpression('/(->|::)(update|increment|decrement|insert|upsert|updateOrInsert)\(\s*\[?\s*[\'"]stock_quantity[\'"]/', $file->getContents(), $file->getRelativePathname().' changes stock without a movement.');
        }
    }
}
