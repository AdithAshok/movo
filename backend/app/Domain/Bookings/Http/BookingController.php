<?php

namespace App\Domain\Bookings\Http;

use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Fleet\Enums\VehicleCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Phone;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Numbers;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        return view('bookings.create', [
            // From the trip planner: ?pickup=&drop=&itinerary=&plan_km=
            'booking' => new Booking(['party_id' => $request->integer('customer') ?: null,
                'pickup_location' => $request->query('pickup'), 'drop_location' => $request->query('drop')]),
            'itinerary' => (string) $request->query('itinerary', ''),
            'planKm' => $request->integer('plan_km') ?: null,
            'customers' => $this->customers(),
        ]);
    }

    /** An enquiry, with a new customer created on the spot if needed (a phone call is enough). */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $booking = DB::transaction(function () use ($data, $request) {
            $customerId = $data['party_id'] ?? Party::create([
                'kind' => 'individual', 'name' => $data['new_customer_name'], 'phone' => $data['new_customer_phone'], 'is_customer' => true,
            ])->id;

            $booking = Booking::create([
                ...$this->bookingFields($data),
                'party_id' => $customerId,
                'number' => Numbers::next('BK', $data['pickup_at']),
                'status' => BookingStatus::Enquiry,
                'created_by' => $request->user()->id,
            ]);
            $this->saveStops($booking, $data['itinerary'] ?? '');

            return $booking;
        });
        if ($request->integer('plan_km') > 0) {
            session()->put("plan_km.{$booking->id}", $request->integer('plan_km'));   // the first quote starts from the planned km
        }

        return to_route('bookings.show', $booking)->with('status', "Enquiry {$booking->number} saved. Next: prepare a quote.");
    }

    public function show(Booking $booking): View
    {
        return view('bookings.show', [
            'booking' => $booking->load(['customer', 'stops', 'quotations.author', 'acceptedQuotation', 'duties.vehicle', 'duties.driver']),
            'vehicles' => Vehicle::whereNull('archived_at')->where('lifecycle_status', 'active')->orderBy('registration_no')->get(),
            'drivers' => Driver::whereNull('archived_at')->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function edit(Booking $booking): View
    {
        $this->ensureOpen($booking);

        return view('bookings.edit', [
            'booking' => $booking->load('stops'),
            'itinerary' => $booking->stops->pluck('place')->implode("\n"),
            'customers' => $this->customers(),
        ]);
    }

    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $this->ensureOpen($booking);
        $data = $this->validated($request, existingOnly: true);

        DB::transaction(function () use ($booking, $data) {
            $booking->update([...$this->bookingFields($data), 'party_id' => $data['party_id']]);
            $booking->stops()->delete();
            $this->saveStops($booking, $data['itinerary'] ?? '');
        });

        return to_route('bookings.show', $booking)->with('status', 'Booking updated. Make a new quote if the trip changed.');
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
        abort_if(in_array($booking->status, [BookingStatus::Completed, BookingStatus::Cancelled], true), 422);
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

        $data = $request->validate([
            'party_id' => [$existingOnly ? 'required' : 'required_without:new_customer_name', 'nullable',
                Rule::exists('parties', 'id')->where('organization_id', $this->current->id())->where('is_customer', true)],
            'new_customer_name' => $existingOnly ? ['prohibited'] : ['nullable', 'required_without:party_id', 'string', 'max:255'],
            'new_customer_phone' => $existingOnly ? ['prohibited'] : ['nullable', 'required_with:new_customer_name',
                function (string $attribute, mixed $value, Closure $fail) use ($newPhone) {
                    if ($newPhone === null) {
                        $fail('Enter a 10-digit Indian mobile number.');
                    } elseif ($existing = Party::where('phone', $newPhone)->first()) {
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
