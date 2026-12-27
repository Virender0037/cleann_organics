<?php

namespace App\Console\Commands;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Product;
use App\Support\ProductUrls;
use App\Support\SlugHistory;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;

/**
 * Tidies product, category and blog addresses that contain spaces, capitals or other characters ("Bamboo Steel Bottle"
 * → "bamboo-steel-bottle"). Dry run unless --force. Every old address is remembered and answers with a 301. When the
 * tidy form is already used, or wanted by an earlier record in the same run, the record is skipped and reported: which
 * of the two keeps the address is a person's decision.
 */
class NormalizeProductSlugs extends Command
{
    protected $signature = 'products:normalize-slugs {--force : Write the changes (default is a dry run)} {--report= : Also write the result to this CSV file}';

    protected $description = 'Convert product, category and blog slugs to lowercase-hyphenated URLs (dry run unless --force)';

    public function handle(): int
    {
        $write = (bool) $this->option('force');
        $rows = [];
        $changed = $skipped = 0;

        foreach (SlugHistory::TYPES as $model => [$type, $route]) {
            $records = $model::query()->withoutGlobalScope(SoftDeletingScope::class)->orderBy('id')->get();
            $used = $records->mapWithKeys(fn (Model $record) => [mb_strtolower((string) $record->slug) => $record->getKey()])->all();

            foreach ($records as $record) {
                $old = (string) $record->slug;

                if (ProductUrls::isTidySlug($old)) {
                    continue;
                }

                $new = ProductUrls::normalizeSlug($old) ?: ProductUrls::normalizeSlug($record->name ?? $record->title);
                $owner = $used[$new] ?? $record->getKey();

                if ($new === '' || $owner !== $record->getKey()) {
                    $skipped++;
                    $rows[] = [$type, $record->getKey(), $old, $new ?: '—', $new === '' ? 'SKIPPED: no usable name' : 'SKIPPED: already used by '.$type.' '.$owner];

                    continue;
                }

                $used[$new] = $record->getKey();

                if ($write) {
                    DB::transaction(function () use ($model, $record, $old, $new) {
                        // Query update: no model events, no updated_at bump, nothing else on the row changes.
                        $model::query()->withoutGlobalScope(SoftDeletingScope::class)->whereKey($record->getKey())->toBase()->update(['slug' => $new]);
                        SlugHistory::remember($record, $old, $new);
                    });
                }

                $changed++;
                $rows[] = [$type, $record->getKey(), $old, $new, $write ? 'UPDATED' : 'would update'];
            }
        }

        if ($rows === []) {
            $this->info('All product, category and blog slugs are already tidy. Nothing to do.');
        } else {
            $this->table(['Type', 'ID', 'Current slug', 'New slug', 'Result'], $rows);
            $this->line(sprintf('%d %s, %d skipped.', $changed, $write ? 'updated' : 'would be updated', $skipped));
        }

        if ($report = $this->option('report')) {
            $file = @fopen(str_starts_with($report, '/') || preg_match('/^[A-Za-z]:/', $report) ? $report : base_path($report), 'w');

            if ($file === false) {
                $this->error('The report file could not be written.');

                return self::FAILURE;
            }

            fputcsv($file, ['type', 'id', 'current_slug', 'new_slug', 'result'], escape: '');
            array_map(fn (array $row) => fputcsv($file, $row, escape: ''), $rows);
            fclose($file);
            $this->line('Report written to '.$report);
        }

        $this->comment($write ? 'Run `php artisan cache:clear` so the sitemap shows the new addresses. Old ones now answer with a 301.' : 'Dry run: nothing was changed. Back up the database, then re-run with --force.');

        return self::SUCCESS;
    }
}
