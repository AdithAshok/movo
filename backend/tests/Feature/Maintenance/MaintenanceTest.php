<?php

namespace Tests\Feature\Maintenance;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Enums\VehicleStatus;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Maintenance\Maintenance;
use App\Domain\Maintenance\Models\MaintenanceJob;
use App\Domain\Maintenance\Models\ServiceSchedule;
use App\Domain\Maintenance\Notifications\ServiceReminders;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Vehicle $winger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        $this->winger = $this->inOrganization(function () {
            $winger = Vehicle::factory()->create(['registration_no' => 'KL07CD4521']);
            OdometerReading::factory()->create(['vehicle_id' => $winger->id, 'reading_km' => 48352]);

            return $winger;
        });
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-11-22', 'Asia/Kolkata');
    }

    public function test_an_item_is_due_at_whichever_comes_first_km_or_date(): void
    {
        $schedule = new ServiceSchedule(['label' => 'Service', 'every_km' => 15000, 'every_months' => 12, 'last_done_on' => '2026-01-10', 'last_done_km' => 34000]);

        $status = Maintenance::status($schedule, 48352, $this->today());
        $this->assertSame(['due_soon', 49000, '2027-01-10'], [$status['state'], $status['due_km'], $status['due_on']->toDateString()]);
        $this->assertSame('Due at 49,000 km or by 10 Jan 2027 (648 km left, 49 days left).', $status['text']);

        $this->assertSame('overdue', Maintenance::status($schedule, 49100, $this->today())['state']);
        $this->assertSame('ok', Maintenance::status($schedule, 40000, $this->today())['state']);
        $this->assertSame('overdue', Maintenance::status($schedule, 40000, CarbonImmutable::parse('2027-01-11'))['state']);   // the date came first
        $this->assertSame('due_soon', Maintenance::status($schedule, 40000, CarbonImmutable::parse('2026-12-20'))['state']);
        $this->assertSame('unknown', Maintenance::status(new ServiceSchedule(['label' => 'AC', 'every_months' => 12]), 48352, $this->today())['state']);
        $this->assertSame('ok', Maintenance::status(new ServiceSchedule(['label' => 'Battery', 'every_months' => 36, 'last_done_on' => '2025-03-01']), null, $this->today())['state']);
    }

    public function test_current_km_adds_what_the_tracker_counted_since_the_last_reading(): void
    {
        $this->inOrganization(function () {
            $at = fn (string $time) => CarbonImmutable::parse("2026-11-22 {$time}", 'Asia/Kolkata');
            OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'reading_km' => 48400, 'read_at' => $at('10:00')]);
            // [time, tracker km]: 09:00 is before the last fix ahead of the reading; 11:00 is a new tracker starting from zero.
            foreach ([['09:00', 400], ['09:50', 420], ['10:30', 430], ['11:00', 5], ['11:30', 10]] as [$time, $km]) {
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $at($time), 'device_km' => $km]);
            }
            $noTracker = Vehicle::factory()->create();
            OdometerReading::factory()->create(['vehicle_id' => $noTracker->id, 'reading_km' => 1200]);
            $noReading = Vehicle::factory()->create();

            $this->assertSame([$this->winger->id => 48415, $noTracker->id => 1200],
                Maintenance::currentKm([$this->winger->id, $noTracker->id, $noReading->id]));
        });
    }

    public function test_default_schedule_and_editing_it(): void
    {
        $this->get("/vehicles/{$this->winger->id}")->assertOk()->assertSee('Set up schedule');
        $this->post("/vehicles/{$this->winger->id}/service-schedule/defaults")->assertRedirect("/vehicles/{$this->winger->id}/service-schedule");
        $this->post("/vehicles/{$this->winger->id}/service-schedule/defaults");   // nothing doubled
        $schedules = $this->inOrganization(fn () => ServiceSchedule::orderBy('id')->get());
        $this->assertSame(['Service', 'Tyres', 'Battery', 'AC service'], $schedules->pluck('label')->all());
        $this->assertSame([15000, 12], [$schedules[0]->every_km, $schedules[0]->every_months]);

        $items = $schedules->mapWithKeys(fn ($s) => [$s->id => ['label' => $s->label, 'every_km' => $s->every_km, 'every_months' => $s->every_months, 'is_active' => 1]])->all();
        $items[$schedules[0]->id] += ['last_done_on' => '2026-01-10', 'last_done_km' => 34000];
        $items[$schedules[3]->id]['is_active'] = 0;   // stop tracking AC

        $this->put("/vehicles/{$this->winger->id}/service-schedule", ['items' => $items + ['new' => ['label' => 'Wheel alignment', 'every_km' => '', 'every_months' => '']]])
            ->assertSessionHasErrors('items.new.every_km');
        $this->put("/vehicles/{$this->winger->id}/service-schedule", ['items' => $items + ['new' => ['label' => 'Tyres', 'every_km' => 10000, 'is_active' => 1]]])
            ->assertSessionHasErrors('items.new.label');
        $this->put("/vehicles/{$this->winger->id}/service-schedule", ['items' => $items + ['new' => ['label' => 'Wheel alignment', 'every_km' => 10000, 'is_active' => 1]]])
            ->assertRedirect("/vehicles/{$this->winger->id}")->assertSessionHasNoErrors();

        $this->assertSame(5, $this->inOrganization(fn () => ServiceSchedule::count()));
        $this->assertFalse($this->inOrganization(fn () => ServiceSchedule::where('label', 'AC service')->value('is_active')));
        $this->get("/vehicles/{$this->winger->id}")->assertSee('648 km left')->assertSee('Due soon')->assertDontSee('AC service');
        $this->get('/maintenance')->assertOk()->assertSee('KL 07 CD 4521')->assertSee('Wheel alignment');
        $this->get('/dashboard/figures')->assertSee('Service due');
    }

    public function test_recording_a_service_restarts_items_reads_the_odometer_and_books_the_bill(): void
    {
        [$service, $tyres, $bank] = $this->inOrganization(fn () => [
            ServiceSchedule::factory()->create(['vehicle_id' => $this->winger->id, 'label' => 'Service', 'last_done_on' => '2026-01-10', 'last_done_km' => 34000]),
            ServiceSchedule::factory()->create(['vehicle_id' => $this->winger->id, 'label' => 'Tyres', 'every_km' => 40000, 'every_months' => 36]),
            Account::factory()->create(['name' => 'SBI current']),
        ]);
        $form = ['started_on' => '2026-11-22', 'odometer_km' => 48900, 'garage' => 'Concorde Motors', 'done' => [$service->id], 'amount' => '6,850', 'paid_by' => 'office', 'paid_from_account_id' => $bank->id];

        $this->post("/vehicles/{$this->winger->id}/maintenance", ['odometer_km' => 48000] + $form)->assertSessionHasErrors('odometer_km');
        $this->post("/vehicles/{$this->winger->id}/maintenance", ['done' => [], 'description' => ''] + $form)->assertSessionHasErrors('done');
        $this->post("/vehicles/{$this->winger->id}/maintenance", $form)->assertRedirect("/vehicles/{$this->winger->id}")->assertSessionHasNoErrors();

        $this->inOrganization(function () use ($service, $tyres, $bank) {
            $job = MaintenanceJob::sole();
            $this->assertSame([['Service'], 48900, 'Concorde Motors'], [$job->done_items, $job->odometer_km, $job->garage]);
            $this->assertSame(['2026-11-22', 48900], [$service->fresh()->last_done_on->toDateString(), $service->fresh()->last_done_km]);
            $this->assertNull($tyres->fresh()->last_done_km);
            $this->assertSame(48900, OdometerReading::latestFor($this->winger->id)->reading_km);
            $expense = Expense::sole();
            $this->assertSame(['repair', 685000, 'approved', 'Service at Concorde Motors', $job->expense_id], [$expense->category->value, $expense->amount_minor, $expense->status->value, $expense->description, $expense->id]);
            $this->assertSame(685000, Ledger::balance(Ledger::account('repairs')));
            $this->assertSame(-685000, Ledger::balance($bank));
            $this->assertSame(VehicleStatus::Available, $this->winger->fresh()->status());
        });
        $this->get('/maintenance')->assertSee('Concorde Motors')->assertSee('₹6,850.00', false);
    }

    public function test_a_vehicle_in_the_garage_shows_in_maintenance_and_trips_warn(): void
    {
        $this->post("/vehicles/{$this->winger->id}/maintenance", ['started_on' => '2026-11-22', 'in_garage' => '1', 'garage' => 'Local garage', 'description' => 'Clutch plate'])->assertSessionHasNoErrors();
        $job = $this->inOrganization(fn () => MaintenanceJob::sole());
        $this->assertSame(VehicleStatus::InMaintenance, $this->inOrganization(fn () => $this->winger->fresh()->status()));
        $this->get('/vehicles')->assertSee('In maintenance');

        $booking = $this->inOrganization(fn () => Booking::factory()->create(['status' => 'confirmed']));
        $driver = $this->inOrganization(fn () => Driver::factory()->create(['licence_expiry' => '2030-01-01']));
        $this->post("/bookings/{$booking->id}/duties", ['vehicle_id' => $this->winger->id, 'driver_id' => $driver->id,
            'planned_start_at' => '2026-12-01T06:00', 'planned_end_at' => '2026-12-01T20:00'])->assertSessionHasErrors('warnings');

        $this->post("/maintenance/{$job->id}/finish", ['finished_on' => '2026-11-21'])->assertSessionHasErrors('finished_on');
        $this->post("/maintenance/{$job->id}/finish", ['finished_on' => '2026-11-22'])->assertSessionHasNoErrors();
        $this->assertSame(VehicleStatus::Available, $this->inOrganization(fn () => $this->winger->fresh()->status()));
    }

    public function test_due_items_are_reminded_once_per_stage(): void
    {
        Notification::fake();
        $mechanic = $this->addMember($this->organization, User::factory()->create(), 'Mechanic');
        $this->inOrganization(fn () => ServiceSchedule::factory()->create(['vehicle_id' => $this->winger->id, 'label' => 'Service', 'last_done_on' => '2026-01-10', 'last_done_km' => 34000]));

        $this->artisan('movo:send-reminders', ['--date' => '2026-11-22'])->assertSuccessful();
        $this->artisan('movo:send-reminders', ['--date' => '2026-11-23'])->assertSuccessful();   // same stage: nothing new

        Notification::assertSentToTimes($mechanic, ServiceReminders::class, 1);
        Notification::assertSentTo($mechanic, ServiceReminders::class, fn (ServiceReminders $n) => str_contains($n->toArray($mechanic)['items'][0]['text'], 'KL 07 CD 4521: Service due soon'));

        // Once overdue, it is a new stage.
        $this->inOrganization(fn () => OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'reading_km' => 49100]));
        $this->artisan('movo:send-reminders', ['--date' => '2026-11-24']);
        Notification::assertSentToTimes($mechanic, ServiceReminders::class, 2);
    }

    public function test_permissions(): void
    {
        $accountant = $this->addMember($this->organization, User::factory()->create(), 'Accountant');
        $mechanic = $this->addMember($this->organization, User::factory()->create(), 'Mechanic');

        $this->actingAs($accountant)->get('/maintenance')->assertOk();
        $this->get("/vehicles/{$this->winger->id}/maintenance/create")->assertForbidden();
        $this->actingAs($mechanic)->get("/vehicles/{$this->winger->id}/maintenance/create")->assertOk();
        $this->post("/vehicles/{$this->winger->id}/maintenance", ['started_on' => '2026-11-22', 'description' => 'Wiper blades'])->assertSessionHasNoErrors();
    }
}
