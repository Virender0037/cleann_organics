<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderCancellationItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'gross_paise' => 'integer', 'discount_paise' => 'integer', 'tax_paise' => 'integer', 'net_paise' => 'integer'];

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }
}
