<?php

namespace App\Domain\Bookings;

use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Duties;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\People\Models\Driver;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Bookings
{
    /**
     * Move a trip to new dates. Its assigned duties move by the same amounts, re-checked for clashes
     * with the vehicle's and driver's other duties; if any would clash, nothing changes.
     *
     * @return string postponed | preponed | rescheduled
     */
    public static function reschedule(Booking $booking, CarbonInterface $pickup, CarbonInterface $return, string $reason): string
    {
        if (! in_array($booking->status, [BookingStatus::Enquiry, BookingStatus::Quoted, BookingStatus::Confirmed], true)) {
            throw ValidationException::withMessages(['booking' => "The dates of a {$booking->status->label()} booking cannot be changed."]);
        }
        $startShift = $pickup->getTimestamp() - $booking->pickup_at->getTimestamp();
        $endShift = $return->getTimestamp() - $booking->return_at->getTimestamp();
        if ($startShift === 0 && $endShift === 0) {
            throw ValidationException::withMessages(['pickup_at' => 'These are the current dates. Enter the new ones.']);
        }
        $change = $startShift > 0 ? 'postponed' : ($startShift < 0 ? 'preponed' : 'rescheduled');

        DB::transaction(function () use ($booking, $pickup, $return, $reason, $startShift, $endShift, $change) {
            $duties = $booking->duties()->whereIn('status', DutyStatus::blockingValues())->get();
            if ($duties->contains(fn ($duty) => $duty->status === DutyStatus::InProgress)) {
                throw ValidationException::withMessages(['booking' => 'This trip has started, so its dates can no longer change.']);
            }

            $blocks = [];
            foreach ($duties as $duty) {
                // Locked like Duties::assign, so nobody books the same vehicle or driver meanwhile.
                $vehicle = Vehicle::lockForUpdate()->findOrFail($duty->vehicle_id);
                $driver = Driver::lockForUpdate()->findOrFail($duty->driver_id);
                $from = $duty->planned_start_at->copy()->addSeconds($startShift);
                $to = $duty->planned_end_at->copy()->addSeconds($endShift);
                $blocks = [...$blocks, ...($to <= $from ? ["{$duty->number} would end before it starts."] : Duties::blocks($vehicle, $driver, $from, $to, $duty->id))];
                $duty->forceFill(['planned_start_at' => $from, 'planned_end_at' => $to])->save();
            }
            if ($blocks) {
                throw ValidationException::withMessages(['booking' => 'Dates not changed: '.implode(' ', $blocks)]);   // rolls the duties back too
            }

            $booking->forceFill([
                'schedule_change' => $change,
                'previous_pickup_at' => $booking->pickup_at,
                'schedule_reason' => $reason,
                'pickup_at' => $pickup,
                'return_at' => $return,
            ])->save();
        });

        return $change;
    }
}
