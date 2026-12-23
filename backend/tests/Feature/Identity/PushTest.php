<?php

namespace Tests\Feature\Identity;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Push;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Alerts: who gets one for a new duty, a bill and an enquiry, and phones turning alerts on and off. */
class PushTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $suresh;

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->organization = $this->createOrganization();
        $this->owner = $this->addMember($this->organization, User::factory()->create());
        $this->suresh = $this->addMember($this->organization, User::factory()->create(['name' => 'Suresh Kumar']), 'Driver');
        $this->driver = $this->inOrganization(fn () => Driver::factory()->create(['user_id' => $this->suresh->id, 'licence_expiry' => '2030-01-01']));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** @return list<string> */
    private function titles(User $user): array
    {
        return $user->notifications()->get()->pluck('data.title')->all();
    }

    public function test_the_driver_hears_of_a_new_duty_and_the_office_of_a_bill_and_an_enquiry(): void
    {
        $booking = $this->inOrganization(fn () => Booking::factory()->create(['status' => 'confirmed', 'pickup_location' => 'Kochi', 'drop_location' => 'Munnar']));
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());
        $this->actingAs($this->owner)->post("/bookings/{$booking->id}/duties", ['vehicle_id' => $vehicle->id, 'driver_id' => $this->driver->id,
            'planned_start_at' => '2027-01-10T06:00', 'planned_end_at' => '2027-01-10T20:00', 'confirm' => '1'])->assertSessionHasNoErrors();
        $duty = $this->inOrganization(fn () => Duty::sole());

        $alert = $this->suresh->notifications()->sole();
        $this->assertSame("New duty {$duty->number}", $alert->data['title']);
        $this->assertStringContainsString('Sun 10 Jan, 6:00 am', $alert->data['items'][0]['text']);
        $this->assertSame(route('my.duties.show', $duty), $alert->data['url']);
        $this->assertSame([], $this->titles($this->owner));   // who assigned it needs no alert

        // The phone gets the bell's title and text, and opens it through the bell (which marks it read).
        $this->assertSame(['title' => "New duty {$duty->number}", 'body' => $alert->data['items'][0]['text'],
            'url' => route('notifications.open', $alert->id), 'tag' => $alert->id], Push::payload($alert));
        $this->actingAs($this->suresh)->get("/notifications/{$alert->id}")->assertRedirect(route('my.duties.show', $duty));

        // The driver's bill goes to whoever approves bills, not back to the driver.
        $this->inOrganization(fn () => $duty->forceFill(['status' => 'in_progress'])->save());
        $this->post("/my/duties/{$duty->id}/expenses", ['category' => 'parking', 'amount' => '60', 'paid_by' => 'driver'])->assertSessionHasNoErrors();
        $this->assertSame(['Bill to approve: ₹60.00'], $this->titles($this->owner));
        $this->assertSame(1, $this->suresh->notifications()->count());

        // An enquiry from someone who cannot review it goes to the reviewers.
        $this->post('/bookings', ['new_customer_name' => 'Ravi Menon', 'new_customer_phone' => '98470 11111', 'pickup_at' => '2027-01-20T06:00',
            'return_at' => '2027-01-21T20:00', 'pickup_location' => 'Kochi Airport', 'passengers' => 4])->assertRedirect('/bookings/create');
        $enquiry = $this->inOrganization(fn () => Booking::where('status', 'pending')->sole());
        $this->assertContains("Enquiry {$enquiry->number} to check", $this->titles($this->owner));
    }

    public function test_a_phone_turns_alerts_on_and_off(): void
    {
        $phone = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123', 'keys' => ['p256dh' => 'BPublicKey', 'auth' => 'AuthSecret']];

        $this->actingAs($this->suresh)->postJson('/push', $phone)->assertNoContent();
        $this->postJson('/push', ['endpoint' => 'http://insecure.example/x'] + $phone)->assertUnprocessable();
        $this->assertSame([$this->suresh->id, 'BPublicKey'], [DB::table('push_subscriptions')->sole()->user_id, DB::table('push_subscriptions')->sole()->public_key]);

        // Someone else signs in on the same phone: the phone's alerts are now theirs.
        $this->actingAs($this->owner)->postJson('/push', $phone)->assertNoContent();
        $this->assertSame($this->owner->id, DB::table('push_subscriptions')->sole()->user_id);

        // Only the person it belongs to can remove it.
        $this->actingAs($this->suresh)->deleteJson('/push', ['endpoint' => $phone['endpoint']])->assertNoContent();
        $this->assertSame(1, DB::table('push_subscriptions')->count());
        $this->actingAs($this->owner)->deleteJson('/push', ['endpoint' => $phone['endpoint']])->assertNoContent();
        $this->assertSame(0, DB::table('push_subscriptions')->count());

        // The home screen offers alerts only when the server has its keys.
        $this->get('/')->assertOk()->assertDontSee('Get alerts on this phone');
        config(['services.webpush.public_key' => 'BTestPublicKey']);
        $this->get('/')->assertSee('Get alerts on this phone')->assertSee('content="BTestPublicKey"', false);
    }
}
