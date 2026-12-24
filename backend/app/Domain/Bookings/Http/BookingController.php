<?php

namespace App\Domain\Bookings\Http;

use App\Domain\Bookings\Bookings;
use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\BookingFollowUp;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Fleet\Enums\VehicleCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Phone;
use App\Domain\Identity\Push;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Maps;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Numbers;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('bookings.index');
    }

    public function create(Request $request): View
    {
        $request->validate(['pickup' => ['nullable', 'string', 'max:255'], 'drop' => ['nullable', 'string', 'max:255'],
            'itinerary' => ['nullable', 'string', 'max:2000'], 'plan_km' => ['nullable', 'integer', 'between:1,100000']]);

        $user = $request->user();

        return view('bookings.create', [
            // From the trip planner: ?pickup=&drop=&itinerary=&plan_km=
            'booking' => new Booking(['party_id' => $request->integer('customer') ?: null,
                'pickup_location' => $request->query('pickup'), 'drop_location' => $request->query('drop')]),
            'itinerary' => (string) $request->query('itinerary', ''),
            'planKm' => $request->integer('plan_km') ?: null,
            'canPick' => $user->can('parties.view'),
            'customers' => $user->can('parties.view') ? $this->customers() : collect(),
            // People who cannot open bookings (drivers, mechanics) see what became of their own enquiries here.
            'mine' => $user->can('bookings.view') ? collect() : Booking::where('created_by', $user->id)->latest('id')->limit(10)->get(),
        ]);
    }

    /**
     * An enquiry from anyone in the business, with a new customer created on the spot if needed
     * (a phone call is enough). It waits for a reviewer unless the sender is one.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $this->validated($request);
        $reviewer = $user->can('bookings.review');

        $booking = DB::transaction(function () use ($data, $user, $reviewer) {
            // Senders who cannot see customers may type in an existing customer's number: reuse that customer.
            $existing = isset($data['party_id']) ? null : Party::where('phone', $data['new_customer_phone'])->first();
            if ($existing && ! $existing->is_customer) {
                $existing->forceFill(['is_customer' => true])->save();
            }
            $customerId = $data['party_id'] ?? $existing->id ?? Party::create([
                'kind' => 'individual', 'name' => $data['new_customer_name'], 'phone' => $data['new_customer_phone'], 'is_customer' => true,
            ])->id;

            // The number decides the customer; if the sender typed another name, the reviewer still sees it.
            $notes = $data['notes'] ?? null;
            if ($existing && mb_strtolower(trim($existing->name)) !== mb_strtolower(trim($data['new_customer_name']))) {
                $notes = rtrim('Sent with customer name “'.trim($data['new_customer_name'])."”; this number already belonged to {$existing->name}.\n".$notes);
            }

            $booking = Booking::create([
                ...$this->bookingFields($data),
                'notes' => $notes,
                'party_id' => $customerId,
                'number' => Numbers::next('BK', $data['pickup_at']),
                'status' => $reviewer ? BookingStatus::Enquiry : BookingStatus::Pending,
                'created_by' => $user->id,
            ]);
            if ($reviewer) {
                $booking->forceFill(['reviewed_by' => $user->id, 'reviewed_at' => now()])->save();
            }
            $this->saveStops($booking, $data['itinerary'] ?? '');

            return $booking;
        });
        if ($request->integer('plan_km') > 0) {
            session()->put("plan_km.{$booking->id}", $request->integer('plan_km'));   // the first quote starts from the planned km
        }

        if (! $reviewer) {
            Push::office('bookings.review', "Enquiry {$booking->number} to check", $booking->route().' · '.$booking->pickup_at->copy()->timezone($this->current->get()->timezone)->format('D d M, g:i a')." · from {$user->name}",
                route('bookings.show', $booking), $user);
        }
        if (! $user->can('bookings.view')) {
            return to_route('bookings.create')->with('status', "Enquiry {$booking->number} sent to the office for review. Thank you!");
        }

        return to_route('bookings.show', $booking)->with('status', $reviewer
            ? "Enquiry {$booking->number} saved. Next: prepare a quote."
            : "Enquiry {$booking->number} sent for review.");
    }

    public function show(Request $request, Booking $booking): View
    {
        $vehicles = Vehicle::whereNull('archived_at')->where('lifecycle_status', 'active')->orderBy('registration_no')->get();
        $overlaps = $booking->status->isLive() ? $booking->overlapping() : collect();

        return view('bookings.show', [
            'booking' => $booking->load(['customer', 'stops', 'quotations.author', 'acceptedQuotation', 'duties.vehicle', 'duties.driver',
                'creator', 'reviewer', 'followUps.author']),
            'vehicles' => $vehicles,
            'drivers' => Driver::ours()->whereNull('archived_at')->where('status', 'active')->orderBy('name')->get(),
            'overlaps' => $overlaps,
            // shortcut: counts confirmed trips that overlap this one, not whether they overlap each other; exact once a fleet has several vehicles busy.
            'taken' => $overlaps->where('status', BookingStatus::Confirmed)->count(),
            // Asked for with a button: one Google route per tracked vehicle.
            'nearest' => $request->boolean('nearest') && $request->user()->can('gps.view') && Maps::enabled() ? Maps::nearest($booking) : null,
        ]);
    }

    public function approve(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->status === BookingStatus::Pending, 422, 'Only enquiries waiting for review can be approved.');
        $booking->forceFill(['status' => BookingStatus::Enquiry, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()])->save();

        return to_route('bookings.show', $booking)->with('status', 'Enquiry approved. Next: prepare a quote.');
    }

    public function reject(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->status === BookingStatus::Pending, 422, 'Only enquiries waiting for review can be rejected.');
        $reason = $request->validate(['reject_reason' => ['required', 'string', 'max:255']],
            ['reject_reason.required' => 'Give a reason, so the sender knows why.'])['reject_reason'];

        // The reason shares cancel_reason: a booking is never both rejected and cancelled.
        $booking->forceFill(['status' => BookingStatus::Rejected, 'cancel_reason' => $reason,
            'reviewed_by' => $request->user()->id, 'reviewed_at' => now()])->save();

        return to_route('bookings.show', $booking)->with('status', 'Enquiry rejected.');
    }

    /** Postpone or prepone: new dates and a reason. Assigned duties move with the trip. */
    public function reschedule(Request $request, Booking $booking): RedirectResponse
    {
        $timezone = $this->current->get()->timezone;
        $data = $request->validate([
            'pickup_at' => ['required', 'date'],
            'return_at' => ['required', 'date', 'after:pickup_at'],
            'schedule_reason' => ['required', 'string', 'max:255'],
        ], ['return_at.after' => 'The return must be after the pickup.', 'schedule_reason.required' => 'Say why the dates changed.']);

        $change = Bookings::reschedule($booking, CarbonImmutable::parse($data['pickup_at'], $timezone)->utc(),
            CarbonImmutable::parse($data['return_at'], $timezone)->utc(), $data['schedule_reason']);

        return to_route('bookings.show', $booking)->with('status', 'Trip '.($change === 'rescheduled' ? 'dates changed' : $change).'.'
            .($booking->status->isOpen() ? ' Make a new quote if the price changes.' : ''));
    }

    public function storeFollowUp(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'due_at' => ['required', 'date'],
            'note' => ['required', 'string', 'max:500'],
        ], ['due_at.required' => 'When should someone follow up?', 'note.required' => 'Write what to follow up on.']);

        $booking->followUps()->create([
            'due_at' => CarbonImmutable::parse($data['due_at'], $this->current->get()->timezone)->utc(),
            'note' => $data['note'],
            'created_by' => $request->user()->id,
        ]);

        return to_route('bookings.show', $booking)->with('status', 'Follow-up added.');
    }

    public function followUpDone(Booking $booking, BookingFollowUp $followUp): RedirectResponse
    {
        $followUp->forceFill(['done_at' => now()])->save();

        return back()->with('status', 'Follow-up marked done.');
    }

    public function edit(Booking $booking): View
    {
        $this->ensureEditable($booking);

        return view('bookings.edit', [
            'booking' => $booking->load('stops'),
            'itinerary' => $booking->stops->pluck('place')->implode("\n"),
            'customers' => $this->customers(),
        ]);
    }

    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $this->ensureEditable($booking);
        if ($booking->status === BookingStatus::Confirmed) {
            // A confirmed trip's dates change through reschedule, which moves its duties too.
            $timezone = $this->current->get()->timezone;
            $request->merge(['pickup_at' => $booking->pickup_at->copy()->timezone($timezone)->format('Y-m-d H:i'),
                'return_at' => $booking->return_at->copy()->timezone($timezone)->format('Y-m-d H:i')]);
        }
        $data = $this->validated($request, existingOnly: true);

        DB::transaction(function () use ($booking, $data) {
            $booking->update([...$this->bookingFields($data), 'party_id' => $data['party_id']]);
            $booking->stops()->delete();
            $this->saveStops($booking, $data['itinerary'] ?? '');
        });

        // A running trip's km to go follows the new route now, not in 5 minutes.
        $booking->duties()->pluck('id')->each(fn (int $id) => Cache::forget("maps:eta:v2:{$booking->organization_id}:{$id}"));

        return to_route('bookings.show', $booking)->with('status', 'Booking updated.'.($booking->status->isOpen() ? ' Make a new quote if the trip changed.' : ''));
    }

    /** The customer accepted a quote: it becomes the agreed price. */
    public function confirm(Booking $booking, Quotation $quotation): RedirectResponse
    {
        $this->ensureOpen($booking);
        $booking->forceFill(['status' => BookingStatus::Confirmed, 'accepted_quotation_id' => $quotation->id])->save();

        return to_route('bookings.show', $booking)->with('status', "Booking confirmed at quote v{$quotation->version}.");
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        // An enquiry waiting for review is rejected, not cancelled.
        abort_if(in_array($booking->status, [BookingStatus::Completed, BookingStatus::Cancelled, BookingStatus::Pending, BookingStatus::Rejected], true), 422);
        $reason = $request->validate(['cancel_reason' => ['required', 'string', 'max:255']])['cancel_reason'];

        $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancel_reason' => $reason])->save();

        return to_route('bookings.show', $booking)->with('status', 'Booking cancelled.');
    }

    public function complete(Booking $booking): RedirectResponse
    {
        abort_unless($booking->status === BookingStatus::Confirmed, 422, 'Only confirmed bookings can be completed.');
        if ($booking->duties()->whereIn('status', DutyStatus::blockingValues())->exists()) {
            throw ValidationException::withMessages(['booking' => 'Finish or cancel its duties first.']);
        }
        $booking->forceFill(['status' => BookingStatus::Completed])->save();

        return to_route('bookings.show', $booking)->with('status', 'Booking marked as completed.');
    }

    /** Open bookings, and confirmed trips (also on the way): the plan often changes after confirming. */
    private function ensureEditable(Booking $booking): void
    {
        if ($booking->status !== BookingStatus::Confirmed) {
            $this->ensureOpen($booking);
        }
    }

    private function ensureOpen(Booking $booking): void
    {
        if (! $booking->status->isOpen()) {
            throw ValidationException::withMessages(['booking' => "A {$booking->status->label()} booking cannot be changed."]);
        }
    }

    /** @return Collection<int, Party> */
    private function customers(): Collection
    {
        return Party::where('is_customer', true)->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'phone']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $existingOnly = false): array
    {
        $timezone = $this->current->get()->timezone;
        $newPhone = Phone::normalize($request->input('new_customer_phone'));
        $seesCustomers = $request->user()->can('parties.view');

        $data = $request->validate([
            'party_id' => [$existingOnly ? 'required' : 'required_without:new_customer_name', 'nullable',
                Rule::exists('parties', 'id')->where('organization_id', $this->current->id())->where('is_customer', true)],
            'new_customer_name' => $existingOnly ? ['prohibited'] : ['nullable', 'required_without:party_id', 'string', 'max:255'],
            'new_customer_phone' => $existingOnly ? ['prohibited'] : ['nullable', 'required_with:new_customer_name',
                function (string $attribute, mixed $value, Closure $fail) use ($newPhone, $seesCustomers) {
                    if ($newPhone === null) {
                        $fail('Enter a 10-digit Indian mobile number.');
                    } elseif ($seesCustomers && $existing = Party::where('phone', $newPhone)->first()) {   // others never learn who has a number
                        $fail("{$existing->name} already has this number. Choose them from the customer list.");
                    }
                }],
            'pickup_at' => ['required', 'date'],
            'return_at' => ['required', 'date', 'after:pickup_at'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'drop_location' => ['nullable', 'string', 'max:255'],
            'itinerary' => ['nullable', 'string', 'max:2000'],
            'passengers' => ['nullable', 'integer', 'between:1,80'],
            'vehicle_category' => ['nullable', Rule::enum(VehicleCategory::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'party_id.required_without' => 'Choose a customer, or enter a new customer below.',
            'new_customer_name.required_without' => 'Choose a customer, or enter a new customer.',
            'return_at.after' => 'The return must be after the pickup.',
        ]);

        // Times are entered in the business's local time and stored in UTC.
        $data['pickup_at'] = CarbonImmutable::parse($data['pickup_at'], $timezone)->utc();
        $data['return_at'] = CarbonImmutable::parse($data['return_at'], $timezone)->utc();
        $data['new_customer_phone'] = $newPhone;

        return $data;
    }

    /** @param array<string, mixed> $data
     *  @return array<string, mixed> */
    private function bookingFields(array $data): array
    {
        return collect($data)->only(['pickup_at', 'return_at', 'pickup_location', 'drop_location', 'passengers', 'vehicle_category', 'notes'])->all();
    }

    /** One stop per non-empty line of the itinerary box. */
    private function saveStops(Booking $booking, string $itinerary): void
    {
        $places = array_values(array_filter(array_map('trim', preg_split('/\R/', $itinerary) ?: [])));
        foreach ($places as $position => $place) {
            $booking->stops()->create(['position' => $position + 1, 'place' => mb_substr($place, 0, 255)]);
        }
    }
}
