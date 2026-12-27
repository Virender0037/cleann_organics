<?php

namespace App\Console\Commands;

use App\Support\ImageSizes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Makes the smaller copies of pictures uploaded before ImageSizes existed, and removes copies nobody needs any more. */
class MakeImageSizes extends Command
{
    protected $signature = 'images:sizes {--dry-run : Only count what is missing} {--limit=0 : Stop after this many pictures}';

    protected $description = 'Make smaller WebP copies of uploaded pictures (the uploads themselves are never changed)';

    private const FOLDERS = ['products', 'categories', 'home-banners', 'settings', 'blogs', 'pages', 'testimonials', 'team-members', 'reels/thumbnails'];

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $made = $missing = $left = 0;
        $limit = (int) $this->option('limit');

        foreach (self::FOLDERS as $folder) {
            foreach ($disk->allFiles($folder) as $path) {
                if (! preg_match('/\.(jpe?g|png|webp)$/i', $path) || str_starts_with($path, 'settings/originals/') || ImageSizes::copies($path)) {
                    continue;
                }

                if ($this->option('dry-run')) {
                    $missing++;

                    continue;
                }

                $why = ImageSizes::make($path);
                $why === null ? $made++ : $left++;

                if ($why !== null && $this->output->isVerbose()) {
                    $this->line("$path: $why");
                }

                if ($limit > 0 && $made >= $limit) {
                    break 2;
                }
            }
        }

        $this->info($this->option('dry-run')
            ? "$missing pictures have no smaller copies. Nothing was changed."
            : "Copies made for $made pictures, $left shown as uploaded, ".ImageSizes::prune().' leftover copies removed.');

        return self::SUCCESS;
    }
}
