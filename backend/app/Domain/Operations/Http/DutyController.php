<?php

namespace App\Domain\Operations\Http;

use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Phone;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Operations\Duties;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\People\Models\Driver;
use App\Domain\Reports\TripAccount;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Images;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DutyController
{
    public function __construct(private CurrentOrganization $current) {}

    /**
     * Trips: completed (with what is left to settle), running and coming up, newest first, as cards that open the
     * trip sheet. The office's answer to "how did yesterday's trip go".
     */
    public function index(Request $request): View
    {
        $tabs = ['completed' => [DutyStatus::Completed], 'running' => [DutyStatus::InProgress], 'upcoming' => [DutyStatus::Assigned, DutyStatus::Accepted]];
        $show = isset($tabs[$request->query('show')]) ? $request->query('show') : 'completed';
        $q = trim((string) $request->query('q'));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $duties = Duty::with(['vehicle', 'driver', 'booking.customer', 'booking.stops', 'startReading', 'endReading'])
            ->withCount(['expenses as waiting_count' => fn ($e) => $e->where('status', 'submitted')])
            ->withSum(['expenses as bills_minor' => fn ($e) => $e->where('status', '!=', 'rejected')], 'amount_minor')
            ->whereIn('status', $tabs[$show])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('number', 'like', $like)
                ->orWhereHas('booking', fn ($bk) => $bk->where('number', 'like', $like)->orWhere('pickup_location', 'like', $like)->orWhere('drop_location', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)))
                ->orWhereHas('driver', fn ($d) => $d->where('name', 'like', $like))
                ->orWhereHas('vehicle', fn ($v) => $v->where('registration_no', 'like', '%'.preg_replace('/[^A-Za-z0-9]/', '', $q).'%'))))
            ->orderBy(...match ($show) {
                'completed' => ['actual_end_at', 'desc'], 'running' => ['actual_start_at', 'asc'], default => ['planned_start_at', 'asc']
            })
            ->paginate(20)->withQueryString();

        return view('duties.index', [
            'duties' => $duties, 'show' => $show, 'q' => $q,
            'counts' => Duty::whereIn('status', array_merge(...array_values($tabs)))->groupBy('status')->selectRaw('status, COUNT(*) AS n')->toBase()->pluck('n', 'status'),
            // shortcut: one ledger query per card (20 a page); group by duty in SQL if the list grows slow.
            'balances' => $show === 'completed' && $request->user()->can('money.view')
                ? $duties->getCollection()->mapWithKeys(fn (Duty $d) => [$d->id => TripAccount::driverBalance($d)]) : collect(),
        ]);
    }

    /** Assign a vehicle and driver to a confirmed booking. */
    public function store(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->status === BookingStatus::Confirmed, 422, 'Confirm the booking before assigning a vehicle.');
        $org = $this->current->id();
        $outside = $request->input('driver_id') === 'outside';   // the vehicle goes with another operator's driver
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')->where('organization_id', $org)],
            'driver_id' => ['required', $outside ? 'string' : Rule::exists('drivers', 'id')->where('organization_id', $org)],
            'outside_name' => [Rule::requiredIf($outside), 'nullable', 'string', 'max:255'],
            'outside_phone' => [Rule::requiredIf($outside), 'nullable', 'string', 'max:20'],
            'outside_operator' => [Rule::requiredIf($outside), 'nullable', 'string', 'max:255'],
            'planned_start_at' => ['required', 'date'],
            'planned_end_at' => ['required', 'date', 'after:planned_start_at'],
            'driver_pay' => ['nullable', 'string', 'max:20'],
        ], [
            'planned_end_at.after' => 'The end must be after the start.',
            'outside_name.required' => 'Enter the driver\'s name.', 'outside_phone.required' => 'Enter the driver\'s mobile number.',
            'outside_operator.required' => 'Which operator is the driver from?',
        ]);
        $driverId = $outside ? $this->outsideDriver($data)->id : (int) $data['driver_id'];

        $duty = Duties::assign($booking, (int) $data['vehicle_id'], $driverId,
            $this->utc($data['planned_start_at']), $this->utc($data['planned_end_at']), $request->boolean('confirm'), $request->user(),
            $outside ? null : $this->pay($data['driver_pay'] ?? null));   // the other operator pays their own driver

        return to_route('bookings.show', $booking)->with('status', "{$duty->number} assigned.");
    }

    public function show(Duty $duty): View
    {
        return view('duties.show', ['duty' => $duty->load(['booking.customer', 'booking.stops', 'vehicle', 'driver', 'startReading', 'endReading', 'inspections', 'expenses'])]);
    }

    public function start(Request $request, Duty $duty): RedirectResponse
    {
        $data = $this->reading($request);
        Duties::start($duty, $data['km'], $data['at'], $request->file('photo'), $request->user());

        return to_route('duties.show', $duty)->with('status', 'Duty started.');
    }

    public function end(Request $request, Duty $duty): RedirectResponse
    {
        $data = $this->reading($request);
        $ack = $request->validate(['customer_ack_name' => ['nullable', 'string', 'max:255']])['customer_ack_name'] ?? null;
        Duties::end($duty, $data['km'], $data['at'], $request->file('photo'), $ack, $request->user());

        return to_route('duties.show', $duty)->with('status', "Duty completed: {$duty->fresh(['startReading', 'endReading'])?->kilometres()} km.");
    }

    /** The office fixes when a trip really started and ended, and the odometer then (driver started late, ended early…). */
    public function correct(Request $request, Duty $duty): RedirectResponse
    {
        $finished = $duty->status->value === 'completed';
        $data = $request->validate([
            'start_at' => ['required', 'date'],
            'start_km' => ['required', 'integer', 'between:0,9999999'],
            'end_at' => [$finished ? 'required' : 'nullable', 'date'],
            'end_km' => [$finished ? 'required' : 'nullable', 'integer', 'between:0,9999999'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'Say why, for the history.', 'start_km.integer' => 'Enter whole km, for example 48213.', 'end_km.integer' => 'Enter whole km, for example 48213.']);

        Duties::correct($duty->load(['startReading', 'endReading']), $this->utc($data['start_at']), (int) $data['start_km'],
            $finished ? $this->utc($data['end_at']) : null, $finished ? (int) $data['end_km'] : null, $data['reason'], $request->user());

        return to_route('duties.show', $duty)->with('status', 'Trip corrected. GPS figures follow the new times.');
    }

    public function destroy(Request $request, Duty $duty): RedirectResponse
    {
        $reason = $request->validate(['delete_reason' => ['required', 'string', 'max:255']], ['delete_reason.required' => 'Say why, for the history.'])['delete_reason'];
        $booking = $duty->booking;
        Duties::delete($duty, $reason, $request->user());

        return ($booking ? to_route('bookings.show', $booking) : to_route('calendar'))->with('status', "{$duty->number} deleted.");
    }

    /** Change the trip pay; on a completed duty the driver's account follows (old entry reversed, new posted). */
    public function updatePay(Request $request, Duty $duty): RedirectResponse
    {
        $data = $request->validate(['driver_pay' => ['nullable', 'string', 'max:20']]);
        DB::transaction(function () use ($duty, $data, $request) {
            $duty->forceFill(['driver_pay_minor' => $this->pay($data['driver_pay'] ?? null)])->save();
            DriverAccounts::syncPay($duty, $request->user());
        });

        return to_route('duties.show', $duty)->with('status', 'Driver pay saved.');
    }

    public function cancel(Request $request, Duty $duty): RedirectResponse
    {
        Duties::cancel($duty, $request->validate(['cancel_reason' => ['required', 'string', 'max:255']])['cancel_reason']);

        return to_route('duties.show', $duty)->with('status', 'Duty cancelled. The vehicle and driver are free again.');
    }

    public function slip(Duty $duty): Response
    {
        $duty->load(['booking.customer', 'booking.stops', 'vehicle', 'driver', 'startReading', 'endReading']);

        return Pdf::loadView('duties.slip-pdf', ['duty' => $duty, 'organization' => $this->current->get(), 'timezone' => $this->current->get()->timezone])
            ->setPaper('a4')->setOption('isFontSubsettingEnabled', true)
            ->stream(Str::slug($duty->number).'.pdf');
    }

    public function photo(Duty $duty, OdometerReading $reading): StreamedResponse
    {
        abort_unless($reading->duty_id === $duty->id && $reading->photo_path, 404);

        return Storage::disk('local')->response($reading->photo_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** 14 days, vehicles down the side: who is where, and which bookings still need a vehicle. */
    public function calendar(Request $request): View
    {
        $timezone = $this->current->get()->timezone;
        $from = CarbonImmutable::parse($request->query('from') ?: $this->current->today()->toDateString(), $timezone)->startOfDay();
        $to = $from->addDays(14);

        return view('duties.calendar', [
            'from' => $from,
            'days' => collect(range(0, 13))->map(fn ($i) => $from->addDays($i)),
            'vehicles' => Vehicle::whereNull('archived_at')->where('lifecycle_status', 'active')->orderBy('registration_no')->get(),
            'duties' => Duty::with(['booking', 'driver', 'vehicle'])->where('status', '!=', 'cancelled')
                ->where('planned_start_at', '<', $to->utc())->where('planned_end_at', '>', $from->utc())->get()->groupBy('vehicle_id'),
            'unassigned' => Booking::with('customer')->where('status', BookingStatus::Confirmed)
                ->where('pickup_at', '<', $to->utc())->where('return_at', '>', $from->utc())
                ->whereDoesntHave('duties', fn ($q) => $q->where('status', '!=', 'cancelled'))->orderBy('pickup_at')->get(),
            // Every trip still on, enquiries included, so a new enquiry can be checked against what is already promised.
            'bookings' => $request->user()->can('bookings.view')
                ? Booking::with(['customer', 'stops'])->whereIn('status', BookingStatus::liveValues())
                    ->where('pickup_at', '<', $to->utc())->where('return_at', '>', $from->utc())->orderBy('pickup_at')->get()
                : collect(),
            'timezone' => $timezone,
        ]);
    }

    /** @return array{km: int, at: Carbon} */
    private function reading(Request $request): array
    {
        $data = $request->validate([
            'reading_km' => ['required', 'integer', 'between:0,9999999'],
            'read_at' => ['nullable', 'date'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:10240', function (string $attribute, mixed $file, Closure $fail) {
                if ($file instanceof UploadedFile && Images::tooLarge($file)) {
                    $fail('This photo is too large. Take it in the camera\'s normal mode.');
                }
            }],
        ], ['reading_km.required' => 'Enter the odometer reading in km.', 'reading_km.integer' => 'Enter whole km, for example 48213.']);

        return ['km' => (int) $data['reading_km'], 'at' => isset($data['read_at']) ? $this->utc($data['read_at']) : Carbon::now()];
    }

    private function pay(?string $input): ?int
    {
        if (blank($input)) {
            return null;
        }

        return Money::toMinor($input) ?? throw ValidationException::withMessages(['driver_pay' => 'Enter the pay in rupees, for example 1500.']);
    }

    /**
     * Another operator's driver, kept as a driver record marked with the operator (reused by phone number).
     *
     * @param  array<string, mixed>  $data
     */
    private function outsideDriver(array $data): Driver
    {
        $phone = Phone::normalize($data['outside_phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['outside_phone' => 'Enter a 10-digit Indian mobile number.']);
        }
        $driver = Driver::where('phone', $phone)->first();
        if ($driver && ! $driver->isOutside()) {
            throw ValidationException::withMessages(['outside_phone' => "This is {$driver->name}'s number, one of your drivers. Choose them in the list."]);
        }
        $driver ??= new Driver(['phone' => $phone]);
        $driver->fill(['name' => $data['outside_name'], 'status' => 'active'])->forceFill(['operator_name' => $data['outside_operator'], 'archived_at' => null])->save();

        return $driver;
    }

    private function utc(string $local): Carbon
    {
        return Carbon::parse($local, $this->current->get()->timezone)->utc();
    }
}
