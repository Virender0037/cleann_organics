<?php

namespace App\Support;

use InvalidArgumentException;

/** Rupees and paise. All sums on money are done in whole paise; decimals are only read and shown. */
final class Money
{
    /** "549.50" → 54950, from the text itself: no binary fraction is ever involved. */
    public static function paise(string|int|float|null $rupees): int
    {
        $text = is_float($rupees) ? number_format($rupees, 2, '.', '') : trim((string) ($rupees ?? '0'));

        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,2})0*)?$/', $text === '' ? '0' : $text, $part)) {
            throw new InvalidArgumentException('Not an amount of money.');
        }

        $paise = (int) $part[2] * 100 + (int) str_pad($part[3] ?? '', 2, '0');

        return $part[1] === '-' ? -$paise : $paise;
    }

    /** 54950 → "549.50", for decimal columns and forms. */
    public static function rupees(int $paise): string
    {
        return ($paise < 0 ? '-' : '').intdiv(abs($paise), 100).'.'.str_pad((string) (abs($paise) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 54950 → 549.5. Only for showing and charts: never add these up. */
    public static function float(int|string|null $paise): float
    {
        return (float) ((int) $paise / 100);
    }

    /** 1234550 → "₹12,345.50" */
    public static function show(int $paise): string
    {
        return ($paise < 0 ? '−' : '').'₹'.number_format(intdiv(abs($paise), 100)).'.'.str_pad((string) (abs($paise) % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Splits an amount in proportion to weights so that the parts add up to it exactly (largest remainders get the
     * leftover paise).
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int>
     */
    public static function split(int $amount, array $weights): array
    {
        $total = array_sum($weights);

        if ($amount === 0 || $total <= 0) {
            return array_map(fn () => 0, $weights);
        }

        $parts = $rest = [];

        foreach ($weights as $key => $weight) {
            $parts[$key] = intdiv($amount * $weight, $total);
            $rest[$key] = ($amount * $weight) % $total;
        }

        arsort($rest);

        foreach (array_slice(array_keys($rest), 0, $amount - array_sum($parts)) as $key) {
            $parts[$key]++;
        }

        return $parts;
    }
}
