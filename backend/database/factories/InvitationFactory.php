<?php

namespace Database\Factories;

use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Runs inside the current organisation (BelongsToOrganization); the role is created there too.
 *
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    protected $model = Invitation::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role_id' => fn () => Role::create([
                'name' => 'Role '.Str::random(6),
                'guard_name' => 'web',
                'organization_id' => app(CurrentOrganization::class)->require(),
            ])->id,
            'token_hash' => hash('sha256', Str::random(48)),
            'invited_by' => User::factory(),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }
}
