<?php

namespace App\Services\Payment;

use App\Models\Setting;

/**
 * The merchant bank account customers pay into for `bank_transfer` orders, as configured in
 * Admin → Settings → Payment → Bank Transfer (the `payment` settings group). Bank Transfer stays available even when
 * nothing is configured — the order page then falls back to "our team will share bank details with you".
 */
class BankTransferDetails
{
    /** Setting keys in the `payment` group. */
    public const KEYS = [
        'bank_account_name',
        'bank_name',
        'bank_account_number',
        'bank_ifsc',
        'bank_branch',
        'bank_instructions',
    ];

    /** Indian Financial System Code: 4 letters (bank), a 0, then 6 letters/digits (branch). */
    public const IFSC_PATTERN = '/^[A-Z]{4}0[A-Z0-9]{6}$/';

    private const REQUIRED = ['bank_account_name', 'bank_name', 'bank_account_number', 'bank_ifsc'];

    /**
     * Null until every required field (holder, bank, account number, IFSC) is set.
     *
     * @return array{account_name: string, bank_name: string, account_number: string, ifsc: string, branch: ?string, instructions: ?string}|null
     */
    public function details(): ?array
    {
        $settings = Setting::cached('payment');

        $value = fn (string $key) => trim((string) ($settings[$key] ?? ''));

        foreach (self::REQUIRED as $key) {
            if ($value($key) === '') {
                return null;
            }
        }

        return [
            'account_name' => $value('bank_account_name'),
            'bank_name' => $value('bank_name'),
            'account_number' => $value('bank_account_number'),
            'ifsc' => $value('bank_ifsc'),
            'branch' => $value('bank_branch') ?: null,
            'instructions' => $value('bank_instructions') ?: null,
        ];
    }
}
