<?php

namespace App\Domain\Bookings\Enums;

enum BookingStatus: string
{
    case Enquiry = 'enquiry';
    case Quoted = 'quoted';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Enquiry => 'neutral',
            self::Quoted => 'info',
            self::Confirmed => 'primary',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Enquiry => 'inbox',
            self::Quoted => 'file-text',
            self::Confirmed => 'calendar',
            self::Completed => 'circle-check',
            self::Cancelled => 'circle-x',
        };
    }

    /** Details and quotes can still change. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Enquiry, self::Quoted], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
