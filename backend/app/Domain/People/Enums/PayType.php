<?php

namespace App\Domain\People\Enums;

enum PayType: string
{
    case Monthly = 'monthly';
    case Daily = 'daily';
    case PerTrip = 'per_trip';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Monthly salary',
            self::Daily => 'Per day',
            self::PerTrip => 'Per trip',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
