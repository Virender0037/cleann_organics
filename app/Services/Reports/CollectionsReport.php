<?php

namespace App\Services\Reports;

use App\Services\Finance\Ledger;
use App\Support\Money;
use App\Support\StoreTime;
use Illuminate\Support\Facades\DB;

class CollectionsReport extends Report
{
    public string $title = 'Money in and out';

    public string $subtitle = 'Gross and net collections by the day the money moved';

    public string $empty = 'No money was received or returned in this period.';

    public ?string $searchFor = null;

    public string $note = 'Each amount is on the day it was received or paid back, not the day of the order, so a month here can differ from the sales report. Gross collections are all money received, including second payments for an order that was already paid. Net collections are gross collections minus refunds that were processed; refunds that are waiting or failed are not taken off. Razorpay Test Mode is never counted.';

    public function selects(): array
    {
        return ['method' => ['Payment method', Ledger::METHODS]];
    }

    public function query()
    {
        $day = StoreTime::sql('at');
        $in = fn (array $methods) => "SUM(CASE WHEN kind = 'collection' AND method IN ('".implode("', '", $methods)."') THEN paise ELSE 0 END)";

        $days = Ledger::entries($this->from, $this->to, $this->filter('method'))->groupByRaw($day)->selectRaw("$day as day,
            {$in(['razorpay'])} as razorpay, {$in(['cod'])} as cod, {$in(['bank_transfer'])} as bank, {$in(['manual_upi', 'upi'])} as upi,
            SUM(CASE WHEN kind = 'duplicate' THEN paise ELSE 0 END) as twice,
            SUM(CASE WHEN paise > 0 THEN paise ELSE 0 END) as gross,
            -SUM(CASE WHEN paise < 0 THEN paise ELSE 0 END) as refunds,
            SUM(paise) as net");

        return DB::query()->fromSub($days, 'days')->orderByDesc('day');
    }

    public function columns(): array
    {
        $money = fn (string $label, string $key) => [$label, 'money', fn ($row) => $row->$key];

        return [
            'date' => ['Date', 'day', fn ($row) => $row->day],
            'razorpay' => $money('Razorpay', 'razorpay'),
            'cash_on_delivery' => $money('Cash on Delivery', 'cod'),
            'bank_transfer' => $money('Bank transfer', 'bank'),
            'upi' => $money('UPI (old)', 'upi'),
            'second_payments' => $money('Second payments', 'twice'),
            'gross_collections' => $money('Gross', 'gross'),
            'refunds' => $money('Refunds', 'refunds'),
            'net_collections' => $money('Net', 'net'),
        ];
    }

    public function summary(): array
    {
        $t = Ledger::totals($this->from, $this->to, $this->filter('method'));

        return [
            ['Gross collections', Money::show($t['gross']), 'All money received'],
            ['Refunds processed', Money::show($t['refunds'] + $t['duplicate_refunds']), $t['duplicate_refunds'] > 0 ? Money::show($t['duplicate_refunds']).' of it for second payments' : 'Money paid back'],
            ['Net collections', Money::show($t['net']), 'Gross minus refunds'],
            ['Second payments', Money::show($t['duplicates']), 'Customers who paid twice'],
        ];
    }
}
