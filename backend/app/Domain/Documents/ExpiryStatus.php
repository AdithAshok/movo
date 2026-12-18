<?php

namespace App\Domain\Documents;

use Carbon\CarbonInterface;

/** Status of anything with an expiry date: licences now, documents and permits later. */
enum ExpiryStatus: string
{
    case Valid = 'valid';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case Missing = 'missing';

    public const WARN_DAYS = 30;

    /** $today must be the organisation's local date (CurrentOrganization::today()). */
    public static function for(?CarbonInterface $expiresOn, CarbonInterface $today): self
    {
        if ($expiresOn === null) {
            return self::Missing;
        }

        // Compare calendar dates, not instants: a DATE column is midnight UTC, today is midnight local.
        $expires = $expiresOn->toDateString();

        return match (true) {
            $expires < $today->toDateString() => self::Expired,
            $expires <= $today->copy()->addDays(self::WARN_DAYS)->toDateString() => self::Expiring,
            default => self::Valid,
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Valid => 'success',
            self::Expiring => 'warning',
            self::Expired, self::Missing => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Valid => 'circle-check',
            self::Expiring => 'clock',
            self::Expired => 'circle-alert',
            self::Missing => 'file-warning',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
