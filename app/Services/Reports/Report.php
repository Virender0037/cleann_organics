<?php

namespace App\Services\Reports;

use App\Support\Money;
use App\Support\StoreTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * One operations report: its filters, query, columns and totals. The page and the CSV file are both made from the same
 * query and columns, so they cannot show different figures. Amounts are whole paise everywhere.
 *
 * Column: key => [label, type, value]. Types: text, number, money (paise), date (a UTC instant), day (Y-m-d), order, status.
 */
abstract class Report
{
    public const ALL = [
        'collections' => CollectionsReport::class,
        'refunds' => RefundsReport::class,
        'cod-collections' => CodReport::class,
        'bank-transfers' => BankTransferReport::class,
        'reconciliation' => ReconciliationReport::class,
        'cancellations' => CancellationsReport::class,
        'cancelled-orders' => CancelledOrdersReport::class,
        'return-inspections' => ReturnInspectionReport::class,
        'returns-to-origin' => ReturnToOriginReport::class,
    ];

    public string $title;

    public string $subtitle;

    public string $empty = 'Nothing found for these filters.';

    /** How the figures are made, shown under the table. */
    public string $note = '';

    public ?string $searchFor = 'Order number or customer';

    /** @var array<string, mixed> validated filter values */
    protected array $filters = [];

    protected ?Carbon $from = null;

    protected ?Carbon $to = null;

    /** @return array<string, array{0: string, 1: array<string, string>}> name => [label, options] */
    public function selects(): array
    {
        return [];
    }

    /** Rows in the order they are shown. */
    abstract public function query();

    /** @return array<string, array{0: string, 1: string, 2: \Closure}> */
    abstract public function columns(): array;

    /** @return list<array{0: string, 1: string, 2?: string}> label, value, note */
    abstract public function summary(): array;

    public function rows(): iterable
    {
        // By id instead of by page number: just as fast at the end of a long list, and no row is skipped or repeated when
        // something is added meanwhile.
        $query = $this->query();

        return $query instanceof Builder ? $query->reorder()->lazyByIdDesc(500, $query->getModel()->getQualifiedKeyName(), $query->getModel()->getKeyName()) : $query->get();
    }

    public function read(Request $request): static
    {
        $rules = ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'search' => ['nullable', 'string', 'max:100']];

        foreach ($this->selects() as $name => [, $options]) {
            $rules[$name] = ['nullable', 'in:'.implode(',', array_keys($options))];
        }

        $this->filters = $request->validate($rules);
        $from = $this->filters['from'] ?? null;
        $to = $this->filters['to'] ?? null;

        // Without dates: the current month.
        $this->from = $from ? StoreTime::startOf($from) : ($to ? null : StoreTime::now()->startOfMonth()->utc());
        $this->to = $to ? StoreTime::endOf($to) : ($from ? null : StoreTime::now()->endOfMonth()->utc());

        return $this;
    }

    /** What the date fields show. */
    public function day(string $side): string
    {
        return $this->{$side}?->copy()->setTimezone(StoreTime::zone())->format('Y-m-d') ?? '';
    }

    public function filter(string $name): ?string
    {
        return filled($this->filters[$name] ?? null) ? (string) $this->filters[$name] : null;
    }

    public function shown(string $type, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            $type === 'money' => Money::show((int) $value),
            $type === 'number' => number_format((int) $value),
            $type === 'date' => Carbon::parse($value)->inStoreTime()->format('d M Y, g:i A'),
            $type === 'day' => Carbon::parse($value)->format('d M Y'),
            default => (string) $value,
        };
    }

    public function exported(string $type, mixed $value): string|int|null
    {
        return match (true) {
            $value === null || $value === '' => null,
            $type === 'money' => Money::rupees((int) $value),
            $type === 'number' => (int) $value,
            $type === 'date' => Carbon::parse($value)->inStoreTime()->format('Y-m-d H:i'),
            default => (string) $value,
        };
    }

    protected function between($query, string $column)
    {
        return $query->when($this->from, fn ($q) => $q->where($column, '>=', $this->from))->when($this->to, fn ($q) => $q->where($column, '<=', $this->to));
    }

    /** Matches the order number, customer name or email of an Eloquent query that has an `order` relation. */
    protected function searchOrder($query, ?\Closure $also = null)
    {
        return $query->when($this->filter('search'), function ($query, string $search) use ($also) {
            $like = $this->like($search);
            $query->where(function ($query) use ($like, $also) {
                $query->whereHas('order', fn ($order) => $order->where('order_number', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like)));
                if ($also) {
                    $also($query, $like);
                }
            });
        });
    }

    protected function like(string $search): string
    {
        return '%'.addcslashes(trim($search), '%_\\').'%';
    }
}
