<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One step in the life of a refund. Never changed or deleted. */
class RefundEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Refund history cannot be changed or deleted.');
        static::updating($refuse);
        static::deleting($refuse);
    }
}
