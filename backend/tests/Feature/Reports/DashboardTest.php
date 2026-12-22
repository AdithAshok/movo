<?php

namespace Tests\Feature\Reports;

use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentVersion;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\People\Models\Driver;
use App\Domain\Reports\FleetOverview;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 24)->setTime(10, 0));
        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** Two active vans, one inactive, one archived; one driver with a licence expiring in 10 days. */
    private function fleet(): Vehicle
    {
        return $this->inOrganization(function () {
            $winger = Vehicle::factory()->create(['registration_no' => 'KL07CD4521']);
            Vehicle::factory()->create();
            Vehicle::factory()->create(['lifecycle_status' => 'inactive']);
            Vehicle::factory()->create()->forceFill(['archived_at' => now()])->save();
            Driver::factory()->create(['name' => 'Suresh', 'licence_expiry' => '2026-12-04']);
            $winger->documents()->where('type', 'insurance')->sole()->update(['expires_on' => '2026-11-20']);

            return $winger;
        });
    }

    public function test_a_new_business_sees_the_getting_started_steps(): void
    {
        $this->get('/dashboard/figures')->assertOk()->assertSee('Get started')->assertSee('Add your vehicles')->assertDontSee('Needs attention');
    }

    public function test_counts_ignore_archived_records_and_link_to_filtered_lists(): void
    {
        $this->fleet();

        $counts = $this->inOrganization(fn () => (new FleetOverview(CarbonImmutable::parse('2026-11-24', 'Asia/Kolkata')))->counts());
        $this->assertSame(['active' => 2, 'inactive' => 1, 'sold' => 0], $counts['vehicles']);
        $this->assertSame(1, $counts['drivers_active']);
        // 3 non-archived vehicles x 5 required documents = 15: 1 expired, 14 missing. The archived vehicle's are not counted.
        $this->assertSame(['expired' => 1, 'expiring' => 1, 'missing' => 14], $counts['documents']);

        $this->get('/dashboard/figures')->assertOk()
            ->assertSee(route('vehicles.index', ['filters' => ['status' => 'active']]), false)
            ->assertSee(route('documents.index', ['filters' => ['status' => 'expired']]), false);
    }

    public function test_needs_attention_lists_expired_then_expiring_then_missing(): void
    {
        $this->fleet();

        $list = $this->inOrganization(fn () => (new FleetOverview(CarbonImmutable::parse('2026-11-24', 'Asia/Kolkata')))->needsAttention(4));
        // Missing documents follow in the order they were created (RC first).
        $this->assertSame(['Insurance', 'Driving licence', 'Registration certificate (RC)'], $list->take(3)->map->label()->all());
        $this->assertCount(4, $list);

        $this->get('/dashboard/figures')->assertSeeInOrder(['Needs attention', 'Insurance', 'KL 07 CD 4521', 'Expired', 'Driving licence', 'Suresh', 'Expiring']);
    }

    public function test_a_tile_link_opens_the_list_already_filtered(): void
    {
        $this->fleet();

        $this->get(route('documents.index', ['filters' => ['status' => 'expired']]))->assertOk()
            ->assertSee('Showing 1–1 of 1')->assertSee('KL 07 CD 4521');
    }

    public function test_sections_follow_permissions(): void
    {
        $this->fleet();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Accountant'));
        $this->get('/dashboard/figures')->assertOk()->assertSee('Vehicles available')->assertSee('Needs attention')->assertDontSee('Recent activity');

        $this->actingAs($this->owner);
        $this->get('/dashboard/figures')->assertSee('Recent activity');
    }

    public function test_all_in_order_shows_a_calm_message(): void
    {
        $this->inOrganization(function () {
            $vehicle = Vehicle::factory()->create();
            $vehicle->documents()->get()->each(fn (Document $d) => $d->forceFill([
                'current_version_id' => DocumentVersion::factory()->create(['document_id' => $d->id])->id,
                'expires_on' => $d->definition()['expires'] ? '2028-01-01' : null,
            ])->save());
        });

        $this->get('/dashboard/figures')->assertSee('All documents are in order');
    }
}
