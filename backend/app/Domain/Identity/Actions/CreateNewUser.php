<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Phone;
use App\Domain\Identity\Roles;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Organization;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Sign-up: creates the user, their organisation and an active membership in one transaction.
 * The organisation gets its template roles and the user becomes its Owner.
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /** @param  array<string, mixed>  $input */
    public function create(array $input): User
    {
        $phone = Phone::normalize($input['phone'] ?? null);

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) use ($phone) {
                if ($phone === null) {
                    $fail('Enter a 10-digit Indian mobile number.');
                } elseif (User::where('phone', $phone)->exists()) {
                    $fail('This mobile number is already registered.');
                }
            }],
            'organization_name' => ['required', 'string', 'max:255'],
            'state_code' => ['required', Rule::in(array_keys(config('india.states')))],
            'password' => $this->passwordRules(),
        ], [], [
            'organization_name' => 'business name',
            'state_code' => 'state',
        ])->validate();

        return DB::transaction(function () use ($input, $phone) {
            $user = User::create([
                'name' => $input['name'],
                'email' => Str::lower($input['email']),
                'phone' => $phone,
                'password' => $input['password'],
            ]);

            $organization = Organization::create([
                'name' => $input['organization_name'],
                'state_code' => $input['state_code'],
            ]);
            $organization->users()->attach($user, ['status' => 'active', 'joined_at' => now()]);

            Roles::setUpOrganization($organization);

            app(CurrentOrganization::class)->runAs($organization, function () use ($organization, $user) {
                Branch::create(['name' => 'Head office', 'state_code' => $organization->state_code, 'is_head_office' => true]);
                $user->assignRole(Roles::ownerName());
            });

            return $user;
        });
    }
}
