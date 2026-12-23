<?php

namespace Tests\Feature\Fleet;

use App\Domain\Audit\AuditLog;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePhoto;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Fleet\VehicleTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class VehicleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
    }

    /** @return array<string, mixed> */
    private function winger(array $overrides = []): array
    {
        return array_merge([
            'registration_no' => 'kl 07 cd-4521',
            'make' => 'Tata', 'model' => 'Winger', 'variant' => '9+D', 'manufacture_year' => 2023,
            'category' => 'van', 'seating_capacity' => 9, 'fuel_type' => 'diesel', 'is_ac' => '1',
            'ownership_type' => 'owned', 'lifecycle_status' => 'active',
            'purchase_date' => '2023-03-15', 'purchase_price' => '15,45,000.50',
        ], $overrides);
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    public function test_adding_a_vehicle_normalises_the_registration_and_stores_money_in_paise(): void
    {
        $response = $this->post('/vehicles', $this->winger());

        $vehicle = $this->inOrganization(fn () => Vehicle::sole());
        $response->assertRedirect("/vehicles/{$vehicle->id}");
        $this->assertSame('KL07CD4521', $vehicle->registration_no);
        $this->assertSame(154500050, $vehicle->purchase_price_minor);
        $this->assertTrue($vehicle->is_ac);

        $this->get("/vehicles/{$vehicle->id}")->assertOk()
            ->assertSee('KL 07 CD 4521')->assertSee('Tata Winger 9+D')->assertSee('₹15,45,000.50')->assertSee('Available');
    }

    public function test_duplicate_registrations_are_rejected_whatever_the_spacing_or_case(): void
    {
        $this->post('/vehicles', $this->winger());

        $this->post('/vehicles', $this->winger(['registration_no' => 'KL07CD4521']))->assertSessionHasErrors(['registration_no' => 'This vehicle is already in your fleet.']);
        $this->post('/vehicles', $this->winger(['registration_no' => 'Kl-07-Cd-4521']))->assertSessionHasErrors('registration_no');
        $this->assertSame(1, $this->inOrganization(fn () => Vehicle::count()));

        // Another business may have the same vehicle (e.g. after it is sold to them).
        $other = $this->addMember($this->createOrganization(), User::factory()->create());
        $this->actingAs($other)->post('/vehicles', $this->winger())->assertSessionHasNoErrors();
    }

    public function test_invalid_details_are_explained(): void
    {
        $this->post('/vehicles', $this->winger(['registration_no' => 'K1', 'seating_capacity' => 0, 'purchase_price' => 'twelve lakh', 'manufacture_year' => 1900, 'category' => 'rocket']))
            ->assertSessionHasErrors(['registration_no', 'seating_capacity', 'purchase_price', 'manufacture_year', 'category']);
    }

    public function test_changes_are_recorded_and_shown_in_the_activity_tab(): void
    {
        $this->post('/vehicles', $this->winger());
        $vehicle = $this->inOrganization(fn () => Vehicle::sole());

        $this->put("/vehicles/{$vehicle->id}", $this->winger(['seating_capacity' => 12, 'purchase_price' => '1500000']))->assertRedirect();

        $entry = $this->inOrganization(fn () => AuditLog::where('subject_type', 'vehicle')->where('event', 'updated')->sole());
        $this->assertSame([9, 12], $entry->changes['seating_capacity']);
        $this->get("/vehicles/{$vehicle->id}")->assertSeeInOrder(['Activity', 'Asha', 'changed', 'Seating Capacity', '9', '12'])
            ->assertSee('₹15,00,000.00');
    }

    public function test_archived_vehicles_leave_the_list_but_stay_reachable(): void
    {
        $this->post('/vehicles', $this->winger());
        $vehicle = $this->inOrganization(fn () => Vehicle::sole());

        $this->post("/vehicles/{$vehicle->id}/archive")->assertRedirect();
        app(CurrentOrganization::class)->set($this->organization);

        Livewire::test(VehicleTable::class)->assertDontSee('KL 07 CD 4521')->assertSee('No vehicles yet')
            ->set('filters.status', 'archived')->assertSee('KL 07 CD 4521');
        $this->get("/vehicles/{$vehicle->id}")->assertOk()->assertSee('Archived on');

        $this->post("/vehicles/{$vehicle->id}/restore");
        Livewire::test(VehicleTable::class)->assertSee('KL 07 CD 4521');
    }

    public function test_list_search_finds_registrations_typed_with_spaces(): void
    {
        $this->post('/vehicles', $this->winger());
        $this->post('/vehicles', $this->winger(['registration_no' => 'KL39XY0001', 'model' => 'Innova', 'make' => 'Toyota']));
        app(CurrentOrganization::class)->set($this->organization);

        Livewire::test(VehicleTable::class)->set('search', 'kl 07')->assertSee('KL 07 CD 4521')->assertDontSee('KL 39 XY 0001');
        Livewire::test(VehicleTable::class)->set('search', 'innova')->assertSee('KL 39 XY 0001')->assertDontSee('KL 07 CD 4521');
    }

    public function test_permissions(): void
    {
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Accountant'));
        $this->get('/vehicles')->assertOk()->assertDontSee('Add vehicle');
        $this->get("/vehicles/{$vehicle->id}")->assertOk()->assertDontSee('Edit');
        $this->get('/vehicles/create')->assertForbidden();
        $this->post("/vehicles/{$vehicle->id}/archive")->assertForbidden();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Driver'));
        $this->get('/vehicles')->assertForbidden();
        $this->get("/vehicles/{$vehicle->id}")->assertForbidden();
    }

    public function test_photos_are_resized_served_privately_and_limited_to_five(): void
    {
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());

        $this->post("/vehicles/{$vehicle->id}/photos", ['photos' => [
            UploadedFile::fake()->image('front.jpg', 4000, 3000),
            UploadedFile::fake()->image('side.png', 800, 600),
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $photos = $this->inOrganization(fn () => VehiclePhoto::orderBy('id')->get());
        $this->assertCount(2, $photos);
        [$width, $height, $type] = getimagesizefromstring(Storage::disk('local')->get($photos[0]->path));
        $this->assertSame([1600, 1200, IMAGETYPE_JPEG], [$width, $height, $type]);
        $this->assertStringStartsWith("orgs/{$this->organization->id}/vehicles/{$vehicle->id}/", $photos[0]->path);

        $this->get("/vehicles/{$vehicle->id}/photos/{$photos[0]->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $files = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 4));
        $this->post("/vehicles/{$vehicle->id}/photos", ['photos' => $files])->assertSessionHasErrors('photos');
        $this->post("/vehicles/{$vehicle->id}/photos", ['photos' => [UploadedFile::fake()->create('rc.pdf', 100, 'application/pdf')]])
            ->assertSessionHasErrors('photos.0');

        $this->delete("/vehicles/{$vehicle->id}/photos/{$photos[0]->id}")->assertRedirect();
        Storage::disk('local')->assertMissing($photos[0]->path);
    }

    public function test_a_photo_is_only_found_under_its_own_vehicle(): void
    {
        [$first, $second] = $this->inOrganization(fn () => Vehicle::factory()->count(2)->create());
        $photo = $this->inOrganization(fn () => VehiclePhoto::factory()->create(['vehicle_id' => $first->id]));

        $this->get("/vehicles/{$second->id}/photos/{$photo->id}")->assertNotFound();
    }

    public function test_the_office_updates_the_odometer_and_sees_the_current_km(): void
    {
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 12, 23)->setTime(10, 0));
        $vehicle = app(CurrentOrganization::class)->runAs($this->organization, fn () => Vehicle::factory()->create());
        $this->get("/vehicles/{$vehicle->id}")->assertOk()->assertSee('No reading yet.')->assertSee('Update odometer');

        $this->post("/vehicles/{$vehicle->id}/odometer", ['reading_km' => 48352, 'read_at' => '2026-12-23T11:00'])->assertSessionHasErrors('read_at');   // in an hour
        $this->post("/vehicles/{$vehicle->id}/odometer", ['reading_km' => 48352, 'read_at' => '2026-12-23T09:30', 'photo' => UploadedFile::fake()->image('odo.jpg')])
            ->assertRedirect("/vehicles/{$vehicle->id}")->assertSessionHas('status', 'Odometer updated: 48,352 km.');
        $this->get("/vehicles/{$vehicle->id}")->assertSeeInOrder(['Odometer', '48,352 km', 'Last reading 48,352 km on 23 Dec 2026, 09:30 (updated by hand)']);

        $this->post("/vehicles/{$vehicle->id}/odometer", ['reading_km' => 48000, 'read_at' => '2026-12-23T09:45'])->assertSessionHasErrors('reading_km');   // odometers only go up
        $reading = app(CurrentOrganization::class)->runAs($this->organization, fn () => OdometerReading::sole());
        $this->assertSame(['manual', null, $this->owner->id], [$reading->source, $reading->duty_id, $reading->recorded_by]);
        $this->assertNotNull($reading->photo_path);

        $viewer = $this->addMember($this->organization, User::factory()->create(), 'Driver');
        $this->actingAs($viewer)->post("/vehicles/{$vehicle->id}/odometer", ['reading_km' => 49000, 'read_at' => '2026-12-23T09:50'])->assertForbidden();
    }
}
