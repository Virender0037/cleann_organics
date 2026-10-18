<?php

namespace App\Http\Requests\Admin;

use App\Services\Payment\BankTransferDetails;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Only the payment settings the storefront actually reads. Razorpay keys live in .env (shown read-only on the page);
 * the old Stripe / Razorpay-key / currency / enable_* fields are no longer accepted, and their existing rows are left
 * untouched in the database.
 */
class UpdatePaymentSettingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            // IFSC is case-insensitive in practice; store it in the canonical upper case. Account numbers are often
            // pasted with spaces.
            'bank_ifsc' => $this->filled('bank_ifsc') ? strtoupper(trim((string) $this->input('bank_ifsc'))) : null,
            'bank_account_number' => $this->filled('bank_account_number') ? preg_replace('/\s+/', '', (string) $this->input('bank_account_number')) : null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // The four account fields go together: all or nothing (nothing = the order page says our team will share
        // the details).
        $together = fn (string $self) => 'required_with:'.implode(',', array_diff(['bank_account_name', 'bank_name', 'bank_account_number', 'bank_ifsc'], [$self]));

        return [
            // Legacy Manual UPI — only for existing manual_upi orders.
            'upi_id' => ['nullable', 'string', 'max:255'],

            'bank_account_name' => ['nullable', $together('bank_account_name'), 'string', 'max:150'],
            'bank_name' => ['nullable', $together('bank_name'), 'string', 'max:150'],
            'bank_account_number' => ['nullable', $together('bank_account_number'), 'string', 'regex:/^[A-Za-z0-9]{6,34}$/'],
            'bank_ifsc' => ['nullable', $together('bank_ifsc'), 'string', 'regex:'.BankTransferDetails::IFSC_PATTERN],
            'bank_branch' => ['nullable', 'string', 'max:150'],
            'bank_instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_ifsc.regex' => 'Enter a valid 11-character IFSC code (e.g. HDFC0001234).',
            'bank_account_number.regex' => 'Enter a valid account number (6–34 letters or digits, no symbols).',
            'required_with' => 'Fill in all four bank account fields (holder name, bank, account number and IFSC), or leave all of them empty.',
        ];
    }
}
