<?php

namespace App\Support;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Product;
use App\Models\SlugRedirect;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Remembers old web addresses and sends visitors on to the current one. Each old address points to the record itself,
 * so however often it is renamed there is one redirect, never a chain, and an address in use always wins, never a loop.
 */
final class SlugHistory
{
    /** model => [type, public route] */
    public const TYPES = [
        Product::class => ['product', 'products.show'],
        Category::class => ['category', 'category.show'],
        Blog::class => ['blog', 'singleblog'],
    ];

    public static function watch(): void
    {
        foreach (array_keys(self::TYPES) as $model) {
            $model::updated(function (Model $record) {
                if ($record->wasChanged('slug')) {
                    self::remember($record, (string) $record->getOriginal('slug'), (string) $record->slug);
                }
            });
        }
    }

    public static function remember(Model $record, string $old, string $new): void
    {
        [$type] = self::TYPES[$record::class];

        if ($old === '' || $old === $new) {
            return;
        }

        SlugRedirect::where('type', $type)->where('old_slug', $new)->delete(); // in use again, so no longer an old address
        SlugRedirect::updateOrCreate(['type' => $type, 'old_slug' => $old], ['target_id' => $record->getKey()]);
    }

    /** Where an address that no public record has any more leads, or null. $visible limits it to what the public may see. */
    public static function target(string $model, string $slug, callable $visible): ?string
    {
        $id = SlugRedirect::where('type', self::TYPES[$model][0])->where('old_slug', mb_substr($slug, 0, 255))->value('target_id');
        $current = $id ? $visible($model::query())->whereKey($id)->value('slug') : null;

        return $current !== null && $current !== $slug ? $current : null;
    }

    public static function redirect(Request $request, string $model, string $slug): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect()->to(route(self::TYPES[$model][1], $slug).($query ? '?'.$query : ''), 301);
    }
}
