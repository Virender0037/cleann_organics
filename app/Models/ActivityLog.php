<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One thing that happened in the admin panel. Rows are only ever added. Written by App\Services\Admin\ActivityLogger. */
class ActivityLog extends Model
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const DENIED = 'denied';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Activity log records cannot be changed or deleted.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return ucfirst(str_replace(['_', '.', '-'], ' ', $this->action));
    }
}
