<?php

namespace App\Livewire\Audit;

use App\Domain\Audit\AuditLog;
use App\Domain\Tenancy\CurrentOrganization;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Settings > Activity: every audit entry of the current organisation.
 *
 * @extends DataTable<AuditLog>
 */
class ActivityTable extends DataTable
{
    protected string $permission = 'activity.view';

    protected string $emptyTitle = 'No changes recorded yet';

    protected string $emptyText = 'Changes to records will be listed here.';

    public const EVENTS = [
        'created' => 'Created', 'updated' => 'Changed', 'deleted' => 'Deleted',
        'member.joined' => 'Member joined', 'member.updated' => 'Member role or branch changed',
        'member.deactivated' => 'Member deactivated', 'member.reactivated' => 'Member reactivated',
    ];

    protected function query(): Builder
    {
        return AuditLog::query()->with(['user', 'subject']);
    }

    protected function exportName(): string
    {
        return 'activity';
    }

    protected function columns(): array
    {
        $timezone = app(CurrentOrganization::class)->get()->timezone;

        return [
            Column::make('created_at', 'When')->sortable('id')
                ->format(fn (AuditLog $e) => $e->created_at->timezone($timezone)->format('d M Y, H:i'))
                ->export(fn (AuditLog $e) => $e->created_at->timezone($timezone)->format('Y-m-d H:i:s')),
            Column::make('user', 'Who')->format(fn (AuditLog $e) => $e->user->name ?? 'System'),
            Column::make('event', 'What')->sortable()
                ->format(fn (AuditLog $e) => self::EVENTS[$e->event] ?? Str::headline($e->event)),
            Column::make('subject', 'Record')->sortable('subject_type')
                ->format(fn (AuditLog $e) => Str::headline($e->subject_type).(($e->subject->name ?? null) ? ': '.$e->subject->name : '')),
            Column::make('changes', 'Details')
                ->format(fn (AuditLog $e) => Str::limit(collect($e->changes ?? [])
                    ->map(fn ($pair, $field) => Str::headline($field).': '.self::text($pair[0]).' → '.self::text($pair[1]))
                    ->prepend($e->description)->filter()->implode('; '), 140))
                ->export(fn (AuditLog $e) => collect($e->changes ?? [])
                    ->map(fn ($pair, $field) => $field.': '.json_encode($pair[0], JSON_UNESCAPED_UNICODE).' -> '.json_encode($pair[1], JSON_UNESCAPED_UNICODE))
                    ->prepend($e->description)->filter()->implode('; ')),
            Column::make('ip_address', 'IP address')->hidden(),
        ];
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'Yes' : 'No',
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE) ?: '',
        };
    }

    protected function filters(): array
    {
        $people = app(CurrentOrganization::class)->get()->users()->orderBy('name')->pluck('name', 'users.id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all();

        return [
            Filter::make('event', 'What', self::EVENTS, fn (Builder $q, string $v) => $q->where('event', $v)),
            Filter::make('user', 'Who', $people, fn (Builder $q, string $v) => $q->where('user_id', (int) $v)),
        ];
    }

    /**
     * Searches descriptions, changed values, IP addresses and the name of the person.
     *
     * @param  Builder<AuditLog>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $query->where(fn (Builder $q) => $q
            ->where('description', 'like', $like)
            ->orWhere('changes', 'like', $like)
            ->orWhere('ip_address', 'like', $like)
            ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }
}
