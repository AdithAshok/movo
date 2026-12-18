<?php

namespace App\Domain\Bookings\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';       // sent by someone without bookings.review; a reviewer approves it (Enquiry) or rejects it
    case Enquiry = 'enquiry';
    case Quoted = 'quoted';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';     // a reviewer turned the enquiry down; not a customer cancellation

    public function label(): string
    {
        return $this === self::Pending ? 'Waiting for review' : ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Enquiry => 'neutral',
            self::Quoted => 'info',
            self::Confirmed => 'primary',
            self::Completed => 'success',
            self::Cancelled, self::Rejected => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Pending => 'hourglass',
            self::Enquiry => 'inbox',
            self::Quoted => 'file-text',
            self::Confirmed => 'calendar',
            self::Completed => 'circle-check',
            self::Cancelled => 'circle-x',
            self::Rejected => 'ban',
        };
    }

    /** Details and quotes can still change. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Enquiry, self::Quoted], true);
    }

    /** Still a possible trip: shown on the calendar and counted when checking overlaps. */
    public function isLive(): bool
    {
        return in_array($this, [self::Pending, self::Enquiry, self::Quoted, self::Confirmed], true);
    }

    /** @return list<string> */
    public static function liveValues(): array
    {
        return array_values(array_map(fn (self $c) => $c->value, array_filter(self::cases(), fn (self $c) => $c->isLive())));
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
