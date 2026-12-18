<?php

namespace App\Domain\Telemetry;

use App\Domain\Identity\Models\User;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\TripShare;
use App\Domain\Telemetry\Models\VehiclePosition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Live-location links for passengers. A link shows the vehicle only while its duty is in progress,
 * and only positions from the duty's start: never where the vehicle was before.
 */
final class TripShares
{
    public const SHAREABLE = [DutyStatus::Assigned, DutyStatus::Accepted, DutyStatus::InProgress];

    /** Makes a link and returns its URL: the only time the token exists. */
    public static function create(Duty $duty, bool $showDriverPhone, User $by): string
    {
        if (! in_array($duty->status, self::SHAREABLE, true)) {
            throw ValidationException::withMessages(['share' => 'This trip has ended or was cancelled, so its location cannot be shared.']);
        }
        $token = Str::random(43);   // about 256 bits
        TripShare::create([
            'duty_id' => $duty->id, 'token_hash' => hash('sha256', $token), 'show_driver_phone' => $showDriverPhone,
            // A day after the planned end (or after now, for a duty running late); ending the duty stops it sooner.
            'expires_at' => $duty->planned_end_at->max(now())->addDay(), 'created_by' => $by->id,
        ]);

        return route('track.show', $token);
    }

    /** Turns off every link of the duty. Returns how many were on. */
    public static function revoke(Duty $duty): int
    {
        return self::active($duty)->get()->each(fn (TripShare $share) => $share->update(['revoked_at' => now()]))->count();
    }

    /** @return Builder<TripShare> */
    public static function active(Duty $duty): Builder
    {
        return TripShare::where('duty_id', $duty->id)->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /** Looks the token up in every organisation: the link is the credential. */
    public static function find(string $token): ?TripShare
    {
        return TripShare::withoutGlobalScope('organization')->with('organization')->where('token_hash', hash('sha256', $token))
            ->whereHas('organization', fn ($q) => $q->where('status', 'active'))->first();   // a suspended business shares nothing
    }

    /** live (in progress), pending (not started yet) or ended (finished, cancelled, expired or turned off). */
    public static function state(TripShare $share): string
    {
        $status = $share->duty->status;

        return match (true) {
            $share->revoked_at !== null, $share->expires_at->isPast(), ! in_array($status, self::SHAREABLE, true) => 'ended',
            $status === DutyStatus::InProgress && $share->duty->actual_start_at !== null => 'live',
            default => 'pending',
        };
    }

    /**
     * The route since the duty started and the latest fix, or nothing unless the trip is live.
     *
     * @return array{state: string, points: list<array{0: float, 1: float}>, last: VehiclePosition|null}
     */
    public static function track(TripShare $share): array
    {
        $state = self::state($share);
        if ($state !== 'live') {
            return ['state' => $state, 'points' => [], 'last' => null];
        }
        // shortcut: the newest 3,000 fixes (about two days); thin the line if longer duties need the whole route.
        $positions = VehiclePosition::where('vehicle_id', $share->duty->vehicle_id)->where('fixed_at', '>=', $share->duty->actual_start_at)
            ->orderByDesc('fixed_at')->limit(3000)->get(['vehicle_id', 'fixed_at', 'latitude', 'longitude', 'speed_kmh', 'ignition'])->reverse()->values();

        return ['state' => $state, 'points' => $positions->map(fn (VehiclePosition $p) => [$p->latitude, $p->longitude])->all(), 'last' => $positions->last()];
    }
}
