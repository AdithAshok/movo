<?php

namespace App\Domain\Fleet\Enums;

/** Owned by the business, attached by an outside owner, or hired for a trip from another operator. */
enum Ownership: string
{
    case Owned = 'owned';
    case Attached = 'attached';
    case Hired = 'hired';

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
