<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// NimbusPost documents no webhook, so tracking is polled. Runs only if the server has the Laravel scheduler cron
// (`* * * * * php artisan schedule:run`); without it, admins refresh tracking from the order page.
Schedule::command('nimbuspost:sync-tracking')->hourly()->withoutOverlapping();

// Saved guest carts (GuestCartRecovery) past config('cart.guest_retention_days'). Expired copies are already ignored
// when read, so a missing scheduler cron only leaves old rows behind.
Schedule::command('carts:prune-guest')->daily()->withoutOverlapping();

// Smaller copies of pictures that have none yet, for example files copied in by hand. 02:00 in India.
Schedule::command('images:sizes')->dailyAt('20:30')->withoutOverlapping();

// Notification emails that failed or never left: at most 3 attempts within 2 days.
Schedule::command('notifications:retry')->everyThirtyMinutes()->withoutOverlapping();

// Refunds and courier cancellations whose answer was lost: asks Razorpay and NimbusPost how they ended. Sends nothing.
Schedule::command('orders:reconcile')->everyFifteenMinutes()->withoutOverlapping();

// Online orders whose time to pay is over: Razorpay is asked first, then unpaid items go back in stock.
Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping(15);
