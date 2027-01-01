<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One change of one variant's stock, with the balance before and after. Written only through StockService. */
class StockMovement extends Model
{
    public const TYPES = [
        'opening_balance' => 'Opening balance',
        'variant_created' => 'New variant',
        'variant_edit' => 'Edited on the variant page',
        'import' => 'Spreadsheet import',
        'adjustment' => 'Manual adjustment',
        'sale' => 'Order placed',
        'expiry' => 'Online order not paid in time',
        'cancellation' => 'Order cancelled',
        'return' => 'Returned item back in stock',
        'direct' => 'Changed outside the stock screens',
    ];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['quantity_before' => 'integer', 'change' => 'integer', 'quantity_after' => 'integer'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Stock movements cannot be changed or deleted. Record a new one.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
