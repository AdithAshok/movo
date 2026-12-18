<?php

namespace App\Domain\Fleet\Http;

use App\Domain\Fleet\Enums\FuelType;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Enums\Ownership;
use App\Domain\Fleet\Enums\VehicleCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\RegistrationNumber;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        return view('vehicles.show', ['vehicle' => $vehicle->load('photos', 'branch')]);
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
