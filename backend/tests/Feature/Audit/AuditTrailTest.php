<?php

namespace Tests\Feature\Audit;

use App\Domain\Audit\AuditLog;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private function inOrganizationOf(User $user, \Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($user->organizations()->first(), $callback);
    }

    public function test_model_changes_are_recorded_with_who_old_and_new_values(): void
    {
        $owner = $this->signInWithOrganization(['name' => 'Asha']);

        $this->inOrganizationOf($owner, function () use ($owner) {
            $branch = Branch::factory()->create(['name' => 'Kochi', 'state_code' => '32']);
            $branch->update(['name' => 'Kochi Central']);
            $branch->update(['name' => 'Kochi Central']);  // no change, no entry
            $branch->delete();

            $entries = AuditLog::where('subject_type', 'branch')->where('subject_id', $branch->id)->orderBy('id')->get();
            $this->assertSame(['created', 'updated', 'deleted'], $entries->pluck('event')->all());
            $this->assertSame([$owner->id], $entries->pluck('user_id')->unique()->values()->all());
            $this->assertSame(['Kochi', 'Kochi Central'], $entries[1]->changes['name']);
            $this->assertSame([null, 'Kochi'], $entries[0]->changes['name']);
            $this->assertArrayNotHasKey('updated_at', $entries[1]->changes);
            $this->assertArrayNotHasKey('created_at', $entries[0]->changes);
        });
    }

    public function test_audit_entries_cannot_be_changed_or_deleted(): void
    {
        $owner = $this->signInWithOrganization();

        $this->inOrganizationOf($owner, function () {
            Branch::factory()->create();
            $entry = AuditLog::latest('id')->firstOrFail();

            $this->expectException(LogicException::class);
            $entry->update(['event' => 'tampered']);
        });
    }

    public function test_audit_entries_cannot_be_deleted(): void
    {
        $owner = $this->signInWithOrganization();

        $this->inOrganizationOf($owner, function () {
            Branch::factory()->create();

            $this->expectException(LogicException::class);
            AuditLog::latest('id')->firstOrFail()->delete();
        });
    }

    public function test_invitation_secrets_are_never_logged(): void
    {
        $owner = $this->signInWithOrganization();
        $driver = $this->inOrganizationOf($owner, fn () => Role::where('name', 'Driver')->firstOrFail());

        $this->post('/settings/team/invitations', ['name' => 'Suresh', 'phone' => '9847055555', 'role_id' => $driver->id]);

        $entry = $this->inOrganizationOf($owner, fn () => AuditLog::where('subject_type', 'invitation')->sole());
        $this->assertSame('created', $entry->event);
        $this->assertSame('+919847055555', $entry->changes['phone'][1]);
        $this->assertArrayNotHasKey('token_hash', $entry->changes);
        $this->assertStringNotContainsString(Invitation::first()?->token_hash ?? 'x', json_encode($entry->changes));
    }

    public function test_member_and_role_changes_show_in_history_and_activity(): void
    {
        $owner = $this->signInWithOrganization(['name' => 'Asha']);
        $organization = $owner->organizations()->first();
        $manager = $this->addMember($organization, User::factory()->create(['name' => 'Ravi']), 'Fleet Manager');
        [$accountant, $staff] = $this->inOrganizationOf($owner, fn () => [
            Role::where('name', 'Accountant')->firstOrFail(),
            Role::where('name', 'Booking Manager')->firstOrFail(),
        ]);

        $this->put("/settings/team/{$manager->id}", ['role_id' => $accountant->id]);
        $this->post("/settings/team/{$manager->id}/deactivate");
        $this->put("/settings/roles/{$staff->id}", ['name' => 'Booking Desk', 'permissions' => ['dashboard.view', 'data.export']]);

        $this->get("/settings/team/{$manager->id}")->assertOk()
            ->assertSeeInOrder(['History', 'Asha', 'deactivated', 'Asha', 'changed the role or branch of', 'Fleet Manager', 'Accountant']);

        $this->get("/settings/roles/{$staff->id}")->assertOk()
            ->assertSee('Booking Manager')->assertSee('Booking Desk')
            ->assertSee('data.export')        // granted
            ->assertSee('vehicles.view');     // removed

        $this->get('/settings/activity')->assertOk()->assertSee('Ravi')->assertSee('Booking Desk');
    }

    public function test_activity_page_needs_permission(): void
    {
        $this->signInWithOrganization([], 'Accountant');

        $this->get('/settings/activity')->assertForbidden();
    }
}
