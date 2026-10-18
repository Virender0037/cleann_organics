<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * DEMO ONLY — design/QA test reviews so the storefront rating badge can be checked locally.
 *
 * Runs only with APP_ENV=local/testing. Every review title starts with "[DEMO]" and every reviewer is a
 * demo-reviewer-N@demo.invalid account, so they are unmistakable and removable:
 *   add (idempotent):  php artisan db:seed --class=DemoReviewSeeder
 *   remove:            php artisan tinker --execute="(new Database\Seeders\DemoReviewSeeder)->remove();"
 * Never run against a database that will be published: these are not real customer feedback.
 */
class DemoReviewSeeder extends Seeder
{
    public const TITLE_PREFIX = '[DEMO] ';

    public const EMAIL_DOMAIN = '@demo.invalid';

    public function run(): void
    {
        // Opt-in for local design QA only — never in production, and not in any other shared environment either.
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('DemoReviewSeeder only runs with APP_ENV=local or testing.');

            return;
        }

        $reviewers = collect(range(1, 5))->map(fn (int $i) => User::firstOrCreate(
            ['email' => 'demo-reviewer-'.$i.self::EMAIL_DOMAIN],
            ['name' => 'Demo Reviewer '.$i, 'password' => Hash::make(Str::random(32)), 'role' => 'customer', 'status' => 'active'],
        ));

        Product::query()->public()->orderBy('id')->limit(6)->get()->each(function (Product $product, int $index) use ($reviewers) {
            // A spread of ratings per product (3–5 reviews) so averages and counts differ between cards.
            $reviewers->take(3 + ($index % 3))->each(function (User $user, int $n) use ($product) {
                ProductReview::updateOrCreate(
                    ['user_id' => $user->id, 'product_id' => $product->id],
                    ['rating' => [5, 4, 5, 3, 4][$n], 'title' => self::TITLE_PREFIX.'Test review', 'review' => 'DEMO review for local design testing — not real customer feedback.', 'status' => 'approved'],
                );
            });
        });

        $this->command?->warn('Seeded DEMO reviews (titles start with "[DEMO]"). Remove them before sharing this database.');
    }

    /** Deletes every demo review and demo reviewer account (force-deletes, including soft-deleted ones). */
    public function remove(): void
    {
        $users = User::query()->where('email', 'like', '%'.self::EMAIL_DOMAIN)->pluck('id');
        ProductReview::withTrashed()->whereIn('user_id', $users)->forceDelete();
        User::query()->whereIn('id', $users)->delete();
    }
}
