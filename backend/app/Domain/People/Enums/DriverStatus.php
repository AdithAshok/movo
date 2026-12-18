<?php

namespace App\Domain\People\Enums;

enum DriverStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Left = 'left';

    public function label(): string
    {
        return match ($this) {
            self::Left => 'Left the business',
            default => ucfirst($this->value),
        };
    }

    public function tone(): string
    {
        return $this === self::Active ? 'success' : 'neutral';
    }

    public function icon(): string
    {
        return match ($this) {
            self::Active => 'circle-check',
            self::Inactive => 'pause',
            self::Left => 'archive',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
