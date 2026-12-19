<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Support\ProductUrls;
use Illuminate\Console\Command;

/**
 * Tidies product slugs that contain spaces, capitals or other characters ("Bamboo Steel Bottle" →
 * "bamboo-steel-bottle"). Dry run unless --force. Old URLs keep working: ProductController 301-redirects a loosely
 * matching slug to the new one. A slug whose tidy form is already taken by another product is skipped and reported.
 * Products' admin "canonical URL" values are not touched (they are only honoured when they point to a live product).
 */
class NormalizeProductSlugs extends Command
{
    protected $signature = 'products:normalize-slugs {--force : Write the changes (default is a dry run)}';

    protected $description = 'Convert product slugs to lowercase-hyphenated URLs (dry run unless --force)';

    public function handle(): int
    {
        $write = (bool) $this->option('force');
        $rows = [];
        $changed = 0;
        $skipped = 0;

        Product::withTrashed()->orderBy('id')->each(function (Product $product) use (&$rows, &$changed, &$skipped, $write) {
            if (ProductUrls::isTidySlug($product->slug)) {
                return;
            }

            $new = ProductUrls::normalizeSlug($product->slug) ?: ProductUrls::normalizeSlug($product->name);
            $taken = $new === '' || Product::withTrashed()->where('slug', $new)->whereKeyNot($product->id)->exists();

            if ($taken) {
                $skipped++;
                $rows[] = [$product->id, $product->slug, $new ?: '—', 'SKIPPED: already used by another product'];

                return;
            }

            if ($write) {
                // Query update: no model events, no updated_at bump, nothing else on the row changes.
                Product::withTrashed()->whereKey($product->id)->update(['slug' => $new]);
            }

            $changed++;
            $rows[] = [$product->id, $product->slug, $new, $write ? 'UPDATED' : 'would update'];
        });

        if ($rows === []) {
            $this->info('All product slugs are already tidy. Nothing to do.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Current slug', 'New slug', 'Result'], $rows);
        $this->line(sprintf('%d %s, %d skipped.', $changed, $write ? 'updated' : 'would be updated', $skipped));

        if (! $write) {
            $this->comment('Dry run: nothing was changed. Back up the database, then re-run with --force.');
        } else {
            $this->comment('Run `php artisan optimize:clear` if pages are cached. Old URLs now 301 to the new slugs.');
        }

        return self::SUCCESS;
    }
}
