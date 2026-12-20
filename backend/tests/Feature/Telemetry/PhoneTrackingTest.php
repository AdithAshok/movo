<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Identity\Models\User;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Models\PhonePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Telemetry\LiveMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PhoneTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $suresh;

    private Duty $duty;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->organization = $this->createOrganization()->fresh();   // with the database defaults (timezone)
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

    private function startDuty(): void
    {
        $this->post("/my/duties/{$this->duty->id}/accept");
        $this->post("/my/duties/{$this->duty->id}/start", ['reading_km' => 48213, 'photo' => UploadedFile::fake()->image('odo.jpg'),
            'check' => array_fill_keys(array_keys(config('inspection.items')), 'ok')])->assertSessionHasNoErrors();
        $this->travel(1)->minutes();   // fixes below are seconds old: after the start
    }

    /** The code the app gets, from the one-tap link. */
    private function code(): string
    {
        $link = $this->post("/my/duties/{$this->duty->id}/phone")->assertRedirect()->getSession()->get('phone_link');
        $this->assertStringStartsWith('intent://share?', $link);
        $this->assertStringContainsString('#Intent;scheme=movo;package=com.wenzaholidays.movo;', $link);
        parse_str(parse_url(explode('#', $link)[0], PHP_URL_QUERY), $query);
        $this->assertSame(route('phone.positions'), $query['url']);

        return $query['code'];
    }

    /** @return array<string, mixed> */
    private function fix(int $secondsAgo, float $lat = 10.05, int $accuracy = 6): array
    {
        return ['t' => now()->subSeconds($secondsAgo)->getTimestampMs(), 'lat' => $lat, 'lng' => 76.33, 'acc' => $accuracy, 'spd' => 15, 'hdg' => 90];
    }

    public function test_the_driver_agrees_once_then_one_tap_hands_the_duty_code_to_the_app(): void
    {
        $this->startDuty();

        // Before agreeing: the notice, not the app.
        $this->get("/my/duties/{$this->duty->id}")->assertSee('Location sharing is off')->assertSee('Read what is shared');
        $this->post("/my/duties/{$this->duty->id}/phone")->assertRedirect("/my/location?duty={$this->duty->id}");
        $this->get("/my/location?duty={$this->duty->id}")->assertOk()->assertSee('While using the app')->assertSee('Never "Allow all the time"', false);
        $this->post('/my/location', ['duty' => $this->duty->id])->assertRedirect("/my/duties/{$this->duty->id}");
        $this->assertNotNull($this->inOrganization(fn () => Driver::where('user_id', $this->suresh->id)->sole()->location_consent_at));

        $this->post("/my/duties/{$this->duty->id}/phone");
        $this->get("/my/duties/{$this->duty->id}")->assertSee('Turn on sharing on this phone');
    }

    public function test_the_app_sends_positions_until_the_duty_ends(): void
    {
        $this->startDuty();
        $this->post('/my/location');
        $code = $this->code();
        $this->post('/api/phone/positions', ['fixes' => [$this->fix(20)]])->assertStatus(410);   // no code
        $this->withToken('wrong')->postJson('/api/phone/positions', ['fixes' => [$this->fix(20)]])->assertStatus(410);

        $this->withToken($code)->postJson('/api/phone/positions', ['fixes' => [$this->fix(20), $this->fix(10), $this->fix(10), $this->fix(86400)]])
            ->assertOk()->assertJson(['stored' => 2]);   // the repeat and the fix from before the duty started are dropped
        $fix = $this->inOrganization(fn () => PhonePosition::latest('fixed_at')->first());
        $this->assertSame([2, 54, 6, 90], [$this->inOrganization(fn () => PhonePosition::count()), $fix->speed_kmh, $fix->accuracy_m, $fix->heading]);   // 15 m/s = 54 km/h
        $this->withToken('')->get("/my/duties/{$this->duty->id}")->assertSee('Sharing your location');

        // The office sees the phone on the live map and the duty.
        $owner = $this->addMember($this->organization, User::factory()->create());
        $this->actingAs($owner)->get("/duties/{$this->duty->id}")->assertSee('Sharing location');
        $this->inOrganization(fn () => Livewire::test(LiveMap::class)->assertSee('Phone ±6 m'));

        // End duty: the code stops working and the app stops.
        $this->actingAs($this->suresh)->post("/my/duties/{$this->duty->id}/end", ['reading_km' => 48300, 'photo' => UploadedFile::fake()->image('odo.jpg'), 'customer_ack_name' => 'Anil']);
        $this->withToken($code)->postJson('/api/phone/positions', ['fixes' => [$this->fix(5)]])->assertStatus(410);
    }

    public function test_withdrawing_stops_the_running_app_and_a_new_code_replaces_the_old(): void
    {
        $this->startDuty();
        $this->post('/my/location');
        $old = $this->code();
        $new = $this->code();
        $this->withToken($old)->postJson('/api/phone/positions', ['fixes' => [$this->fix(5)]])->assertStatus(410);
        $this->withToken($new)->postJson('/api/phone/positions', ['fixes' => [$this->fix(5)]])->assertOk();

        $this->withToken('')->delete('/my/location')->assertRedirect('/my/location');
        $this->withToken($new)->postJson('/api/phone/positions', ['fixes' => [$this->fix(4)]])->assertStatus(410);
        $this->withToken('')->get('/my/location')->assertSee('I agree, share it on duty');
        $this->get('/account/security')->assertSee('Location sharing on duty');
    }
}
