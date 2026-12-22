<?php

namespace Tests\Feature\Expenses;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Expenses\ExpenseTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $driverUser;

    private Duty $duty;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 12, 20)->setTime(12, 0));
        $this->organization = $this->createOrganization();
        $this->owner = $this->addMember($this->organization, User::factory()->create(['name' => 'Asha']));
        $this->driverUser = $this->addMember($this->organization, User::factory()->create(), 'Driver');
        $this->duty = $this->inOrganization(fn () => Duty::factory()->create([
            'status' => 'in_progress',
            'driver_id' => Driver::factory()->create(['name' => 'Suresh', 'user_id' => $this->driverUser->id])->id,
        ]));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    public function test_a_driver_sends_an_expense_from_their_duty_and_the_office_approves_it(): void
    {
        $this->actingAs($this->driverUser);
        $this->post("/my/duties/{$this->duty->id}/expenses", ['category' => 'toll', 'amount' => 'abc', 'paid_by' => 'driver'])->assertSessionHasErrors('amount');
        $this->post("/my/duties/{$this->duty->id}/expenses", [
            'category' => 'toll', 'amount' => '180', 'paid_by' => 'driver', 'description' => 'Walayar',
            'receipt' => [UploadedFile::fake()->image('bill.jpg'), UploadedFile::fake()->create('page-2.pdf', 50, 'application/pdf')],
        ])->assertRedirect("/my/duties/{$this->duty->id}")->assertSessionHasNoErrors();

        $expense = $this->inOrganization(fn () => Expense::sole());
        $this->assertSame(['submitted', 18000, true, '2026-12-20', $this->duty->vehicle_id, $this->duty->driver_id],
            [$expense->status->value, $expense->amount_minor, $expense->billable, $expense->spent_on->toDateString(), $expense->vehicle_id, $expense->driver_id]);
        $this->assertCount(2, $expense->receipts());   // a photo and a PDF page of the same bill
        Storage::disk('local')->assertExists(array_column($expense->receipts(), 'path'));
        $this->get("/my/duties/{$this->duty->id}")->assertSee('Awaiting approval')->assertSee('₹180.00', false);

        $this->actingAs($this->owner);
        $this->get("/expenses/{$expense->id}")->assertSee("/expenses/{$expense->id}/receipt/1", false);
        $this->get("/expenses/{$expense->id}/receipt/1")->assertOk();
        $this->get("/expenses/{$expense->id}/receipt/2")->assertNotFound();
        $this->get('/dashboard/figures')->assertSee('Expenses to approve');
        $this->get("/duties/{$this->duty->id}")->assertSee('Toll')->assertSee('charge customer');
        $this->get("/expenses/{$expense->id}")->assertOk()->assertSee('Approve');
        $this->get("/expenses/{$expense->id}/receipt")->assertOk();
        $this->post("/expenses/{$expense->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $expense->fresh()->status->value);
        $this->post("/expenses/{$expense->id}/approve")->assertSessionHasErrors('expense');
    }

    public function test_rejection_needs_a_reason_and_the_driver_sees_it(): void
    {
        $expense = $this->inOrganization(fn () => Expense::factory()->create(['duty_id' => $this->duty->id, 'vehicle_id' => $this->duty->vehicle_id]));

        $this->actingAs($this->owner)->post("/expenses/{$expense->id}/reject")->assertSessionHasErrors('reject_reason');
        $this->post("/expenses/{$expense->id}/reject", ['reject_reason' => 'Bill does not match'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $expense->fresh()->status->value);

        $this->actingAs($this->driverUser)->get("/my/duties/{$this->duty->id}")->assertSee('Rejected')->assertSee('Bill does not match');
    }

    public function test_drivers_add_expenses_only_to_their_own_started_duties(): void
    {
        $form = ['category' => 'fuel', 'amount' => '4200', 'paid_by' => 'driver'];
        [$assigned, $other] = $this->inOrganization(fn () => [
            Duty::factory()->create(['driver_id' => $this->duty->driver_id]),
            Duty::factory()->create(['status' => 'in_progress']),
        ]);

        $this->actingAs($this->driverUser);
        $this->post("/my/duties/{$assigned->id}/expenses", $form)->assertSessionHasErrors('duty');
        $this->post("/my/duties/{$other->id}/expenses", $form)->assertNotFound();
        $this->get('/expenses')->assertForbidden();
        $this->assertSame(0, $this->inOrganization(fn () => Expense::count()));
    }

    public function test_the_office_records_expenses_and_an_approver_approves_as_they_save(): void
    {
        [$vehicle, $bank] = $this->inOrganization(fn () => [Vehicle::factory()->create(), Account::factory()->create(['name' => 'SBI current'])]);

        $this->actingAs($this->owner);
        $this->get("/expenses/create?duty={$this->duty->id}")->assertOk()->assertSee($this->duty->number);
        $this->post('/expenses', ['spent_on' => '2026-12-21', 'category' => 'fuel', 'amount' => '100', 'paid_by' => 'office'])
            ->assertSessionHasErrors('spent_on');

        // The duty decides the vehicle and driver, whatever was picked.
        $this->post('/expenses', ['spent_on' => '2026-12-19', 'category' => 'fuel', 'amount' => '4,200.50', 'litres' => '45.5',
            'paid_by' => 'office', 'paid_from_account_id' => $bank->id, 'duty_id' => $this->duty->id, 'vehicle_id' => $vehicle->id])->assertRedirect("/duties/{$this->duty->id}");
        $expense = $this->inOrganization(fn () => Expense::sole());
        $this->assertSame(['approved', 420050, '45.50', false, $this->duty->vehicle_id, $this->owner->id],
            [$expense->status->value, $expense->amount_minor, $expense->litres, $expense->billable, $expense->vehicle_id, $expense->decided_by]);

        // A fleet manager records but cannot approve.
        $manager = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');
        $this->actingAs($manager)->post('/expenses', ['spent_on' => '2026-12-20', 'category' => 'repair', 'amount' => '450', 'paid_by' => 'office', 'vehicle_id' => $vehicle->id]);
        $pending = $this->inOrganization(fn () => Expense::latest('id')->first());
        $this->assertSame('submitted', $pending->status->value);
        $this->get("/expenses/{$pending->id}")->assertOk()->assertDontSee('Approve');
        $this->post("/expenses/{$pending->id}/approve")->assertForbidden();
    }

    public function test_the_list_filters_by_status_and_others_cannot_see_it(): void
    {
        $this->inOrganization(function () {
            Expense::factory()->create(['description' => 'Pending toll']);
            Expense::factory()->create(['description' => 'Old fuel'])->forceFill(['status' => 'approved'])->save();
        });

        $this->actingAs($this->owner)->get('/expenses')->assertOk();
        app(CurrentOrganization::class)->set($this->organization);
        Livewire::test(ExpenseTable::class)->set('filters', ['status' => 'submitted'])->assertSee('Pending toll')->assertDontSee('Old fuel');

        $mechanic = $this->addMember($this->organization, User::factory()->create(), 'Mechanic');
        $this->actingAs($mechanic)->get('/expenses')->assertForbidden();
    }
}
