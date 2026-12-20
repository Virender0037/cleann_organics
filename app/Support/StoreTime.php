<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The shop's day, as opposed to the server's (UTC). An order placed at 01:00
 * in India belongs to that Indian day, although it is stored as 19:30 UTC of
 * the day before.
 */
class StoreTime
{
    public static function zone(): string
    {
        return (string) config('app.store_timezone', 'UTC');
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::zone());
    }

    /** Start of a store day (given as Y-m-d or any date string), as the UTC instant the database uses. */
    public static function startOf(string $date): Carbon
    {
        return Carbon::parse($date, self::zone())->startOfDay()->utc();
    }

    public static function endOf(string $date): Carbon
    {
        return Carbon::parse($date, self::zone())->endOfDay()->utc();
    }

    /**
     * SQL that formats a UTC column in store time, portable across MariaDB and
     * SQLite. $format may only use %Y %m %d %H, which mean the same in both.
     * $column must never come from user input.
     */
    public static function sql(string $column, string $format = '%Y-%m-%d'): string
    {
        $minutes = (int) (self::now()->utcOffset());

        return DB::connection()->getDriverName() === 'sqlite'
            ? sprintf("strftime('%s', %s, '%+d minutes')", $format, $column, $minutes)
            : sprintf("DATE_FORMAT(DATE_ADD(%s, INTERVAL %d MINUTE), '%s')", $column, $minutes, $format);
    }
}
