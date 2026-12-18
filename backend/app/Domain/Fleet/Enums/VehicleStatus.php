<?php

namespace App\Domain\Fleet\Enums;

/** What the vehicle is doing now, as shown in lists. Derived, never stored (see Vehicle::status()). */
enum VehicleStatus: string
{
    case Available = 'available';
    case Booked = 'booked';       // a duty is scheduled for right now but has not started
    case OnTrip = 'on_trip';      // a duty is in progress
    case InMaintenance = 'in_maintenance';   // a garage visit is open
    case Inactive = 'inactive';
    case Sold = 'sold';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::OnTrip => 'On trip',
            self::InMaintenance => 'In maintenance',
            default => ucfirst($this->value),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Booked => 'info',
            self::OnTrip => 'primary',
            self::InMaintenance => 'warning',
            default => 'neutral',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Available => 'circle-check',
            self::Booked => 'calendar',
            self::OnTrip => 'navigation',
            self::InMaintenance => 'wrench',
            self::Inactive => 'pause',
            self::Sold, self::Archived => 'archive',
        };
    }
}
