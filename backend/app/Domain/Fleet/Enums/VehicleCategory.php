<?php

namespace App\Domain\Fleet\Enums;

enum VehicleCategory: string
{
    case Car = 'car';
    case SuvMuv = 'suv_muv';
    case Van = 'van';
    case TempoTraveller = 'tempo_traveller';
    case MiniBus = 'mini_bus';
    case Bus = 'bus';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Car => 'Car / sedan',
            self::SuvMuv => 'SUV / MUV',
            self::Van => 'Van (e.g. Winger)',
            self::TempoTraveller => 'Tempo Traveller',
            self::MiniBus => 'Mini bus',
            self::Bus => 'Bus',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
