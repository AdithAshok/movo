<?php

namespace App\Domain\Telemetry;

use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Models\PhonePosition;
use App\Domain\Telemetry\Models\VehiclePosition;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The driver's phone as a second GPS while on duty (M2). The driver agrees to a notice once; on each duty the
 * MOVO app gets a code for that one duty and sends positions with it. The code stops working when the duty
 * ends, consent is withdrawn or a new code is made, and the app then stops by itself.
 */
final class PhoneTracking
{
    /** Bump when the notice text changes: drivers are asked again. */
    public const NOTICE = '2026-12-v1';

    /** Fixes the phone itself rates worse than this are kept but not shown on maps. */
    public const SHOW_ACCURACY_M = 50;

    /** A phone fix older than this no longer counts as "sharing now". */
    public const FRESH_SECONDS = 180;

    /** Phone and tracker further apart than this (both fresh) means the phone is probably not in the vehicle. */
    public const APART_METRES = 500;

    public static function hasConsent(Driver $driver): bool
    {
        return $driver->location_notice === self::NOTICE && $driver->location_consent_at !== null;
    }

    public static function consent(Driver $driver): void
    {
        $driver->forceFill(['location_notice' => self::NOTICE, 'location_consent_at' => now()])->save();
    }

    /** Withdraw: no more sharing, and the code of any running duty stops working at once. */
    public static function withdraw(Driver $driver): void
    {
        $driver->forceFill(['location_notice' => null, 'location_consent_at' => null])->save();
        Duty::where('driver_id', $driver->id)->whereNotNull('phone_token_hash')->update(['phone_token_hash' => null]);
    }

    /** A new code for this duty (the old one stops working). Shown once, to the driver's own phone. */
    public static function newCode(Duty $duty): string
    {
        $code = Str::random(48);
        $duty->forceFill(['phone_token_hash' => hash('sha256', $code)])->saveQuietly();

        return $code;
    }

    /** The running duty a code belongs to, in any organisation, or null when it no longer works. */
    public static function dutyFor(string $code): ?Duty
    {
        $duty = Duty::withoutGlobalScope('organization')->where('phone_token_hash', hash('sha256', $code))
            ->whereHas('organization', fn ($q) => $q->where('status', 'active'))->first();   // a suspended business takes nothing

        return $duty?->status === DutyStatus::InProgress ? $duty : null;
    }

    /**
     * Save fixes the phone sent: [t (ms), lat, lng, accuracy m, speed m/s|null, heading|null]. Fixes from before the
     * duty started or from the future are dropped; repeats are ignored.
     *
     * @param  list<array<string, mixed>>  $fixes
     */
    public static function store(Duty $duty, array $fixes): int
    {
        $stored = 0;
        foreach ($fixes as $fix) {
            $at = Carbon::createFromTimestampMs((int) $fix['t'], 'UTC');
            if ($at->lt($duty->actual_start_at) || $at->gt(now()->addMinutes(2))) {
                continue;
            }
            $row = PhonePosition::firstOrCreate(['duty_id' => $duty->id, 'fixed_at' => $at], [
                'vehicle_id' => $duty->vehicle_id, 'latitude' => round((float) $fix['lat'], 6), 'longitude' => round((float) $fix['lng'], 6),
                'accuracy_m' => min(65535, (int) round((float) $fix['acc'])),
                'speed_kmh' => isset($fix['spd']) ? min(300, (int) round((float) $fix['spd'] * 3.6)) : null,
                'heading' => isset($fix['hdg']) ? ((int) round((float) $fix['hdg'])) % 360 : null,
            ]);
            $stored += $row->wasRecentlyCreated ? 1 : 0;
        }

        return $stored;
    }

    /**
     * The latest good phone fix of each running duty's vehicle, while fresh.
     *
     * @param  list<int>  $vehicleIds
     * @return Collection<int, PhonePosition> keyed by vehicle id
     */
    public static function latest(array $vehicleIds): Collection
    {
        if ($vehicleIds === []) {
            return collect();
        }
        $running = Duty::whereIn('vehicle_id', $vehicleIds)->where('status', DutyStatus::InProgress)->pluck('id');

        return PhonePosition::whereIn('duty_id', $running)->where('accuracy_m', '<=', self::SHOW_ACCURACY_M)
            ->where('fixed_at', '>=', now()->subSeconds(self::FRESH_SECONDS))->orderBy('fixed_at')->get()->keyBy('vehicle_id');
    }

    /** The newest fix the phone sent for this duty, good or not: "Sent 8 s ago". */
    public static function lastFor(Duty $duty): ?PhonePosition
    {
        return PhonePosition::where('duty_id', $duty->id)->latest('fixed_at')->first();
    }

    /** Phone and tracker both fresh but far apart: the phone is probably not in the vehicle. */
    public static function apart(?PhonePosition $phone, ?VehiclePosition $tracker): bool
    {
        if (! $phone || ! $tracker || $tracker->fixed_at->lt(now()->subMinutes(5))) {
            return false;
        }

        return Places::metres($phone->latitude, $phone->longitude, $tracker->latitude, $tracker->longitude) > self::APART_METRES;
    }
}
