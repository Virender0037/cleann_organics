<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Support\ImageDownscaler;
use App\Support\LogoTrimmer;
use App\Support\SiteImages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Applies the upload-time clean-up (LogoTrimmer + ImageDownscaler) to site images that were uploaded before it
 * existed — e.g. the live logo, a 1600×1067 canvas whose artwork fills only a quarter of the height, which is why it
 * rendered tiny. Each file is copied to settings/originals/ first, so it can be restored by hand.
 */
class OptimizeSiteImages extends Command
{
    protected $signature = 'site-images:optimize {--dry-run : Only report what would change}';

    protected $description = 'Trim and downscale the already-uploaded logos/site images (originals are backed up)';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $general = Setting::group('general');

        foreach (SiteImages::UPLOADS as $field => $options) {
            $path = $general[$field] ?? null;

            if (! $path || ! $disk->exists($path)) {
                $this->line(str_pad($field, 14).'not uploaded');

                continue;
            }

            $before = @getimagesize($disk->path($path));
            $label = str_pad($field, 14).$path.' ('.($before ? $before[0].'×'.$before[1] : '?').')';

            if (! $options['trim'] && $options['fit'] === null) {
                $this->line($label.' — left as uploaded');

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line($label.' — would be trimmed/downscaled if needed');

                continue;
            }

            $backup = 'settings/originals/'.basename($path);
            if (! $disk->exists($backup)) {
                $disk->copy($path, $backup);
            }

            $trimmed = $options['trim'] && LogoTrimmer::trim($disk->path($path));
            $scaled = $options['fit'] !== null && ImageDownscaler::fit($disk->path($path), ...$options['fit']);
            clearstatcache();
            $after = @getimagesize($disk->path($path));

            $this->line($label.' → '.($after ? $after[0].'×'.$after[1] : '?')
                .($trimmed ? ' trimmed' : '').($scaled ? ' downscaled' : '').(! $trimmed && ! $scaled ? ' unchanged' : '')
                .'; original kept at '.$backup);
        }

        Setting::forget('general');

        return self::SUCCESS;
    }
}
