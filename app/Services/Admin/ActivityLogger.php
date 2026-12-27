<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes the admin activity log. Values pass through clean() on the way in, so no caller can store a password, key,
 * token or a customer's contact details: secrets become "[hidden]", personal fields only say that they changed.
 */
class ActivityLogger
{
    private const SECRET = '/pass(word|wd)|secret|token|api_?key|key_id|credential|signature|remember|otp/i';

    private const PERSONAL = '/^(e?mail|email_address|phone|mobile|address|address_line.*|street|landmark|pincode|postal_code|city|full_name|recipient.*|account_number|account_holder|ifsc.*|upi_id|message|delivery_.*|provider_id|ip_address)$/i';

    private const IGNORED = ['id', 'created_at', 'updated_at', 'deleted_at'];

    private ?string $correlation = null;

    private int $written = 0;

    public function correlationId(): string
    {
        return $this->correlation ??= (string) Str::uuid();
    }

    /** Rows written by this request, so the middleware knows whether an action still needs a line. */
    public function written(): int
    {
        return $this->written;
    }

    public function record(
        string $module,
        string $action,
        ?Model $subject = null,
        ?string $label = null,
        array $old = [],
        array $new = [],
        string $outcome = ActivityLog::SUCCESS,
        ?string $note = null,
        ?User $actor = null,
    ): ActivityLog {
        $actor ??= AdminAccess::user();
        $this->written++;
        // An account that has just deleted itself can no longer be pointed at; its name is still recorded.
        $gone = $action === 'deleted' && $subject instanceof User && $actor && $subject->is($actor);

        return ActivityLog::create([
            'user_id' => $gone ? null : $actor?->id,
            'actor_name' => $actor?->name ?? 'System',
            'actor_role' => $actor?->adminRoleName(),
            'module' => $module,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $this->short($label ?? ($subject ? self::labelFor($subject) : null)),
            'old_values' => $this->clean($old) ?: null,
            'new_values' => $this->clean($new) ?: null,
            'outcome' => $outcome,
            'note' => $note === null ? null : mb_substr($note, 0, 500),
            'correlation_id' => $this->correlationId(),
            'ip_address' => request()->ip(),
        ]);
    }

    public static function labelFor(Model $subject): ?string
    {
        if ($subject instanceof User) {
            return $subject->isStaff() ? $subject->name : 'Customer #'.$subject->id;
        }

        foreach (['order_number', 'sku', 'code', 'name', 'title', 'question', 'key', 'slug'] as $field) {
            $value = $subject->getAttributes()[$field] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    public function clean(array $values): array
    {
        $clean = [];

        foreach ($values as $field => $value) {
            if (in_array($field, self::IGNORED, true)) {
                continue;
            }

            $clean[$field] = match (true) {
                $value === null || $value === '' => $value,
                preg_match(self::SECRET, (string) $field) === 1 => '[hidden]',
                preg_match(self::PERSONAL, (string) $field) === 1 => '[personal detail]',
                is_array($value) => $this->clean($value),
                $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
                is_object($value) => $value instanceof \BackedEnum ? $value->value : '[object]',
                is_string($value) => $this->short($value),
                default => $value,
            };
        }

        return $clean;
    }

    private function short(?string $value): ?string
    {
        return $value === null ? null : Str::limit($value, 200);
    }
}
