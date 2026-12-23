<?php

use App\Domain\Identity\Models\User;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Database\Migrations\Migration;

/** Members invited from Settings > Team with the Driver role got no driver record; give them one. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Organization::all() as $organization) {
            app(CurrentOrganization::class)->runAs($organization, function () use ($organization) {
                $branches = $organization->users()->wherePivot('status', 'active')
                    ->whereHas('roles', fn ($q) => $q->where('name', 'Driver')->where('roles.organization_id', $organization->id))
                    ->pluck('organization_user.branch_id', 'users.id');
                User::findMany($branches->keys())->each(fn (User $user) => Driver::forMember($user, $branches[$user->id]));
            });
        }
    }
};
