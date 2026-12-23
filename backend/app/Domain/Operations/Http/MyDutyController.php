<?php

namespace App\Domain\Operations\Http;

use App\Domain\Expenses\Expenses;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Duties;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\DutyInspection;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\PhoneTracking;
use App\Domain\Telemetry\TripShares;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Images;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The driver's own duties, on their phone. Access comes from the driver record linked to the
 * signed-in user (not from office permissions): a driver only ever sees their own duties.
 */
class MyDutyController
{
    public function index(Request $request): View
    {
        $driver = $this->driver($request);
        $duties = Duty::with(['booking.customer', 'booking.stops', 'vehicle'])->where('driver_id', $driver->id)
            ->where('status', '!=', DutyStatus::Cancelled)->orderBy('planned_start_at')->get();

        $open = $duties->filter(fn (Duty $d) => $d->status !== DutyStatus::Completed);

        return view('my.duties', [
            'driver' => $driver,
            'current' => $open->firstWhere('status', DutyStatus::InProgress) ?? $open->first(),
            'upcoming' => $open->values(),
            'recent' => $duties->where('status', DutyStatus::Completed)->sortByDesc('actual_end_at')->take(5)->values(),
            // The driver sees their own account with the office: trip pay and costs owed to them, cash they hold.
            'balance' => DriverAccounts::balance($driver),
            'statement' => JournalLine::where('journal_lines.account_id', Ledger::account('drivers')->id)->where('journal_lines.driver_id', $driver->id)
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->orderByDesc('journal_entries.entry_date')->orderByDesc('journal_lines.id')->limit(8)
                ->get(['journal_lines.debit_minor', 'journal_lines.credit_minor', 'journal_entries.entry_date', 'journal_entries.narration']),
        ]);
    }

    /** The driver's own expenses and what the office did with them. New ones are added on the running duty. */
    public function expenses(Request $request): View
    {
        $driver = $this->driver($request);

        return view('my.expenses', [
            'expenses' => Expense::with('duty')->where('driver_id', $driver->id)->latest('spent_on')->latest('id')->limit(50)->get(),
            'running' => Duty::where('driver_id', $driver->id)->where('status', DutyStatus::InProgress)->first(),
            'recent' => Duty::with('booking.stops')->where('driver_id', $driver->id)->where('status', DutyStatus::Completed)
                ->where('actual_end_at', '>', now()->subDays(self::LATE_BILL_DAYS))->latest('actual_end_at')->get(),
            'vehicles' => Vehicle::whereNull('archived_at')->orderBy('registration_no')->get(),
            'vehicleId' => Duty::where('driver_id', $driver->id)->latest('planned_start_at')->value('vehicle_id'),   // the one they drive most recently
        ]);
    }

    /** A bill that is not for a trip (diesel between trips, a wash, a puncture): waits for the office like any other. */
    public function looseExpense(Request $request): RedirectResponse
    {
        $driver = $this->driver($request);
        $today = app(CurrentOrganization::class)->today();
        $data = $request->validate([...Expenses::rules(),
            'spent_on' => ['required', 'date', 'after_or_equal:'.$today->copy()->subDays(self::LATE_BILL_DAYS)->toDateString(), 'before_or_equal:'.$today->toDateString()],
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->where('organization_id', app(CurrentOrganization::class)->require())->whereNull('archived_at')],
        ], Expenses::messages() + ['spent_on.required' => 'Which day was it paid?', 'spent_on.before_or_equal' => 'The day cannot be in the future.',
            'spent_on.after_or_equal' => 'Bills older than '.self::LATE_BILL_DAYS.' days go through the office.']);

        Expenses::record([...$data, 'duty_id' => null, 'driver_id' => $driver->id], $request->file('receipt'), $request->user());

        return to_route('my.expenses')->with('status', 'Bill sent to the office for approval.');
    }

    public function show(Request $request, Duty $duty): View
    {
        $this->ensureOwn($request, $duty);

        return view('my.duty', ['duty' => $duty->load(['booking.customer', 'booking.stops', 'vehicle', 'driver', 'startReading', 'endReading', 'expenses'])]);
    }

    public function accept(Request $request, Duty $duty): RedirectResponse
    {
        $this->ensureOwn($request, $duty);
        if ($duty->status !== DutyStatus::Assigned) {
            throw ValidationException::withMessages(['duty' => 'This duty has already been accepted or started.']);
        }
        $duty->forceFill(['status' => DutyStatus::Accepted])->save();

        return to_route('my.duties.show', $duty)->with('status', 'Accepted. The office can see it.');
    }

    /** Vehicle check, odometer and photo in one step. */
    public function start(Request $request, Duty $duty): RedirectResponse
    {
        $this->ensureOwn($request, $duty);
        $items = array_keys(config('inspection.items'));
        $data = $request->validate([
            'reading_km' => ['required', 'integer', 'between:0,9999999'],
            'photo' => $this->photoRules(),
            'check' => ['required', 'array'],
            ...collect($items)->mapWithKeys(fn ($key) => ["check.{$key}" => ['required', Rule::in(['ok', 'problem'])]])->all(),
            'check_notes' => ['nullable', 'string', 'max:1000'],
        ], $this->messages() + ['check.*.required' => 'Mark every item OK or Problem.']);

        $problems = count(array_filter($data['check'], fn ($v) => $v === 'problem'));
        if ($problems > 0 && blank($data['check_notes'] ?? null)) {
            throw ValidationException::withMessages(['check_notes' => 'Describe the problem so the office can act on it.']);
        }

        DB::transaction(function () use ($duty, $data, $items, $problems, $request) {
            Duties::start($duty, (int) $data['reading_km'], Carbon::now(), $request->file('photo'), $request->user());
            DutyInspection::create([
                'duty_id' => $duty->id, 'stage' => 'start',
                'items' => collect($items)->mapWithKeys(fn ($key) => [$key => $data['check'][$key]])->all(),
                'problems' => $problems, 'notes' => $data['check_notes'] ?? null, 'recorded_by' => $request->user()->id,
            ]);
        });

        return to_route('my.duties.show', $duty)->with('status', 'Duty started. Drive safely.');
    }

    public function end(Request $request, Duty $duty): RedirectResponse
    {
        $this->ensureOwn($request, $duty);
        $data = $request->validate([
            'reading_km' => ['required', 'integer', 'between:0,9999999'],
            'photo' => $this->photoRules(),
            'customer_ack_name' => ['required', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], $this->messages() + ['customer_ack_name.required' => 'Ask the customer for their name: it confirms the trip and the km.']);

        DB::transaction(function () use ($duty, $data, $request) {
            Duties::end($duty, (int) $data['reading_km'], Carbon::now(), $request->file('photo'), $data['customer_ack_name'], $request->user());
            if (filled($data['remarks'] ?? null)) {
                $duty->forceFill(['notes' => trim(($duty->notes ? $duty->notes."\n" : '').'Driver: '.$data['remarks'])])->save();
            }
        });

        $duty->load(['startReading', 'endReading']);

        return to_route('my.duties.show', $duty)->with('status', "Duty finished: {$duty->kilometres()} km. Thank you.");
    }

    /**
     * Toll, fuel, parking... during the duty, or a forgotten bill up to LATE_BILL_DAYS after it ended (with the
     * day it was paid). Always waits for the office's approval.
     */
    public function expense(Request $request, Duty $duty): RedirectResponse
    {
        $this->ensureOwn($request, $duty);
        if ($duty->status === DutyStatus::Completed && ! self::takesLateBills($duty)) {
            throw ValidationException::withMessages(['duty' => 'This trip ended more than '.self::LATE_BILL_DAYS.' days ago. Ask the office to add the expense.']);
        }
        if (! in_array($duty->status, [DutyStatus::InProgress, DutyStatus::Completed], true)) {
            throw ValidationException::withMessages(['duty' => 'Add expenses once the duty has started.']);
        }
        $today = app(CurrentOrganization::class)->today();
        $late = $duty->status === DutyStatus::Completed;
        $timezone = app(CurrentOrganization::class)->get()->timezone;
        $data = $request->validate([...Expenses::rules(), 'spent_on' => [Rule::requiredIf($late), 'nullable', 'date',
            'after_or_equal:'.$duty->actual_start_at?->copy()->timezone($timezone)->toDateString(), 'before_or_equal:'.$today->toDateString()]],
            Expenses::messages() + ['spent_on.required' => 'Which day was it paid?', 'spent_on.after_or_equal' => 'Pick a day of this trip.', 'spent_on.before_or_equal' => 'The day cannot be in the future.']);

        Expenses::record([...$data, 'spent_on' => $late ? $data['spent_on'] : $today->toDateString(),
            'vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'driver_id' => $duty->driver_id], $request->file('receipt'), $request->user());

        return to_route('my.duties.show', $duty)->with('status', $late ? 'Bill sent to the office for approval. It shows as added after the trip.' : 'Expense sent to the office for approval.');
    }

    /** A driver may still send a forgotten bill for this many days after the trip ends. */
    public const LATE_BILL_DAYS = 14;

    public static function takesLateBills(Duty $duty): bool
    {
        return $duty->status === DutyStatus::Completed && $duty->actual_end_at?->gt(now()->subDays(self::LATE_BILL_DAYS));
    }

    /** The notice about sharing the phone's location on duty, with Agree or Withdraw. */
    public function location(Request $request): View
    {
        $driver = $this->driver($request);

        return view('my.location', ['driver' => $driver, 'agreed' => PhoneTracking::hasConsent($driver),
            'duty' => $request->integer('duty') ? Duty::where('driver_id', $driver->id)->find($request->integer('duty')) : null]);
    }

    public function consent(Request $request): RedirectResponse
    {
        $driver = $this->driver($request);
        PhoneTracking::consent($driver);
        $duty = $request->integer('duty') ? Duty::where('driver_id', $driver->id)->find($request->integer('duty')) : null;

        return ($duty ? to_route('my.duties.show', $duty) : to_route('my.location'))
            ->with('status', 'Thank you. Your location is shared only while you are on duty.');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        PhoneTracking::withdraw($this->driver($request));

        return to_route('my.location')->with('status', 'Location sharing is off. The office sees "Phone sharing off"; nothing else changes.');
    }

    /**
     * A new code for this duty, handed to the MOVO app on this phone with an Android link (intent). The app asks
     * for location permission and runs until the duty ends.
     */
    public function phone(Request $request, Duty $duty): RedirectResponse
    {
        $this->ensureOwn($request, $duty);
        $driver = $this->driver($request);
        if (! PhoneTracking::hasConsent($driver)) {
            return to_route('my.location', ['duty' => $duty->id]);
        }
        if ($duty->status !== DutyStatus::InProgress) {
            throw ValidationException::withMessages(['duty' => 'Location sharing starts with the duty.']);
        }
        $query = http_build_query(['code' => PhoneTracking::newCode($duty), 'duty' => $duty->number, 'url' => route('phone.positions')]);
        $fallback = rawurlencode(route('my.location', ['app' => 'old']));

        return to_route('my.duties.show', $duty)->with('phone_link', "intent://share?{$query}#Intent;scheme=movo;package=com.wenzaholidays.movo;S.browser_fallback_url={$fallback};end");
    }

    /** A live location link for the passengers of the driver's own duty. */
    public function share(Request $request, Duty $duty): RedirectResponse
    {
        $this->ensureOwn($request, $duty);
        $url = TripShares::create($duty, $request->boolean('show_driver_phone'), $request->user());

        return to_route('my.duties.show', $duty)->with('share_url', $url)->with('status', 'Link made. Send it to the passenger now.');
    }

    public function unshare(Request $request, Duty $duty): RedirectResponse
    {
        $this->ensureOwn($request, $duty);
        TripShares::revoke($duty);

        return to_route('my.duties.show', $duty)->with('status', 'Location sharing turned off.');
    }

    private function driver(Request $request): Driver
    {
        $driver = Driver::where('user_id', $request->user()->id)->whereNull('archived_at')->first();
        abort_if($driver === null, 403, 'Your account is not linked to a driver in this business. Ask the office to give you app access.');

        return $driver;
    }

    private function ensureOwn(Request $request, Duty $duty): void
    {
        abort_unless($duty->driver_id === $this->driver($request)->id, 404);
    }

    /** @return list<mixed> */
    private function photoRules(): array
    {
        return ['required', 'image', 'mimes:jpeg,png,webp', 'max:10240', function (string $attribute, mixed $file, Closure $fail) {
            if ($file instanceof UploadedFile && Images::tooLarge($file)) {
                $fail('This photo is too large. Use the camera\'s normal mode.');
            }
        }];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'reading_km.required' => 'Enter the odometer reading.',
            'reading_km.integer' => 'Enter whole km, for example 48213.',
            'photo.required' => 'Take a photo of the odometer.',
        ];
    }
}
