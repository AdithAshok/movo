<?php

namespace Tests\Feature\People;

use App\Domain\Audit\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\People\DriverTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DriverTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(10, 0));
        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
    }

    /** @return array<string, mixed> */
    private function suresh(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Suresh Kumar', 'phone' => '98470 55555', 'licence_no' => 'kl07 2011-0012345', 'licence_class' => 'LMV-TR',
            'licence_expiry' => '2027-06-30', 'pay_type' => 'monthly', 'pay_rate' => '18,000', 'daily_allowance' => '500',
            'status' => 'active', 'emergency_contact_phone' => '9847066666',
        ], $overrides);
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    public function test_adding_a_driver_normalises_phone_licence_and_pay(): void
    {
        $this->post('/drivers', $this->suresh())->assertRedirect();

        $driver = $this->inOrganization(fn () => Driver::sole());
        $this->assertSame('+919847055555', $driver->phone);
        $this->assertSame('+919847066666', $driver->emergency_contact_phone);
        $this->assertSame('KL0720110012345', $driver->licence_no);
        $this->assertSame(1800000, $driver->pay_rate_minor);
        $this->assertSame(50000, $driver->daily_allowance_minor);

        $this->get("/drivers/{$driver->id}")->assertOk()
            ->assertSee('Suresh Kumar')->assertSee('+91 98470 55555')->assertSee('₹18,000.00')->assertSee('Valid');
    }

    public function test_phone_and_licence_must_be_unique_within_the_business(): void
    {
        $this->post('/drivers', $this->suresh());

        $this->post('/drivers', $this->suresh(['name' => 'Other', 'phone' => '+91 98470-55555', 'licence_no' => 'KL0799999999999']))
            ->assertSessionHasErrors(['phone' => 'Another driver already has this mobile number.']);
        $this->post('/drivers', $this->suresh(['name' => 'Other', 'phone' => '9847077777', 'licence_no' => 'KL07 2011 0012345']))
            ->assertSessionHasErrors(['licence_no' => 'Another driver already has this licence number.']);
        $this->post('/drivers', $this->suresh(['phone' => '12345', 'date_of_birth' => '2015-01-01', 'pay_rate' => 'lots']))
            ->assertSessionHasErrors(['phone', 'date_of_birth', 'pay_rate']);
    }

    public function test_licence_status_and_filter_use_the_business_date(): void
    {
        $this->inOrganization(function () {
            Driver::factory()->create(['name' => 'Valid Vinu', 'licence_expiry' => '2027-01-31']);
            Driver::factory()->create(['name' => 'Soon Sajan', 'licence_expiry' => '2026-12-23']);     // exactly 30 days
            Driver::factory()->create(['name' => 'Late Latha', 'licence_expiry' => '2026-11-22']);
            Driver::factory()->create(['name' => 'None Nisha', 'licence_expiry' => null, 'licence_no' => null]);
        });
        app(CurrentOrganization::class)->set($this->organization);

        $filtered = fn (string $status) => Livewire::test(DriverTable::class)->set('filters.licence', $status)->viewData('rows')->pluck('name')->all();
        $this->assertSame(['Valid Vinu'], $filtered('valid'));
        $this->assertSame(['Soon Sajan'], $filtered('expiring'));
        $this->assertSame(['Late Latha'], $filtered('expired'));
        $this->assertSame(['None Nisha'], $filtered('missing'));

        Livewire::test(DriverTable::class)->assertSee('Expiring')->assertSee('Expired')->assertSee('Missing');
    }

    public function test_search_finds_mobile_numbers_by_digits_and_licences_without_spaces(): void
    {
        $this->post('/drivers', $this->suresh());
        $this->post('/drivers', $this->suresh(['name' => 'Ravi', 'phone' => '9847077777', 'licence_no' => 'KL39 2015 0000001']));
        app(CurrentOrganization::class)->set($this->organization);

        $names = fn (string $q) => Livewire::test(DriverTable::class)->set('search', $q)->viewData('rows')->pluck('name')->all();
        $this->assertSame(['Suresh Kumar'], $names('98470 55555'));
        $this->assertSame(['Ravi'], $names('kl39 2015'));
        $this->assertSame(['Ravi'], $names('ravi'));
    }

    public function test_giving_app_access_links_the_driver_when_the_invitation_is_accepted(): void
    {
        $this->post('/drivers', $this->suresh());
        $driver = $this->inOrganization(fn () => Driver::sole());

        $this->post("/drivers/{$driver->id}/invite")->assertRedirect()->assertSessionHas('invite_link');
        $link = session('invite_link')['link'];
        $this->get("/drivers/{$driver->id}")->assertSee('An invitation is waiting to be accepted.');

        $this->post('/logout');
        $this->post($link, ['password' => 'suresh-pass-1', 'password_confirmation' => 'suresh-pass-1'])->assertRedirect('/');

        $user = User::where('phone', '+919847055555')->sole();
        $this->assertSame($user->id, $this->inOrganization(fn () => $driver->fresh()->user_id));
        $this->assertTrue($this->inOrganization(fn () => $user->hasRole('Driver')));

        $this->actingAs($this->owner)->get("/drivers/{$driver->id}")->assertSee('Has access');
    }

    public function test_a_team_member_with_the_same_mobile_is_linked_directly(): void
    {
        $member = $this->addMember($this->organization, User::factory()->create(['phone' => '+919847055555']), 'Driver');
        $this->post('/drivers', $this->suresh());
        $driver = $this->inOrganization(fn () => Driver::sole());

        $this->post("/drivers/{$driver->id}/invite")->assertSessionMissing('invite_link');

        $this->assertSame($member->id, $this->inOrganization(fn () => $driver->fresh()->user_id));
    }

    public function test_changes_are_audited_and_archived_drivers_leave_the_list(): void
    {
        $this->post('/drivers', $this->suresh());
        $driver = $this->inOrganization(fn () => Driver::sole());

        $this->put("/drivers/{$driver->id}", $this->suresh(['licence_expiry' => '2031-06-30', 'pay_rate' => '20000']));
        $entry = $this->inOrganization(fn () => AuditLog::where('subject_type', 'driver')->where('event', 'updated')->sole());
        $this->assertSame([1800000, 2000000], $entry->changes['pay_rate_minor']);
        $this->get("/drivers/{$driver->id}")->assertSee('₹18,000.00')->assertSee('₹20,000.00');

        $this->post("/drivers/{$driver->id}/archive");
        app(CurrentOrganization::class)->set($this->organization);
        Livewire::test(DriverTable::class)->assertDontSee('Suresh Kumar')->set('filters.status', 'archived')->assertSee('Suresh Kumar');
        $this->get("/drivers/{$driver->id}")->assertOk()->assertSee('Archived');
    }

    public function test_permissions(): void
    {
        $driver = $this->inOrganization(fn () => Driver::factory()->create());

        // Fleet managers manage drivers but cannot create logins (no users.manage).
        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Fleet Manager'));
        $this->get('/drivers/create')->assertOk();
        $this->get("/drivers/{$driver->id}")->assertOk()->assertDontSee('Give app access');
        $this->post("/drivers/{$driver->id}/invite")->assertForbidden();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Accountant'));
        $this->get('/drivers')->assertOk()->assertDontSee('Add driver');
        $this->get('/drivers/create')->assertForbidden();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Driver'));
        $this->get('/drivers')->assertForbidden();
    }
}
