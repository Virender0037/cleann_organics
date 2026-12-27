<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product that staff chose to show on another product's page. */
class ProductRelation extends Model
{
    /** The heading shoppers see. Neither claims anything about what other people bought. */
    public const TYPES = ['complementary' => 'Goes Well With', 'similar' => 'You May Also Like'];

    protected $fillable = ['product_id', 'related_product_id', 'type', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'related_product_id');
    }
}
