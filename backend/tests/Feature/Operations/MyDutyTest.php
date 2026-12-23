<?php

namespace Tests\Feature\Operations;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MyDutyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $suresh;

    private Duty $duty;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->organization = $this->createOrganization();
        $this->suresh = $this->addMember($this->organization, User::factory()->create(['name' => 'Suresh Kumar']), 'Driver');
        $this->duty = $this->inOrganization(fn () => Duty::factory()->create([
            'driver_id' => Driver::factory()->create(['name' => 'Suresh Kumar', 'user_id' => $this->suresh->id])->id,
        ]));
        $this->actingAs($this->suresh);
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** @return array<string, mixed> */
    private function startForm(array $overrides = []): array
    {
        return array_merge([
            'reading_km' => 48213, 'photo' => UploadedFile::fake()->image('odo.jpg'),
            'check' => array_fill_keys(array_keys(config('inspection.items')), 'ok'),
        ], $overrides);
    }

    public function test_a_linked_driver_lands_on_their_own_duties_only(): void
    {
        $other = $this->inOrganization(fn () => Duty::factory()->create(['number' => 'DS/OTHER/1']));

        $this->get('/')->assertRedirect('/my/duties');
        $this->get('/my/duties')->assertOk()->assertSee(', Suresh')->assertSee('Open and accept')->assertDontSee('DS/OTHER/1');
        $this->get("/my/duties/{$this->duty->id}")->assertOk()->assertSee('Accept this duty');
        $this->get("/my/duties/{$other->id}")->assertNotFound();
        $this->post("/my/duties/{$other->id}/accept")->assertNotFound();
        // No office pages for a driver.
        $this->get("/duties/{$this->duty->id}")->assertForbidden();
    }

    public function test_the_driver_gets_their_own_tabs_and_expenses(): void
    {
        $this->inOrganization(function () {
            Expense::factory()->create(['driver_id' => $this->duty->driver_id, 'duty_id' => $this->duty->id, 'description' => 'Walayar toll']);
            Expense::factory()->create(['driver_id' => Driver::factory()->create()->id, 'description' => 'Someone else\'s fuel']);
        });

        $this->get('/my/duties')->assertSeeInOrder(['aria-label="Tabs"', 'Duty', 'Enquiry', 'Expenses', 'Me'], false)->assertDontSee('>More<', false);
        $this->get('/my/expenses')->assertOk()->assertSee('Walayar toll')->assertDontSee('Someone else')
            ->assertSee('Add a bill (diesel, toll, wash, repair…)')->assertDontSee('to today\'s duty');  // nothing running: only the bill outside a trip

        $this->post("/my/duties/{$this->duty->id}/accept");
        $this->post("/my/duties/{$this->duty->id}/start", $this->startForm())->assertSessionHasNoErrors();
        $this->get('/my/expenses')->assertSee("/my/duties/{$this->duty->id}?add=expense#add-expense", false);
        $this->assertMatchesRegularExpression('/id="add-expense"\s+open/', $this->get("/my/duties/{$this->duty->id}?add=expense")->getContent());
    }

    public function test_a_user_without_a_driver_record_is_told_why(): void
    {
        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Driver'));

        $this->get('/')->assertOk()->assertSee('Nothing assigned yet');
        $this->get('/my/duties')->assertForbidden()->assertSee('not linked to a driver');
    }

    public function test_accept_start_with_vehicle_check_and_end_with_the_customers_name(): void
    {
        $this->post("/my/duties/{$this->duty->id}/accept")->assertRedirect("/my/duties/{$this->duty->id}");
        $this->assertSame('accepted', $this->duty->fresh()->status->value);
        $this->post("/my/duties/{$this->duty->id}/accept")->assertSessionHasErrors('duty');

        // Photo and a full check are required; a problem needs a description.
        $this->post("/my/duties/{$this->duty->id}/start", $this->startForm(['photo' => null, 'check' => ['tyres' => 'ok']]))
            ->assertSessionHasErrors(['photo', 'check.brakes']);
        $problem = $this->startForm(['check' => ['brakes' => 'problem'] + $this->startForm()['check']]);
        $this->post("/my/duties/{$this->duty->id}/start", $problem)->assertSessionHasErrors('check_notes');

        $this->post("/my/duties/{$this->duty->id}/start", $problem + ['check_notes' => 'Brakes squeal'])->assertSessionHasNoErrors();
        $duty = $this->inOrganization(fn () => $this->duty->fresh(['inspections', 'startReading']));
        $this->assertSame(['in_progress', 48213], [$duty->status->value, $duty->startReading->reading_km]);
        $this->assertSame([1, ['Brakes and horn'], 'Brakes squeal'], [$duty->inspections->sole()->problems, $duty->inspections->sole()->problemLabels(), $duty->inspections->sole()->notes]);
        $this->assertNotNull($duty->startReading->photo_path);

        $end = ['reading_km' => 48565, 'photo' => UploadedFile::fake()->image('odo.jpg'), 'remarks' => 'Toll paid in cash ₹180'];
        $this->post("/my/duties/{$this->duty->id}/end", $end)->assertSessionHasErrors('customer_ack_name');
        $this->post("/my/duties/{$this->duty->id}/end", ['reading_km' => 48000, 'customer_ack_name' => 'Anil'] + $end)->assertSessionHasErrors();

        $this->post("/my/duties/{$this->duty->id}/end", ['customer_ack_name' => 'Anil Menon'] + $end)
            ->assertRedirect("/my/duties/{$this->duty->id}")->assertSessionHas('status', 'Duty finished: 352 km. Thank you.');
        $duty = $this->inOrganization(fn () => $this->duty->fresh());
        $this->assertSame(['completed', 352, 'Anil Menon'], [$duty->status->value, $duty->kilometres(), $duty->customer_ack_name]);
        $this->assertStringContainsString('Driver: Toll paid in cash ₹180', $duty->notes);

        // Once ended, the driver can still send a forgotten bill, with the day it was paid (more in TripAccountTest).
        $bill = ['category' => 'toll', 'amount' => '180', 'paid_by' => 'driver'];
        $this->post("/my/duties/{$this->duty->id}/expenses", $bill)->assertSessionHasErrors('spent_on');
        $this->get("/my/duties/{$this->duty->id}")->assertSee('Forgot a bill? Add it')->assertSee('Day paid');

        // The office sees the check result, the driver's note and who signed.
        $owner = $this->addMember($this->organization, User::factory()->create());
        $this->actingAs($owner)->get("/duties/{$this->duty->id}")->assertOk()
            ->assertSee('1 problem:', false)->assertSee('Brakes squeal')->assertSee('Toll paid in cash')->assertSee('Anil Menon');
    }

    public function test_an_owner_who_also_drives_finds_their_own_duty(): void
    {
        $owner = $this->addMember($this->organization, User::factory()->create(['name' => 'Asha Owner']));
        $this->inOrganization(fn () => $this->duty->driver->forceFill(['user_id' => $owner->id])->save());

        $this->actingAs($owner)->get('/')->assertOk()->assertSee('Your next duty')->assertSee('My duties');
        $this->get("/my/duties/{$this->duty->id}")->assertOk()->assertSee('Accept this duty');
    }

    public function test_the_office_can_send_the_duty_link_to_the_driver(): void
    {
        $this->inOrganization(fn () => $this->duty->driver->update(['phone' => '+919847054321']));
        $owner = $this->addMember($this->organization, User::factory()->create());

        $this->actingAs($owner)->get("/duties/{$this->duty->id}")->assertOk()
            ->assertSee('https://wa.me/919847054321?text=', false)
            ->assertSee(rawurlencode(route('my.duties.show', $this->duty)), false);
    }
}
