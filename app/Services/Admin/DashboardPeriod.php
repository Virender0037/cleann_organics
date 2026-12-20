<?php

namespace App\Services\Admin;

use App\Support\StoreTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** A reporting period in store time, with the equally long period before it for comparison. */
class DashboardPeriod
{
    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'last_7' => 'Last 7 days',
        'last_30' => 'Last 30 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'custom' => 'Custom range',
    ];

    public const MAX_DAYS = 731;

    public function __construct(
        public readonly string $key,
        public readonly Carbon $firstDay,
        public readonly Carbon $lastDay,
    ) {}

    /** The request must already be validated (DashboardController). */
    public static function fromRequest(Request $request): self
    {
        $today = StoreTime::now()->startOfDay();
        $key = $request->query('period');
        $key = is_string($key) && isset(self::PRESETS[$key]) ? $key : 'last_30';

        if ($key === 'custom') {
            $from = $request->filled('from') ? Carbon::parse((string) $request->query('from'), StoreTime::zone())->startOfDay() : null;
            $to = $request->filled('to') ? Carbon::parse((string) $request->query('to'), StoreTime::zone())->startOfDay() : null;

            $to ??= $today->copy();
            $from ??= $to->copy()->subDays(29);

            return new self($key, $from, $to);
        }

        return match ($key) {
            'today' => new self($key, $today, $today->copy()),
            'yesterday' => new self($key, $today->copy()->subDay(), $today->copy()->subDay()),
            'last_7' => new self($key, $today->copy()->subDays(6), $today),
            'this_month' => new self($key, $today->copy()->startOfMonth(), $today),
            'last_month' => new self($key, $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()),
            default => new self($key, $today->copy()->subDays(29), $today),
        };
    }

    public function days(): int
    {
        return (int) round($this->firstDay->diffInDays($this->lastDay, true)) + 1;
    }

    /** @return array{0: Carbon, 1: Carbon} UTC instants, inclusive */
    public function range(): array
    {
        return [$this->firstDay->copy()->startOfDay()->utc(), $this->lastDay->copy()->endOfDay()->utc()];
    }

    public function previous(): self
    {
        return new self('previous', $this->firstDay->copy()->subDays($this->days()), $this->firstDay->copy()->subDay());
    }

    public function label(): string
    {
        return $this->days() === 1
            ? $this->firstDay->format('d M Y')
            : $this->firstDay->format($this->firstDay->isSameYear($this->lastDay) ? 'd M' : 'd M Y').' – '.$this->lastDay->format('d M Y');
    }

    /** One day is shown by hour, up to about two months by day, anything longer by month. */
    public function bucket(): string
    {
        return match (true) {
            $this->days() === 1 => 'hour',
            $this->days() <= 62 => 'day',
            default => 'month',
        };
    }

    public function bucketFormat(): string
    {
        return ['hour' => '%Y-%m-%d %H', 'day' => '%Y-%m-%d', 'month' => '%Y-%m'][$this->bucket()];
    }

    /** Every bucket in the period, so days without orders are shown as zero instead of being skipped. */
    public function buckets(): array
    {
        $buckets = [];
        $bucket = $this->bucket();
        $cursor = $bucket === 'month' ? $this->firstDay->copy()->startOfMonth() : $this->firstDay->copy()->startOfDay();
        $end = $this->lastDay->copy()->endOfDay();

        while ($cursor <= $end) {
            [$key, $label, $short] = match ($bucket) {
                'hour' => [$cursor->format('Y-m-d H'), $cursor->format('d M, g A'), $cursor->format('g A')],
                'day' => [$cursor->format('Y-m-d'), $cursor->format('D, d M Y'), $cursor->format('d M')],
                default => [$cursor->format('Y-m'), $cursor->format('F Y'), $cursor->format('M y')],
            };
            $buckets[$key] = ['label' => $label, 'short' => $short];

            match ($bucket) {
                'hour' => $cursor->addHour(),
                'day' => $cursor->addDay(),
                default => $cursor->addMonthNoOverflow(),
            };
        }

        return $buckets;
    }
}
