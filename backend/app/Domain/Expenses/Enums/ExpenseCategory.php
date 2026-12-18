<?php

namespace App\Domain\Expenses\Enums;

enum ExpenseCategory: string
{
    case Fuel = 'fuel';
    case Toll = 'toll';
    case Parking = 'parking';
    case Permit = 'permit';
    case BorderTax = 'border_tax';
    case Food = 'food';
    case Repair = 'repair';
    case Cleaning = 'cleaning';
    case Insurance = 'insurance';
    case VehicleTax = 'vehicle_tax';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BorderTax => 'Border tax',
            self::Permit => 'Permit',
            self::Repair => 'Repair / service',
            self::Food => 'Food / stay',
            self::VehicleTax => 'Road tax / fitness / pollution',
            default => ucfirst($this->value),
        };
    }

    /** Charged to the customer at actuals by default (the tariff says toll, parking and permits are extra). */
    public function billableByDefault(): bool
    {
        return in_array($this, [self::Toll, self::Parking, self::Permit, self::BorderTax], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
