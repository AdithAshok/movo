<?php

namespace Tests;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Roles;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // CI does not build front-end assets; views must render without the Vite manifest.
        $this->withoutVite();
    }

    /** A new organisation with its template roles, as sign-up creates it. */
    protected function createOrganization(array $attributes = []): Organization
    {
        $organization = Organization::factory()->create($attributes);
        Roles::setUpOrganization($organization);

        return $organization;
    }

    /** Make $user an active member of $organization with $role. */
    protected function addMember(Organization $organization, User $user, string $role = 'Owner', string $status = 'active'): User
    {
        $organization->users()->attach($user, ['status' => $status, 'joined_at' => now()]);
        app(CurrentOrganization::class)->runAs($organization, fn () => $user->assignRole($role));

        return $user;
    }

    /** Sign in as a new user who is an active member of a new organisation. */
    protected function signInWithOrganization(array $userAttributes = [], string $role = 'Owner'): User
    {
        $user = $this->addMember($this->createOrganization(), User::factory()->create($userAttributes), $role);
        $this->actingAs($user);

        return $user;
    }
}
