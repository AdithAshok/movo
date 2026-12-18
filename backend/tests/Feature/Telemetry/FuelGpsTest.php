<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Expenses\Expenses;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FuelGpsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Vehicle $winger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        $this->winger = $this->inOrganization(fn () => Vehicle::factory()->create());
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function fuel(array $data): mixed
    {
        return $this->inOrganization(fn () => Expenses::record([
            'category' => 'fuel', 'amount' => '3500', 'litres' => 38.5, 'paid_by' => 'office', 'vehicle_id' => $this->winger->id,
            'spent_on' => app(CurrentOrganization::class)->today()->toDateString(), ...$data], null, $this->owner));
    }

    public function test_a_fuel_fill_entered_at_the_pump_keeps_where_the_vehicle_was_and_its_gps_km(): void
    {
        $this->inOrganization(fn () => VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinutes(5),
            'latitude' => 11.25, 'longitude' => 75.78, 'device_km' => 1234.5]));

        $fill = $this->fuel(['full_tank' => '1']);

        $this->assertSame([true, 11.25, 75.78, 1234.5], [$fill->full_tank, $fill->latitude, $fill->longitude, $fill->gps_km]);
    }

    public function test_old_positions_past_dates_and_other_expenses_are_not_tied_to_gps(): void
    {
        $this->inOrganization(fn () => VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subHour()]));

        $this->assertNull($this->fuel([])->gps_km);   // last fix an hour old
        $this->inOrganization(fn () => VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinute()]));
        $this->assertNull($this->fuel(['spent_on' => now()->subDays(3)->toDateString()])->gps_km);   // entered later from the bill
        $toll = $this->fuel(['category' => 'toll', 'full_tank' => '1']);
        $this->assertFalse($toll->full_tank);
        $this->assertNull($toll->litres);
    }

    public function test_the_vehicle_form_keeps_the_tank_size(): void
    {
        $this->get(route('vehicles.edit', $this->winger))->assertOk()->assertSee('Fuel tank (litres)');
        $this->get(route('expenses.create'))->assertOk()->assertSee('Filled the tank to full');
    }
}
