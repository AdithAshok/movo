<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Maintenance\Models\ServiceSchedule;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Insights;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Vehicle $winger;

    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'Asia/Kolkata'));
        $this->today = CarbonImmutable::parse('2026-11-25', 'Asia/Kolkata');
        $owner = $this->signInWithOrganization();
        $this->organization = $owner->organizations()->first();
        $this->organization->update(['timezone' => 'Asia/Kolkata']);
        $this->winger = $this->inOrganization(fn () => Vehicle::factory()->create(['registration_no' => 'KL18AJ8004']));
        $this->inOrganization(fn () => GpsTracker::factory()->create(['vehicle_id' => $this->winger->id]));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /**
     * A made-up Analytics::period() result: 28 days ending today, parked unless $days says otherwise.
     *
     * @param  array<int, array<string, int|float>>  $days  days ago => totals
     * @return array<string, mixed>
     */
    private function analytics(array $days = [], array $overrides = []): array
    {
        $blank = ['km' => 0.0, 'km_no_duty' => 0.0, 'moving' => 0, 'idle' => 0, 'parked' => 1440, 'no_data' => 0, 'max_speed' => 0, 'overspeeds' => 0, 'trips' => 0, 'speed_limit' => 80];
        $all = [];
        for ($ago = 27; $ago >= 0; $ago--) {
            $all[$this->today->subDays($ago)->toDateString()] = [...$blank, 'km' => 10.0, ...($days[$ago] ?? [])];
        }

        return [...['days' => $all, 'totals' => ['km' => 280.0], 'no_duty_trips' => [], 'idling' => ['price_minor' => 10000],
            'fuel' => ['fills' => [], 'median_kmpl' => null], 'drivers' => []], ...$overrides];
    }

    /** @return list<string> */
    private function rules(array $a): array
    {
        return array_column($this->inOrganization(fn () => Insights::forVehicle($this->winger, $a, null, $this->today)), 'rule');
    }

    public function test_quiet_weeks_give_nothing(): void
    {
        $this->assertSame([], $this->rules($this->analytics()));
    }

    public function test_this_weeks_km_with_no_duty_idling_and_more_over_speeding(): void
    {
        $trip = ['from' => $this->today->setTime(18, 10), 'to' => $this->today->setTime(18, 35), 'minutes' => 25, 'km' => 8.4];
        $a = $this->analytics([0 => ['km_no_duty' => 8.4, 'idle' => 50, 'overspeeds' => 3], 1 => ['idle' => 20, 'overspeeds' => 1], 8 => ['overspeeds' => 1],
            10 => ['km_no_duty' => 40.0, 'idle' => 500, 'overspeeds' => 1]], ['no_duty_trips' => [$trip]]);   // day 10 is last week: not counted

        $this->assertSame(['no_duty_km', 'idling', 'overspeed_up'], $this->rules($a));
        $noDuty = $this->inOrganization(fn () => Insights::kmWithNoDuty($this->winger, $a, $this->today));
        $this->assertSame(['8.4 km driven with no duty this week', ['Wed 25 Nov, 6:10 pm · 8.4 km · 25 m']], [$noDuty['title'], $noDuty['items']]);
        $idle = $this->inOrganization(fn () => Insights::idling($this->winger, $a, $this->today));
        $this->assertSame('Engine on, standing for 1 h 10 m this week', $idle['title']);
        $this->assertStringContainsString('About 0.9 L of fuel', $idle['detail']);   // 70 min × 0.8 L/h
        $this->assertSame('Up from 2 the week before (limit 80 km/h).', $this->inOrganization(fn () => Insights::overspeedUp($this->winger, $a, $this->today))['detail']);
    }

    public function test_fuel_drivers_night_and_unused_rules(): void
    {
        [$good, $bad] = $this->inOrganization(fn () => [
            Expense::factory()->create(['vehicle_id' => $this->winger->id, 'category' => 'fuel', 'litres' => 40, 'spent_on' => '2026-11-10']),
            Expense::factory()->create(['vehicle_id' => $this->winger->id, 'category' => 'fuel', 'litres' => 80, 'spent_on' => '2026-11-20']),
        ]);
        $a = $this->analytics([0 => ['km' => 0.0], 1 => ['km' => 0.0], 2 => ['km' => 0.0], 3 => ['km' => 0.0]], [
            'fuel' => ['median_kmpl' => 10.0, 'fills' => [
                ['expense' => $good, 'litres' => 40.0, 'kmpl' => 10.0, 'flags' => []],
                ['expense' => $bad, 'litres' => 80.0, 'kmpl' => 8.0, 'flags' => ['Km per litre more than 15% below usual (10)', 'More than the tank holds (70 L)']],
            ]],
            'drivers' => [['driver' => new Driver(['name' => 'Suresh Kumar']), 'driving' => 400, 'night' => 100, 'longest' => 170]],
        ]);

        $this->assertSame(['kmpl_falling', 'fuel_mismatch', 'long_stretch', 'unused', 'night_driving'], $this->rules($a));
        $findings = collect($this->inOrganization(fn () => Insights::forVehicle($this->winger, $a, null, $this->today)))->keyBy('rule');
        $this->assertSame('Km per litre down to 8', $findings['kmpl_falling']['title']);
        $this->assertSame(['20 Nov · 80 L · Km per litre more than 15% below usual (10); More than the tank holds (70 L)'], $findings['fuel_mismatch']['items']);
        $this->assertSame('Suresh Kumar drove 2 h 50 m without a break', $findings['long_stretch']['title']);
        $this->assertSame('Not used for 4 days', $findings['unused']['title']);
        $this->assertSame('25% of duty driving at night', $findings['night_driving']['title']);
    }

    public function test_silent_tracker_service_soon_and_repeated_km_mismatch(): void
    {
        $this->inOrganization(function () {
            Duty::factory()->create(['vehicle_id' => $this->winger->id, 'number' => 'DS/1', 'status' => DutyStatus::InProgress, 'actual_start_at' => now()->subHour()]);
            ServiceSchedule::factory()->create(['vehicle_id' => $this->winger->id, 'label' => 'Oil change', 'every_km' => 10000, 'every_months' => null, 'last_done_km' => 40000]);
            OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'reading_km' => 48800]);
            // Two finished duties: GPS counted 100 km, the odometer says 150.
            foreach ([3, 5] as $daysAgo) {
                $start = now()->subDays($daysAgo);
                $duty = Duty::factory()->create(['vehicle_id' => $this->winger->id, 'number' => "DS/{$daysAgo}", 'status' => DutyStatus::Completed,
                    'actual_start_at' => $start, 'actual_end_at' => $start->copy()->addHours(3)]);
                $readings = [OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'duty_id' => $duty->id, 'reading_km' => 1000, 'read_at' => $start]),
                    OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'duty_id' => $duty->id, 'reading_km' => 1150, 'read_at' => $start->copy()->addHours(3)])];
                $duty->forceFill(['start_reading_id' => $readings[0]->id, 'end_reading_id' => $readings[1]->id])->save();
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $start->copy()->subMinute(), 'device_km' => 5000]);
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $start->copy()->addHours(2), 'device_km' => 5100]);
            }
        });
        // 2,800 km in 28 days is 100 a day: 1,200 km left is about 12 days.
        $a = $this->analytics(overrides: ['totals' => ['km' => 2800.0]]);

        $findings = collect($this->inOrganization(fn () => Insights::forVehicle($this->winger, $a, null, $this->today)))->keyBy('rule');
        $this->assertSame(['tracker_silent', 'km_mismatch', 'service_soon'], $findings->keys()->all());
        $this->assertSame(['Tracker silent during duty DS/1', 'danger'], [$findings['tracker_silent']['title'], $findings['tracker_silent']['severity']]);
        $this->assertSame('GPS and odometer km differ on 2 of 2 duties', $findings['km_mismatch']['title']);
        $this->assertSame('Oil change due in about 12 days', $findings['service_soon']['title']);
    }

    public function test_advice_while_driving(): void
    {
        $duty = $this->inOrganization(function () {
            // Driving since 09:00 without a stop; 95 km/h at 11:55. Now 12:00.
            for ($m = 0; $m < 180; $m++) {
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinutes(180 - $m), 'speed_kmh' => $m === 175 ? 95 : 50, 'ignition' => true]);
            }

            return Duty::factory()->create(['vehicle_id' => $this->winger->id, 'status' => DutyStatus::InProgress, 'actual_start_at' => now()->subHours(3)]);
        });

        $advice = $this->inOrganization(fn () => Insights::advice($duty));
        $this->assertSame(['Driving 3 h 00 m without a break. Stop for 15 minutes soon.', '95 km/h in the last 10 minutes, over the 80 km/h limit. Slow down.'], $advice);
        $this->get("/duties/{$duty->id}")->assertSee('Driving 3 h 00 m without a break');
    }

    public function test_the_insights_page_and_dashboard_card(): void
    {
        $this->inOrganization(fn () => Duty::factory()->create(['vehicle_id' => $this->winger->id, 'number' => 'DS/9', 'status' => DutyStatus::InProgress, 'actual_start_at' => now()]));

        $this->get('/insights')->assertOk()->assertSee('Tracker silent during duty DS/9')->assertSee('Act now');
        $this->get('/dashboard/figures')->assertOk()->assertSee('GPS this week')->assertSee('Tracker silent during duty DS/9');
    }
}
