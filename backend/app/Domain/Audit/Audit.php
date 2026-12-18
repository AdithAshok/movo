<?php

namespace App\Domain\Audit;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

final class Audit
{
    /** Attributes never written to the audit log, on any model. */
    private const ALWAYS_EXCLUDED = ['id', 'organization_id', 'created_at', 'updated_at', 'password', 'remember_token', 'token_hash',
        'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * Record an entry in the current organisation.
     *
     * @param  array<string, array{0: mixed, 1: mixed}>|null  $changes  field => [old, new]
     */
    public static function record(Model $subject, string $event, ?string $description = null, ?array $changes = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => auth()->id(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'event' => $event,
            'description' => $description,
            'changes' => $changes ?: null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /**
     * Field-by-field [old, new] pairs for a model event, without excluded or hidden attributes.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  list<string>  $excluded
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function diff(array $old, array $new, array $excluded = []): array
    {
        $changes = [];
        foreach (array_diff_key($new + $old, array_flip([...self::ALWAYS_EXCLUDED, ...$excluded])) as $field => $_) {
            $before = self::plain($old[$field] ?? null);
            $after = self::plain($new[$field] ?? null);
            if ($before !== $after) {
                $changes[$field] = [$before, $after];
            }
        }

        return $changes;
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof BackedEnum => $value->value,
            default => $value,
        };
    }
}
