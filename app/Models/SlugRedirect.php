<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An address a product, category or blog post used to have. Written by App\Support\SlugHistory. */
class SlugRedirect extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['type', 'old_slug', 'target_id'];
}
