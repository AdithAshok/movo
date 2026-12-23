<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\InvitationNotification;
use App\Domain\Identity\Roles;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TeamAndRolesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Permission matrix for the default role templates:
     * [role, sees dashboard, opens team page, can invite, manages roles].
     *
     * @return array<string, array{string, bool, bool, bool, bool}>
     */
    public static function roleMatrix(): array
    {
        return [
            'Owner' => ['Owner', true, true, true, true],
            'Admin' => ['Admin', true, true, true, true],
            'Office Staff' => ['Office Staff', true, false, false, false],
            'Fleet Manager' => ['Fleet Manager', true, true, false, false],
            'Accountant' => ['Accountant', true, false, false, false],
            'Booking Manager' => ['Booking Manager', true, false, false, false],
            'Mechanic' => ['Mechanic', false, false, false, false],
            'Driver' => ['Driver', false, false, false, false],
        ];
    }

    #[DataProvider('roleMatrix')]
    public function test_permission_matrix(string $role, bool $dashboard, bool $team, bool $invite, bool $roles): void
    {
        $user = $this->signInWithOrganization([], $role);
        $ownRole = app(CurrentOrganization::class)->runAs($user->organizations()->first(), fn () => Role::findByName('Driver'));

        $home = $this->get('/')->assertOk();
        $dashboard ? $home->assertSee('<h1>Dashboard</h1>', false) : $home->assertSee('Nothing assigned yet');

        $this->get('/settings/team')->assertStatus($team ? 200 : 403);
        $this->get('/settings/roles')->assertStatus($roles ? 200 : 403);
        $this->post('/settings/team/invitations', ['name' => 'New Person', 'phone' => '9847099999', 'role_id' => $ownRole->id])
            ->assertStatus($invite ? 302 : 403);
    }

    public function test_email_invitation_creates_a_verified_account_with_the_role(): void
    {
        Notification::fake();
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        $role = app(CurrentOrganization::class)->runAs($organization, fn () => Role::findByName('Fleet Manager'));

        $this->post('/settings/team/invitations', ['name' => 'Ravi Kumar', 'email' => 'Ravi@Example.com', 'role_id' => $role->id])
            ->assertRedirect('/settings/team')->assertSessionHas('invite_link');
        $link = session('invite_link')['link'];
        Notification::assertSentTo(new AnonymousNotifiable, InvitationNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'ravi@example.com');

        $this->post('/logout');
        $this->get($link)->assertOk()->assertSee('Join '.$organization->name);
        $this->post($link, ['password' => 'ravi-secret-42', 'password_confirmation' => 'ravi-secret-42'])->assertRedirect('/');

        $ravi = User::where('email', 'ravi@example.com')->sole();
        $this->assertAuthenticatedAs($ravi);
        $this->assertTrue($ravi->hasVerifiedEmail());
        $this->get('/')->assertSee('<h1>Dashboard</h1>', false);
        $this->get('/settings/team')->assertOk()->assertSee('Ravi Kumar');
        $this->assertSame(['Fleet Manager'], app(CurrentOrganization::class)->runAs($organization, fn () => $ravi->fresh()->getRoleNames()->all()));

        $this->post('/logout');
        $this->get($link)->assertSee('This link no longer works');
    }

    public function test_mobile_only_driver_is_invited_and_signs_in_without_an_email(): void
    {
        Notification::fake();
        $owner = $this->signInWithOrganization();
        $driverRole = app(CurrentOrganization::class)->runAs($owner->organizations()->first(), fn () => Role::findByName('Driver'));

        $this->post('/settings/team/invitations', ['name' => 'Suresh', 'phone' => '98470 55555', 'role_id' => $driverRole->id]);
        $invite = session('invite_link');
        $this->assertSame('+919847055555', $invite['phone']);
        Notification::assertNothingSent();

        $this->post('/logout');
        $this->post($invite['link'], ['password' => 'suresh-pass-1', 'password_confirmation' => 'suresh-pass-1'])->assertRedirect('/');
        $this->post('/logout');

        $this->post('/login', ['login' => '9847055555', 'password' => 'suresh-pass-1'])->assertRedirect('/');
        $this->get('/')->assertRedirect(route('my.duties'));
        $this->get('/settings/team')->assertForbidden();

        $driver = app(CurrentOrganization::class)->runAs($owner->organizations()->first(), fn () => Driver::sole());
        $this->assertSame(['Suresh', '+919847055555', User::where('phone', '+919847055555')->value('id')], [$driver->name, $driver->phone, $driver->user_id]);
    }

    public function test_making_a_member_a_driver_lists_them_as_a_driver(): void
    {
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        $member = $this->addMember($organization, User::factory()->create(['name' => 'Dijil', 'phone' => '+919847011111']), 'Office Staff');
        $driverRole = app(CurrentOrganization::class)->runAs($organization, fn () => Role::findByName('Driver'));

        $this->put("/settings/team/{$member->id}", ['role_id' => $driverRole->id])->assertRedirect('/settings/team');
        $this->put("/settings/team/{$member->id}", ['role_id' => $driverRole->id]);

        $this->assertSame([$member->id], app(CurrentOrganization::class)->runAs($organization, fn () => Driver::pluck('user_id')->all()));
        $this->get('/drivers')->assertSee('Dijil');
    }

    public function test_the_backfill_gives_existing_driver_members_a_driver_record(): void
    {
        $organization = $this->createOrganization();
        $member = $this->addMember($organization, User::factory()->create(['phone' => '+919847022222']), 'Driver');

        (require database_path('migrations/2026_12_24_000001_link_driver_members.php'))->up();

        $this->assertSame([$member->id], app(CurrentOrganization::class)->runAs($organization, fn () => Driver::pluck('user_id')->all()));
    }

    public function test_existing_user_signs_in_and_joins_a_second_organisation(): void
    {
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        $other = $this->addMember($this->createOrganization(), User::factory()->create(['email' => 'anita@example.com']));
        $role = app(CurrentOrganization::class)->runAs($organization, fn () => Role::findByName('Accountant'));

        $this->post('/settings/team/invitations', ['name' => 'Anita', 'email' => 'anita@example.com', 'role_id' => $role->id]);
        $link = session('invite_link')['link'];
        $this->post('/logout');

        $this->get($link)->assertSee('You already have a MOVO account');
        $this->post($link)->assertForbidden();

        $this->actingAs($other)->post($link)->assertRedirect('/');
        $this->assertSame(2, $other->organizations()->wherePivot('status', 'active')->count());
    }

    public function test_expired_or_cancelled_invitations_do_not_work(): void
    {
        $owner = $this->signInWithOrganization();
        $role = app(CurrentOrganization::class)->runAs($owner->organizations()->first(), fn () => Role::findByName('Driver'));
        $this->post('/settings/team/invitations', ['name' => 'Late', 'phone' => '9847011111', 'role_id' => $role->id]);
        $link = session('invite_link')['link'];

        $this->travel(Invitation::VALID_DAYS + 1)->days();
        $this->get($link)->assertSee('This link no longer works');
        $this->post($link, ['password' => 'whatever-123', 'password_confirmation' => 'whatever-123'])->assertSee('This link no longer works');
        $this->assertNull(User::where('phone', '+919847011111')->first());
    }

    public function test_only_an_owner_can_grant_or_change_ownership(): void
    {
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        $partner = $this->addMember($organization, User::factory()->create(), 'Admin');
        $ownerRole = app(CurrentOrganization::class)->runAs($organization, fn () => Role::findByName('Owner'));

        $this->actingAs($partner)
            ->post('/settings/team/invitations', ['name' => 'X', 'email' => 'x@example.com', 'role_id' => $ownerRole->id])
            ->assertSessionHasErrors('role_id');
        $this->post("/settings/team/{$owner->id}/deactivate")->assertSessionHasErrors('member');
    }

    public function test_deactivation_cuts_access_on_the_next_request_and_signs_out(): void
    {
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        $manager = $this->addMember($organization, User::factory()->create(), 'Fleet Manager');
        DB::table('sessions')->insert(['id' => 'manager-session', 'user_id' => $manager->id, 'payload' => '', 'last_activity' => time()]);

        $this->post("/settings/team/{$manager->id}/deactivate")->assertRedirect('/settings/team');

        $this->assertDatabaseMissing('sessions', ['id' => 'manager-session']);
        $this->actingAs($manager)->get('/')->assertForbidden();

        $this->actingAs($owner)->post("/settings/team/{$manager->id}/reactivate");
        $this->actingAs($manager)->get('/')->assertOk();
    }

    public function test_owners_cannot_lock_themselves_out(): void
    {
        $owner = $this->signInWithOrganization();
        $driverRole = app(CurrentOrganization::class)->runAs($owner->organizations()->first(), fn () => Role::findByName('Driver'));

        $this->post("/settings/team/{$owner->id}/deactivate")->assertSessionHasErrors('member');
        $this->put("/settings/team/{$owner->id}", ['role_id' => $driverRole->id])->assertSessionHasErrors('member');
        $this->get('/settings/team')->assertOk();
    }

    public function test_members_and_roles_of_other_organisations_are_not_found(): void
    {
        $this->signInWithOrganization();
        $strangerOrganization = $this->createOrganization();
        $stranger = $this->addMember($strangerOrganization, User::factory()->create());
        $strangerRole = app(CurrentOrganization::class)->runAs($strangerOrganization, fn () => Role::findByName('Driver'));

        $this->get("/settings/team/{$stranger->id}")->assertNotFound();
        $this->post("/settings/team/{$stranger->id}/deactivate")->assertNotFound();
        $this->get("/settings/roles/{$strangerRole->id}")->assertNotFound();
        $this->post('/settings/team/invitations', ['name' => 'X', 'email' => 'x@example.com', 'role_id' => $strangerRole->id])
            ->assertSessionHasErrors('role_id');
    }

    public function test_roles_can_be_created_and_edited_but_owner_is_locked(): void
    {
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        $ownerRole = app(CurrentOrganization::class)->runAs($organization, fn () => Role::findByName('Owner'));

        $this->get("/settings/roles/{$ownerRole->id}")->assertForbidden();

        $this->post('/settings/roles', ['name' => 'Office Staff'])->assertRedirect();
        $staff = Role::where('organization_id', $organization->id)->where('name', 'Office Staff')->sole();
        $this->put("/settings/roles/{$staff->id}", ['name' => 'Office Staff', 'permissions' => ['dashboard.view', 'users.view']])
            ->assertRedirect('/settings/roles');

        $member = $this->addMember($organization, User::factory()->create(), 'Office Staff');
        $this->actingAs($member)->get('/settings/team')->assertOk();
        $this->actingAs($owner)->delete("/settings/roles/{$staff->id}")->assertSessionHasErrors('role');
    }

    public function test_sync_grants_new_permissions_to_template_roles_without_undoing_edits(): void
    {
        $organization = $this->createOrganization();
        $fleetManager = Role::where('organization_id', $organization->id)->where('name', 'Fleet Manager')->sole();
        $fleetManager->revokePermissionTo('vehicles.manage');   // an owner's edit

        // Permission names contain dots, so set the whole group (config()->set would nest 'vehicles.delete').
        config()->set('permissions.groups.Fleet', [...config('permissions.groups.Fleet'), 'vehicles.delete' => 'Delete vehicles']);
        config()->set('permissions.templates.Fleet Manager', [...config('permissions.templates.Fleet Manager'), 'vehicles.delete']);

        $this->artisan('movo:sync-permissions')->expectsOutputToContain('vehicles.delete')->assertSuccessful();

        $fleetManager = $fleetManager->fresh();
        $this->assertTrue($fleetManager->hasPermissionTo('vehicles.delete'));
        $this->assertFalse($fleetManager->hasPermissionTo('vehicles.manage'));
        $this->assertFalse(Role::where('organization_id', $organization->id)->where('name', 'Accountant')->sole()->hasPermissionTo('vehicles.delete'));
        $this->assertTrue(Role::where('organization_id', $organization->id)->where('name', 'Admin')->sole()->hasPermissionTo('vehicles.delete'));
    }

    public function test_sync_gives_older_businesses_a_template_role_added_later_and_owner_shows_as_super_admin(): void
    {
        $owner = $this->signInWithOrganization();
        $organization = $owner->organizations()->first();
        Role::where('organization_id', $organization->id)->where('name', 'Office Staff')->sole()->delete();   // as if set up before Office Staff existed

        $this->artisan('movo:sync-permissions')->assertSuccessful();

        $office = Role::where('organization_id', $organization->id)->where('name', 'Office Staff')->sole();
        $this->assertTrue($office->hasPermissionTo('bookings.manage'));
        $this->assertFalse($office->hasPermissionTo('money.view'));
        $this->get('/settings/team')->assertSee('Super admin')->assertSee('Office Staff');
    }

    public function test_sign_up_makes_the_new_user_owner(): void
    {
        $this->post('/register', [
            'name' => 'Asha', 'email' => 'asha@example.com', 'organization_name' => 'Asha Tours', 'state_code' => '32',
            'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9',
        ]);
        $user = User::where('email', 'asha@example.com')->sole();
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($user)->get('/settings/roles')->assertOk();
        $this->assertTrue(app(CurrentOrganization::class)->runAs($user->organizations()->first(), fn () => $user->hasRole(Roles::ownerName())));
    }
}
