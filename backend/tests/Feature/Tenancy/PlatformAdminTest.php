<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_business_is_created_from_the_command_line_with_a_set_your_password_link(): void
    {
        $this->artisan('movo:create-organization', ['name' => 'Joy Travels', 'email' => 'Joy@Example.com', 'owner' => 'Joy Thomas', '--state' => '32'])
            ->expectsOutputToContain('Created "Joy Travels" with owner joy@example.com.')
            ->expectsOutputToContain('/reset-password/')
            ->assertSuccessful();

        $owner = User::where('email', 'joy@example.com')->sole();
        $organization = Organization::where('name', 'Joy Travels')->sole();
        $this->assertNotNull($owner->email_verified_at);
        $this->assertSame(['32', 'active'], [$organization->state_code, $organization->status]);
        $this->actingAs($owner)->get('/')->assertOk();

        $this->artisan('movo:create-organization', ['name' => 'Again', 'email' => 'joy@example.com', 'owner' => 'Joy'])->assertFailed();
        $this->artisan('movo:organizations')->expectsOutputToContain('Joy Travels')->assertSuccessful();
    }

    public function test_a_suspended_business_cannot_sign_in_until_restored(): void
    {
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        $this->get('/')->assertOk();

        $this->artisan('movo:suspend-organization', ['id' => $organization->id])->assertSuccessful();
        $this->get('/')->assertForbidden();

        $this->artisan('movo:suspend-organization', ['id' => $organization->id, '--undo' => true])->assertSuccessful();
        $this->get('/')->assertOk();
    }
}
