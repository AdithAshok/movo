<?php

namespace App\Domain\Fleet\Http;

use App\Domain\Fleet\Enums\FuelType;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Enums\Ownership;
use App\Domain\Fleet\Enums\VehicleCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\RegistrationNumber;
use App\Domain\Maintenance\Maintenance;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Images;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VehicleController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('vehicles.index');
    }

    public function create(): View
    {
        return view('vehicles.create', ['vehicle' => new Vehicle(['is_ac' => true, 'ownership_type' => Ownership::Owned, 'lifecycle_status' => Lifecycle::Active]), ...$this->options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $vehicle = Vehicle::create($this->validated($request));

        return to_route('vehicles.show', $vehicle)->with('status', "{$vehicle->displayRegistration()} added.");
    }

    public function show(Vehicle $vehicle): View
    {
        return view('vehicles.show', ['vehicle' => $vehicle->load('photos', 'branch'),
            'lastReading' => OdometerReading::latestFor($vehicle->id), 'currentKm' => Maintenance::currentKm([$vehicle->id])[$vehicle->id] ?? null]);
    }

    /** The office reads the odometer off the dashboard: a reading of its own, not tied to a trip. Odometers only go up. */
    public function odometer(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $timezone = $this->current->get()->timezone;
        $data = $request->validate([
            'reading_km' => ['required', 'integer', 'between:0,9999999'],
            'read_at' => ['required', 'date', 'before_or_equal:'.now($timezone)->format('Y-m-d H:i')],
            'photo' => ['nullable', 'image', 'max:10240'],
        ], ['reading_km.*' => 'Enter the km on the odometer, for example 48352.', 'read_at.before_or_equal' => 'The time cannot be in the future.']);
        $last = OdometerReading::latestFor($vehicle->id);
        if ($last && (int) $data['reading_km'] < $last->reading_km) {
            throw ValidationException::withMessages(['reading_km' => 'The last reading was '.number_format($last->reading_km).' km on '
                .$last->read_at->copy()->timezone($timezone)->format('d M Y').'. An odometer only goes up: check the number, or correct that trip\'s km.']);
        }
        $photo = $request->file('photo');
        OdometerReading::create([
            'vehicle_id' => $vehicle->id, 'reading_km' => (int) $data['reading_km'], 'read_at' => Carbon::parse($data['read_at'], $timezone)->utc(),
            'source' => 'manual', 'recorded_by' => $request->user()->id,
            'photo_path' => $photo ? Images::storeJpeg($photo, "orgs/{$vehicle->organization_id}/odometer/{$vehicle->id}")[0] : null,
        ]);

        return to_route('vehicles.show', $vehicle)->with('status', 'Odometer updated: '.number_format((int) $data['reading_km']).' km.');
    }

    public function edit(Vehicle $vehicle): View
    {
        return view('vehicles.edit', ['vehicle' => $vehicle, ...$this->options()]);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->update($this->validated($request, $vehicle));

        return to_route('vehicles.show', $vehicle)->with('status', 'Changes saved.');
    }

    /** Archived vehicles leave lists but stay reachable (history, links). Nothing is deleted. */
    public function archive(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->forceFill(['archived_at' => now()])->save();

        return to_route('vehicles.show', $vehicle)->with('status', "{$vehicle->displayRegistration()} archived. It no longer appears in lists.");
    }

    public function restore(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->forceFill(['archived_at' => null])->save();

        return to_route('vehicles.show', $vehicle)->with('status', "{$vehicle->displayRegistration()} restored.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Vehicle $vehicle = null): array
    {
        $request->merge(['registration_no' => RegistrationNumber::normalize($request->input('registration_no'))]);

        $data = $request->validate([
            'registration_no' => ['required', 'regex:/^[A-Z0-9]{4,12}$/',
                Rule::unique('vehicles')->where('organization_id', $this->current->id())->ignore($vehicle?->id)],
            'make' => ['required', 'string', 'max:64'],
            'model' => ['required', 'string', 'max:64'],
            'variant' => ['nullable', 'string', 'max:64'],
            'manufacture_year' => ['nullable', 'integer', 'between:1980,'.(now()->year + 1)],
            'category' => ['required', Rule::enum(VehicleCategory::class)],
            'seating_capacity' => ['required', 'integer', 'between:1,80'],
            'fuel_type' => ['required', Rule::enum(FuelType::class)],
            'tank_litres' => ['nullable', 'integer', 'between:10,1000'],
            'color' => ['nullable', 'string', 'max:32'],
            'ownership_type' => ['required', Rule::enum(Ownership::class)],
            'lifecycle_status' => ['required', Rule::enum(Lifecycle::class)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('organization_id', $this->current->id())],
            'chassis_no' => ['nullable', 'string', 'max:32'],
            'engine_no' => ['nullable', 'string', 'max:32'],
            'purchase_date' => ['nullable', 'date', 'before_or_equal:today'],
            'purchase_price' => ['nullable', function (string $attribute, mixed $value, Closure $fail) {
                if (Money::toMinor(is_scalar($value) ? (string) $value : null) === null) {
                    $fail('Enter an amount in rupees, for example 1245000 or 12,45,000.50.');
                }
            }],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'registration_no.regex' => 'Enter the registration number as on the RC, for example KL 07 AB 1234.',
            'registration_no.unique' => 'This vehicle is already in your fleet.',
            'seating_capacity.between' => 'Enter the number of passenger seats (1 to 80), not counting the driver.',
        ]);

        $data['purchase_price_minor'] = Money::toMinor($data['purchase_price'] ?? null);
        $data['is_ac'] = $request->boolean('is_ac');
        unset($data['purchase_price']);

        return $data;
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'categories' => VehicleCategory::options(),
            'fuels' => FuelType::options(),
            'ownerships' => Ownership::options(),
            'lifecycles' => Lifecycle::options(),
            'branches' => Branch::whereNull('archived_at')->orderBy('name')->get(),
        ];
    }
}
