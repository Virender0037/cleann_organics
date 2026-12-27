<?php

namespace App\Models;

use App\Services\Content\ContentDrafts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Page extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saved(fn (self $content) => app(ContentDrafts::class)->record($content));
    }

    protected $fillable = [
        'title',
        'slug',
        'content',
        'featured_image',
        'sort_order',
        'status',
        'meta_title',
        'meta_description',
        'canonical_url',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];
}
