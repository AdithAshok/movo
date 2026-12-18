<?php

namespace App\Domain\People\Http;

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Phone;
use App\Domain\People\Enums\DriverStatus;
use App\Domain\People\Enums\PayType;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DriverController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('drivers.index');
    }

    public function create(): View
    {
        return view('drivers.create', ['driver' => new Driver(['status' => DriverStatus::Active]), ...$this->options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $driver = Driver::create($this->validated($request));

        return to_route('drivers.show', $driver)->with('status', "{$driver->name} added.");
    }

    public function show(Driver $driver): View
    {
        return view('drivers.show', [
            'driver' => $driver->load('branch', 'user'),
            'pendingInvitation' => Invitation::pending()->where('driver_id', $driver->id)->where('expires_at', '>', now())->exists(),
        ]);
    }

    public function edit(Driver $driver): View
    {
        return view('drivers.edit', ['driver' => $driver, ...$this->options()]);
    }

    public function update(Request $request, Driver $driver): RedirectResponse
    {
        $driver->update($this->validated($request, $driver));

        return to_route('drivers.show', $driver)->with('status', 'Changes saved.');
    }

    public function archive(Driver $driver): RedirectResponse
    {
        $driver->forceFill(['archived_at' => now()])->save();

        return to_route('drivers.show', $driver)->with('status', "{$driver->name} archived. They no longer appear in lists.");
    }

    public function restore(Driver $driver): RedirectResponse
    {
        $driver->forceFill(['archived_at' => null])->save();

        return to_route('drivers.show', $driver)->with('status', "{$driver->name} restored.");
    }

    /**
     * Give the driver the MOVO app: link an existing team member with this mobile number,
     * or create a Driver invitation that links the record when accepted.
     */
    public function invite(Request $request, Driver $driver, InviteMember $invite): RedirectResponse
    {
        abort_if($driver->user_id !== null, 404);

        $member = $this->current->get()->users()->wherePivot('status', 'active')->where('phone', $driver->phone)->first();
        if ($member) {
            if (Driver::where('user_id', $member->id)->exists()) {
                throw ValidationException::withMessages(['invite' => "{$member->name} is already linked to another driver record."]);
            }
            $driver->forceFill(['user_id' => $member->id])->save();

            return to_route('drivers.show', $driver)->with('status', "{$driver->name} already uses MOVO and is now linked.");
        }

        $role = Role::where('organization_id', $this->current->id())->where('name', 'Driver')->first();
        if (! $role) {
            throw ValidationException::withMessages(['invite' => 'There is no "Driver" role. Create one under Settings > Roles first.']);
        }

        $link = $invite->handle([
            'name' => $driver->name, 'email' => null, 'phone' => $driver->phone,
            'role_id' => $role->id, 'branch_id' => $driver->branch_id, 'driver_id' => $driver->id,
        ], $request->user());

        return to_route('drivers.show', $driver)->with('invite_link', ['link' => $link, 'name' => $driver->name, 'phone' => $driver->phone, 'emailed' => false]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Driver $driver = null): array
    {
        $phone = Phone::normalize($request->input('phone'));
        $emergencyPhone = Phone::normalize($request->input('emergency_contact_phone'));
        $request->merge([
            'licence_no' => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('licence_no'))) ?: null,
        ]);
        $org = $this->current->id();
        $money = fn (string $label) => function (string $attribute, mixed $value, Closure $fail) use ($label) {
            if (Money::toMinor(is_scalar($value) ? (string) $value : null) === null) {
                $fail("Enter the {$label} in rupees, for example 18000 or 650.");
            }
        };

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($phone, $driver) {
                if ($phone === null) {
                    $fail('Enter a 10-digit Indian mobile number.');
                } elseif (Driver::where('phone', $phone)->whereKeyNot($driver?->id)->exists()) {
                    $fail('Another driver already has this mobile number.');
                }
            }],
            'address' => ['nullable', 'string', 'max:1000'],
            'date_of_birth' => ['nullable', 'date', 'before:-18 years'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) use ($emergencyPhone) {
                if ($emergencyPhone === null) {
                    $fail('Enter a 10-digit Indian mobile number.');
                }
            }],
            'licence_no' => ['nullable', 'regex:/^[A-Z0-9]{6,20}$/',
                Rule::unique('drivers')->where('organization_id', $org)->ignore($driver?->id)],
            'licence_class' => ['nullable', 'string', 'max:64'],
            'licence_expiry' => ['nullable', 'date'],
            'joining_date' => ['nullable', 'date', 'before_or_equal:today'],
            'pay_type' => ['nullable', Rule::enum(PayType::class)],
            'pay_rate' => ['nullable', $money('pay rate')],
            'daily_allowance' => ['nullable', $money('daily allowance')],
            'status' => ['required', Rule::enum(DriverStatus::class)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('organization_id', $org)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'date_of_birth.before' => 'A driver must be at least 18 years old.',
            'licence_no.regex' => 'Enter the licence number as printed, for example KL07 20110012345.',
            'licence_no.unique' => 'Another driver already has this licence number.',
        ]);

        $data['phone'] = $phone;
        $data['emergency_contact_phone'] = $emergencyPhone;
        $data['pay_rate_minor'] = Money::toMinor($data['pay_rate'] ?? null);
        $data['daily_allowance_minor'] = Money::toMinor($data['daily_allowance'] ?? null);
        unset($data['pay_rate'], $data['daily_allowance']);

        return $data;
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'statuses' => DriverStatus::options(),
            'payTypes' => PayType::options(),
            'branches' => Branch::whereNull('archived_at')->orderBy('name')->get(),
        ];
    }
}
