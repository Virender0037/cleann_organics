<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnEvidence;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Returns: request → decision → parcel back → inspection → refund request. Steps only go forward. Stock comes back only
 * at inspection, only for units marked fit for sale, once. Logistics are recorded by hand: the NimbusPost v2 reference
 * this shop was built from has no reverse pickup.
 */
class ReturnService
{
    public const EVIDENCE_LIMIT = 4;

    public const EVIDENCE_KB = 4096;

    private const DISK = 'local';

    public function __construct(private OrderPolicies $policies, private StockService $stock, private RefundService $refunds) {}

    /**
     * What may be returned of each line and until when. The rule belongs to the product (Returnable, return days),
     * counted from the delivery date.
     *
     * @return array<int, array{units: int, until: ?Carbon, blocked: ?string}>
     */
    public function eligibility(Order $order): array
    {
        $order->loadMissing('items.product');
        $taken = $this->unitsInReturns($order);

        return $order->items->mapWithKeys(function (OrderItem $item) use ($order, $taken) {
            $left = max(0, $item->quantity - ($taken[$item->id] ?? 0));
            $days = (int) ($item->product?->return_days ?? 0);
            $until = $order->delivered_at && $days > 0 ? $order->delivered_at->copy()->addDays($days) : null;

            return [$item->id => ['units' => $left, 'until' => $until, 'blocked' => match (true) {
                $order->order_status !== 'delivered' || ! $order->delivered_at => 'The order is not delivered yet.',
                ! $item->product?->is_returnable || $days === 0 => 'This product cannot be returned.',
                $until->isPast() => 'The return period ended on '.$until->inStoreTime()->format('d M Y').'.',
                $left === 0 => 'Everything of this item is already in a return.',
                default => null,
            }]];
        })->all();
    }

    /**
     * @param  array<int, array{quantity: int, reason?: ?string}>  $lines  by order item id
     * @param  list<UploadedFile>  $photos
     * @param  array{staff?: User, override_reason?: ?string, internal_note?: ?string, customer_message?: ?string}  $staff
     */
    public function request(Order $order, array $lines, string $reason, array $photos = [], array $staff = []): ReturnRequest
    {
        $by = $staff['staff'] ?? null;
        $override = trim((string) ($staff['override_reason'] ?? ''));

        if (! $by && ! $this->policies->on('customer_returns')) {
            throw new NotAllowed('Online returns are not available. Please contact us.');
        }

        if (count($photos) > self::EVIDENCE_LIMIT) {
            throw new NotAllowed('Add at most '.self::EVIDENCE_LIMIT.' photos.');
        }

        $stored = [];

        try {
            return DB::transaction(function () use ($order, $lines, $reason, $photos, $staff, $by, $override, &$stored) {
                // Locked, so two requests for the last unit cannot both pass.
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $lines = array_filter($lines, fn (array $line) => (int) ($line['quantity'] ?? 0) !== 0);
                $eligible = $this->eligibility($order);

                if ($lines === []) {
                    throw new NotAllowed('Choose at least one item to return.');
                }

                foreach ($lines as $itemId => $line) {
                    $rule = $eligible[$itemId] ?? throw new NotAllowed('That item is not part of this order.');

                    // An override lifts the shop's policy (product, period). It never lifts facts: delivered, and no more units than bought.
                    if ($rule['blocked'] !== null && ! ($by && $override !== '' && $order->order_status === 'delivered' && $rule['units'] > 0)) {
                        throw new NotAllowed($rule['blocked']);
                    }

                    if ($line['quantity'] < 1 || $line['quantity'] > $rule['units']) {
                        throw new NotAllowed('At most '.$rule['units'].' of this item can be returned.');
                    }
                }

                $amounts = new LineAmounts($order);
                $before = $this->unitsInReturns($order);
                $return = ReturnRequest::create([
                    'order_id' => $order->id, 'user_id' => $order->user_id, 'return_number' => 'RET-'.now()->format('Ymd').'-'.strtoupper(Str::random(8)),
                    'reason' => $reason, 'status' => 'requested', 'requested_by_type' => $by ? 'staff' : 'customer',
                    'created_by' => $by?->id, 'created_by_name' => $by?->name, 'override_reason' => $override ?: null,
                    'admin_note' => $staff['internal_note'] ?? null, 'customer_message' => $staff['customer_message'] ?? null,
                ]);
                $total = 0;

                foreach ($lines as $itemId => $line) {
                    $value = $amounts->forUnits($itemId, (int) $line['quantity'], $before[$itemId] ?? 0)['net'];
                    $total += $value;
                    $return->items()->create(['order_item_id' => $itemId, 'quantity' => (int) $line['quantity'], 'reason' => $line['reason'] ?? null, 'refund_amount' => Money::rupees($value)]);
                }

                $return->update(['refund_amount' => Money::rupees($total)]);

                foreach ($photos as $photo) {
                    $return->evidence()->create($stored[] = $this->storePhoto($photo) + ['uploaded_by' => $by?->id ?? $order->user_id]);
                }

                return $return;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete(array_column($stored, 'path'));

            throw $e;
        }
    }

    public function approve(ReturnRequest $return, User $by): ReturnRequest
    {
        return $this->step($return, ['requested', 'under_review'], fn (ReturnRequest $return) => $return->update(['status' => 'approved', 'approved_at' => now(), 'decided_by' => $by->id, 'decider_name' => $by->name]), 'This return is already decided.');
    }

    public function review(ReturnRequest $return): ReturnRequest
    {
        return $this->step($return, ['requested'], fn (ReturnRequest $return) => $return->update(['status' => 'under_review']), 'This return is already under review or decided.');
    }

    public function reject(ReturnRequest $return, User $by, string $why): ReturnRequest
    {
        return $this->step($return, ['requested', 'under_review'], fn (ReturnRequest $return) => $return->update(['status' => 'rejected', 'rejected_at' => now(), 'decided_by' => $by->id, 'decider_name' => $by->name, 'customer_message' => $why]), 'This return is already decided.');
    }

    /** Records by hand where the parcel is. @param array{courier_name?: ?string, courier_reference?: ?string, pickup_date?: ?string} $details */
    public function logistics(ReturnRequest $return, string $to, array $details): ReturnRequest
    {
        return $this->step($return, ReturnRequest::LOGISTICS, function (ReturnRequest $return) use ($to, $details) {
            $now = array_search($return->status, ReturnRequest::LOGISTICS, true);
            $next = array_search($to, ReturnRequest::LOGISTICS, true);

            if ($next === false || $next < $now || $to === 'approved' || $return->status === 'received') {
                throw new NotAllowed('A return only moves forward.');
            }

            $return->fill(array_filter($details, fn ($value) => filled($value)));
            $return->status = $to;

            if (in_array($to, ['picked_up', 'received'], true)) {
                $return->{$to.'_at'} ??= now();
            }

            $return->save();
        }, 'Approve the return first.');
    }

    /** @param array<int, array{accepted: int, restock: int, note?: ?string}> $results by return item id */
    public function inspect(ReturnRequest $return, User $by, array $results, ?string $note): ReturnRequest
    {
        return $this->step($return, ['received'], function (ReturnRequest $return) use ($by, $results, $note) {
            $order = Order::with('items')->findOrFail($return->order_id);
            $amounts = new LineAmounts($order);
            $total = 0;

            foreach ($return->items()->with('orderItem')->get()->sortBy('orderItem.product_variant_id') as $item) {
                /** @var ReturnItem $item */
                $result = $results[$item->id] ?? throw new NotAllowed('Enter a result for every item.');
                [$accepted, $restock] = [(int) $result['accepted'], (int) $result['restock']];

                if ($accepted < 0 || $accepted > $item->quantity || $restock < 0 || $restock > $item->quantity) {
                    throw new NotAllowed('A result cannot be more than the units returned.');
                }

                // The same share the request was made with, in proportion to what was accepted.
                $value = $accepted === $item->quantity ? Money::paise($item->refund_amount) : intdiv(Money::paise($item->refund_amount) * $accepted, max(1, $item->quantity));
                $total += $value;
                $item->update(['accepted_quantity' => $accepted, 'restocked_quantity' => $restock, 'condition_note' => $result['note'] ?? null, 'refund_amount' => Money::rupees($value)]);

                if ($restock > 0 && $item->orderItem?->product_variant_id) {
                    $this->stock->change($item->orderItem->product_variant_id, $restock, 'return', ['order_id' => $return->order_id, 'return_id' => $return->id, 'reason' => 'Return '.$return->return_number.' inspected', 'once_key' => 'return-item:'.$item->id]);
                }
            }

            $return->update(['status' => 'quality_inspection', 'inspected_at' => now(), 'inspector_name' => $by->name, 'inspection_note' => $note, 'refund_amount' => Money::rupees($total)]);
        }, 'Record the parcel as received first.');
    }

    /** Opens the refund for the accepted items. It still needs approval like any other refund. */
    public function requestRefund(ReturnRequest $return, User $by): ReturnRequest
    {
        return $this->step($return, ['quality_inspection'], function (ReturnRequest $return) use ($by) {
            $payment = $return->order->payment;
            $amount = Money::paise($return->refund_amount);

            if ($amount <= 0) {
                throw new NotAllowed('No item was accepted, so there is nothing to refund. Close the return instead.');
            }

            if (! $payment || $payment->status !== 'paid') {
                throw new NotAllowed('No payment is recorded for this order, so there is nothing to refund yet.');
            }

            $this->refunds->request($payment, $amount, 'return', 'Return '.$return->return_number, 'return:'.$return->id, $by, ['return' => $return]);
            $return->update(['status' => 'refund_pending']);
        }, 'Inspect the return first.');
    }

    public function close(ReturnRequest $return): ReturnRequest
    {
        return $this->step($return, ['quality_inspection', 'refunded'], fn (ReturnRequest $return) => $return->update(['status' => 'closed', 'closed_at' => now()]), 'This return cannot be closed yet.');
    }

    /** Units per order item in returns that were not rejected. */
    private function unitsInReturns(Order $order): array
    {
        return ReturnItem::query()->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->where('returns.order_id', $order->id)->where('returns.status', '!=', 'rejected')
            ->groupBy('order_item_id')->selectRaw('order_item_id, SUM(return_items.quantity) as units')->pluck('units', 'order_item_id')->map(fn ($units) => (int) $units)->all();
    }

    /** The type comes from the bytes, the name from us. Re-encoding drops anything hidden in the file, including where the photo was taken. */
    private function storePhoto(UploadedFile $photo): array
    {
        $bytes = (string) file_get_contents($photo->getRealPath());
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] * $info[1] > 50_000_000 || strlen($bytes) > self::EVIDENCE_KB * 1024) {
            throw new NotAllowed('Photos must be JPEG, PNG or WebP, at most 4 MB each.');
        }

        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            throw new NotAllowed('One of the photos could not be read.');
        }

        // Phones store "turn me" in the data we are about to drop.
        $turn = $mime === 'image/jpeg' && function_exists('exif_read_data') ? [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($photo->getRealPath())['Orientation'] ?? 1)] ?? 0 : 0;
        $image = $turn ? imagerotate($image, $turn, 0) : $image;
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 88), 'image/png' => imagepng($image), default => imagewebp($image, null, 88),
        };
        $clean = (string) ob_get_clean();
        $path = 'return-evidence/'.Str::uuid().'.'.$extension;

        if (! Storage::disk(self::DISK)->put($path, $clean)) {
            throw new NotAllowed('A photo could not be saved. Please try again.');
        }

        return ['path' => $path, 'mime' => $mime, 'size' => strlen($clean)];
    }

    /** Callers check first who is looking. */
    public function photo(ReturnEvidence $evidence)
    {
        abort_unless(Storage::disk(self::DISK)->exists($evidence->path), 404);

        return Storage::disk(self::DISK)->response($evidence->path, 'return-photo-'.$evidence->id, [
            'Content-Type' => $evidence->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    private function step(ReturnRequest $return, array $from, callable $work, string $otherwise): ReturnRequest
    {
        return DB::transaction(function () use ($return, $from, $work, $otherwise) {
            Payment::where('order_id', $return->order_id)->lockForUpdate()->get(['id']);
            Order::whereKey($return->order_id)->lockForUpdate()->first(['id']);
            $current = ReturnRequest::whereKey($return->id)->lockForUpdate()->firstOrFail();

            if (! in_array($current->status, $from, true)) {
                throw new NotAllowed($otherwise);
            }

            $work($current);

            return $current->fresh();
        }, 3);
    }
}
