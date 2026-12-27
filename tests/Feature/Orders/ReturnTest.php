<?php

namespace Tests\Feature\Orders;

use App\Models\ActivityLog;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Orders\NotAllowed;
use App\Services\Orders\RefundService;
use App\Services\Orders\ReturnService;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

class ReturnTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private ReturnService $returns;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->returns = app(ReturnService::class);
    }

    private function delivered(array $lines, float $discount = 0, array $with = [])
    {
        return $this->orderOf($lines, $with + ['order_status' => 'delivered', 'delivered_at' => now()->subDay()], $discount);
    }

    private function refused(callable $work, string $part = ''): void
    {
        try {
            $work();
            $this->fail('This should have been refused.');
        } catch (NotAllowed $e) {
            $this->assertStringContainsString($part, $e->getMessage());
        }
    }

    public function test_customers_cannot_return_until_the_shop_allows_it(): void
    {
        $order = $this->delivered([[$this->variant(), 2]]);
        $line = $order->items[0]->id;
        $this->actingAs($order->user)->get(route('orders.return', $order))->assertNotFound();
        $this->actingAs($order->user)->post(route('orders.return.store', $order), ['reason' => 'x', 'lines' => [$line => ['quantity' => 1]]])->assertSessionHas('error');
        $this->assertDatabaseCount('returns', 0);

        $this->policy(['customer_returns' => '1']);
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertSee('Return items');
        $this->actingAs($order->user)->get(route('orders.return', $order))->assertOk()->assertSee('of 2 to return');
        $this->actingAs($order->user)->post(route('orders.return.store', $order), ['reason' => 'Leaking', 'lines' => [$line => ['quantity' => 1]], 'photos' => [UploadedFile::fake()->image('a.jpg', 60, 40)]])->assertSessionHas('success');
        $this->assertSame(['requested', 'customer'], [ReturnRequest::sole()->status, ReturnRequest::sole()->requested_by_type]);
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertSee('request received');

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('orders.return', $order))->assertNotFound();
        $this->actingAs($stranger)->post(route('orders.return.store', $order), ['reason' => 'x', 'lines' => [$line => ['quantity' => 1]]])->assertNotFound();
    }

    public function test_the_products_own_rule_decides(): void
    {
        $this->policy(['customer_returns' => '1']);
        $ask = fn ($order, $quantity = 1) => $this->returns->request($order, [$order->items[0]->id => ['quantity' => $quantity]], 'x');

        $this->refused(fn () => $ask($this->delivered([[$this->variant(5, 100, ['is_returnable' => false]), 1]])), 'cannot be returned');
        $this->refused(fn () => $ask($this->delivered([[$this->variant(5, 100, ['return_days' => 0]), 1]])), 'cannot be returned');
        $this->refused(fn () => $ask($this->delivered([[$this->variant(), 1]], 0, ['delivered_at' => now()->subDays(8)])), 'ended');
        $this->refused(fn () => $ask($this->orderOf([[$this->variant(), 1]], ['order_status' => 'shipped'])), 'not delivered');
        $this->refused(fn () => $this->returns->request($this->delivered([[$this->variant(), 1]]), [999 => ['quantity' => 1]], 'x'), 'not part');
        $this->refused(fn () => $this->returns->request($this->delivered([[$this->variant(), 1]]), [], 'x'), 'at least one');

        $order = $this->delivered([[$this->variant(), 3]]);
        $this->refused(fn () => $ask($order, -1));
        $first = $ask($order, 2);
        $this->refused(fn () => $ask($order, 2), 'At most 1');
        $ask($order, 1);
        $this->refused(fn () => $ask($order, 1), 'already in a return');
        $this->returns->reject($first, $this->admin(), 'no');
        $this->assertNotNull($ask($order, 2), 'A rejected request frees its units.');
    }

    public function test_the_whole_way_to_the_refund(): void
    {
        $variant = $this->variant(5, 100);
        $order = $this->delivered([[$variant, 3]], 30);
        $admin = $this->admin();
        $return = $this->returns->request($order, [$order->items[0]->id => ['quantity' => 3]], 'Broken', [], ['staff' => $admin]);
        $this->assertSame('270.00', $return->refund_amount);

        $this->refused(fn () => $this->returns->logistics($return, 'received', []), 'Approve');
        $this->returns->approve($return, $admin);
        $this->returns->logistics($return, 'picked_up', ['courier_name' => 'Local', 'courier_reference' => 'R1', 'pickup_date' => '2026-12-26']);
        $this->refused(fn () => $this->returns->logistics($return, 'pickup_pending', []), 'forward');
        $this->refused(fn () => $this->returns->inspect($return, $admin, [], null), 'received');
        $this->returns->logistics($return, 'received', []);
        $this->assertSame(5, $variant->fresh()->stock_quantity, 'Stock waits for the inspection.');

        $item = $return->items()->first();
        $this->refused(fn () => $this->returns->inspect($return, $admin, [$item->id => ['accepted' => 4, 'restock' => 0]], null), 'more than');
        $return = $this->returns->inspect($return, $admin, [$item->id => ['accepted' => 2, 'restock' => 1, 'note' => 'One cracked']], 'ok');
        $this->assertSame(['quality_inspection', '180.00'], [$return->status, $return->refund_amount]);
        $this->assertSame(6, $variant->fresh()->stock_quantity);
        $this->refused(fn () => $this->returns->inspect($return, $admin, [$item->id => ['accepted' => 2, 'restock' => 1]], null));
        $this->assertSame(1, StockMovement::where('type', 'return')->count());

        $this->assertSame('refund_pending', $this->returns->requestRefund($return, $admin)->status);
        $refund = Refund::sole();
        $this->assertSame([18000, 'return', $return->id], [$refund->amount_paise, $refund->source, $refund->return_id]);
        $this->refused(fn () => $this->returns->close($return));

        $refunds = app(RefundService::class);
        $refunds->approve($refund, $this->admin('Other'));
        $this->assertSame('refund_pending', $return->fresh()->status);
        $refunds->recordPayout($refund, $admin, 'upi', 'UTR5');
        $this->assertSame('refunded', $return->fresh()->status);
        $this->assertNotNull($return->fresh()->refunded_at);
        $this->assertSame('closed', $this->returns->close($return)->status);
    }

    public function test_nothing_accepted_means_no_refund(): void
    {
        $order = $this->delivered([[$this->variant(), 1]]);
        $admin = $this->admin();
        $return = $this->returns->request($order, [$order->items[0]->id => ['quantity' => 1]], 'x', [], ['staff' => $admin]);
        $this->returns->approve($return, $admin);
        $this->returns->logistics($return, 'received', []);
        $this->returns->inspect($return, $admin, [$return->items()->first()->id => ['accepted' => 0, 'restock' => 0]], null);
        $this->refused(fn () => $this->returns->requestRefund($return, $admin), 'nothing to refund');
        $this->assertSame('closed', $this->returns->close($return)->status);
    }

    // ------------------------------------------------------------------ Photos

    public function test_photos_are_checked_by_content_cleaned_and_private(): void
    {
        $this->policy(['customer_returns' => '1']);
        $order = $this->delivered([[$this->variant(), 5]]);
        $send = fn (array $photos) => $this->actingAs($order->user)->post(route('orders.return.store', $order), ['reason' => 'x', 'lines' => [$order->items[0]->id => ['quantity' => 1]], 'photos' => $photos]);

        $send([UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo 1;')])->assertSessionHas('error'); // the name says JPEG, the bytes do not
        $send([UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>')])->assertSessionHasErrors('photos.0');
        $send(array_fill(0, 5, UploadedFile::fake()->image('a.png', 5, 5)))->assertSessionHasErrors('photos');
        $send([UploadedFile::fake()->image('big.jpg')->size(5000)])->assertSessionHasErrors('photos.0');
        $this->assertDatabaseCount('returns', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // A real picture with something hidden behind it.
        $real = UploadedFile::fake()->image('ok.jpg', 40, 40);
        file_put_contents($real->getRealPath(), '<?php system("id"); ?>', FILE_APPEND);
        $send([$real])->assertSessionHas('success');
        $photo = ReturnRequest::sole()->evidence->sole();
        $this->assertMatchesRegularExpression('#^return-evidence/[0-9a-f-]{36}\.jpg$#', $photo->path);
        $this->assertStringNotContainsString('<?php', Storage::disk('local')->get($photo->path));
        Storage::disk('public')->assertMissing($photo->path);

        $return = ReturnRequest::sole();
        $url = route('orders.return.photo', [$order, $return, $photo]);
        $this->actingAs($order->user)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertRedirect(route('sign-in'));

        // Another order of the same customer does not open it either, and staff need the permission.
        $other = $this->delivered([[$this->variant(), 1]], 0, ['user_id' => $order->user_id]);
        $this->actingAs($order->user)->get(route('orders.return.photo', [$other, $return, $photo]))->assertNotFound();
        $adminUrl = route('admin.sales.returns.evidence', [$return, $photo]);
        $marketing = User::factory()->create(['role' => 'staff']);
        $marketing->assignRole(Role::findByName('Marketing Manager', AdminAccess::GUARD));
        $this->actingAs($marketing)->get($adminUrl)->assertForbidden();
        $this->actingAs($this->admin())->get($adminUrl)->assertOk();
    }

    // ------------------------------------------------------------------ Opened by staff

    public function test_staff_open_a_return_under_the_same_rules(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Support Sam']);
        $staff->assignRole(Role::findByName('Customer Support', AdminAccess::GUARD));
        $order = $this->delivered([[$this->variant(), 2]]);
        $form = ['reason' => 'Phoned: leaking', 'lines' => [$order->items[0]->id => ['quantity' => 1]], 'internal_note' => 'Regular customer', 'customer_message' => 'Thank you for calling.'];

        $this->actingAs($staff)->get(route('admin.sales.returns.create', ['search' => $order->order_number]))->assertOk()->assertSee($order->user->name);
        $this->actingAs($staff)->get(route('admin.sales.returns.create', ['order' => $order->id]))->assertOk()->assertDontSee('Exception to the return rules');
        $this->actingAs($staff)->post(route('admin.sales.returns.store', $order), $form)->assertSessionHas('success');
        $return = ReturnRequest::sole();
        $this->assertSame(['staff', 'Support Sam', $order->user_id], [$return->requested_by_type, $return->created_by_name, $return->user_id]);
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertSee('Thank you for calling.')->assertDontSee('Regular customer');
        $this->actingAs($staff)->patch(route('admin.sales.returns.status', $return), ['status' => 'approved'])->assertForbidden();

        $late = $this->delivered([[$this->variant(), 1]], 0, ['delivered_at' => now()->subDays(30)]);
        $form['lines'] = [$late->items[0]->id => ['quantity' => 1]];
        $this->actingAs($staff)->post(route('admin.sales.returns.store', $late), $form)->assertSessionHas('error');
        $this->actingAs($staff)->post(route('admin.sales.returns.store', $late), $form + ['override_reason' => 'Because I say so'])->assertForbidden();
        $this->assertDatabaseCount('returns', 1);
    }

    public function test_an_exception_needs_its_permission_and_a_reason_and_is_recorded(): void
    {
        $boss = $this->admin('Boss');
        $late = $this->delivered([[$this->variant(), 1]], 0, ['delivered_at' => now()->subDays(30)]);
        $form = ['reason' => 'x', 'lines' => [$late->items[0]->id => ['quantity' => 1]]];
        $this->actingAs($boss)->post(route('admin.sales.returns.store', $late), $form)->assertSessionHas('error');
        $this->actingAs($boss)->post(route('admin.sales.returns.store', $late), $form + ['override_reason' => 'Courier delivered late'])->assertSessionHas('success');
        $this->assertSame('Courier delivered late', ReturnRequest::sole()->override_reason);
        $this->assertStringContainsString('Courier delivered late', ActivityLog::where('module', 'returns')->get()->toJson());

        // Facts stay facts: not more units than were bought, and only delivered orders.
        $this->actingAs($boss)->post(route('admin.sales.returns.store', $late), $form + ['override_reason' => 'Again please'])->assertSessionHas('error');
        $shipped = $this->orderOf([[$this->variant(), 1]], ['order_status' => 'shipped']);
        $this->actingAs($boss)->post(route('admin.sales.returns.store', $shipped), ['reason' => 'x', 'override_reason' => 'Trust me', 'lines' => [$shipped->items[0]->id => ['quantity' => 1]]])->assertSessionHas('error');
    }
}
