<?php

namespace App\Domain\Operations\Enums;

enum DutyStatus: string
{
    case Assigned = 'assigned';
    case Accepted = 'accepted';      // the driver has seen and accepted it (driver app, R2.4)
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'In progress',
            default => ucfirst($this->value),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Assigned, self::Accepted => 'info',
            self::InProgress => 'primary',
            self::Completed => 'success',
            self::Cancelled => 'neutral',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Assigned => 'user',
            self::Accepted => 'circle-check',
            self::InProgress => 'navigation',
            self::Completed => 'circle-check',
            self::Cancelled => 'circle-x',
        };
    }

    /** Holds the vehicle and driver: blocks overlapping assignments. */
    public function isActive(): bool
    {
        return $this !== self::Cancelled && $this !== self::Completed;
    }

    /** @return list<string> */
    public static function blockingValues(): array
    {
        return [self::Assigned->value, self::Accepted->value, self::InProgress->value];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
