<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One saved state of a page or blog post, or its unpublished draft. Written by ContentDrafts. */
class ContentVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'is_draft' => 'boolean'];
}
