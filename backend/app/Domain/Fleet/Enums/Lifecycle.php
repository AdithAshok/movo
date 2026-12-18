<?php

namespace App\Domain\Fleet\Enums;

/** The only status a person sets. Booked / on trip / in maintenance are derived from duties and jobs later. */
enum Lifecycle: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Sold = 'sold';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
