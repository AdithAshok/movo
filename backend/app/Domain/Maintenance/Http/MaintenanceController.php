<?php

namespace App\Domain\Maintenance\Http;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\Models\Account;
use App\Domain\Maintenance\Maintenance;
use App\Domain\Maintenance\Models\MaintenanceJob;
use App\Domain\Maintenance\Models\ServiceSchedule;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaintenanceController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('maintenance.index', [
            'due' => Maintenance::dueList($this->current->today()),
            'open' => MaintenanceJob::with('vehicle')->whereNull('finished_on')->orderBy('started_on')->get(),
            'recent' => MaintenanceJob::with(['vehicle', 'expense'])->latest('started_on')->latest('id')->limit(20)->get(),
            'vehiclesWithout' => Vehicle::whereNull('archived_at')->whereDoesntHave('serviceSchedules')->orderBy('registration_no')->get(),
        ]);
    }

    public function create(Vehicle $vehicle): View
    {
        return view('maintenance.create', [
            'vehicle' => $vehicle,
            'schedules' => $vehicle->serviceSchedules()->where('is_active', true)->get(),
            'lastKm' => OdometerReading::latestFor($vehicle->id)?->reading_km,
            'moneyAccounts' => Account::money()->get(),
        ]);
    }

    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $today = $this->current->today()->toDateString();
        $data = $request->validate([
            'started_on' => ['required', 'date', 'before_or_equal:'.$today],
            'in_garage' => ['boolean'],
            'odometer_km' => ['nullable', 'integer', 'between:0,9999999'],
            'garage' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'done' => ['array'],
            'done.*' => ['integer'],
            'amount' => ['nullable', 'string', 'max:20'],
            'paid_by' => ['required_with:amount', Rule::in(array_keys(Expense::PAID_BY))],
            'paid_from_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('organization_id', $this->current->require())->whereNotNull('money_kind')],
        ], ['started_on.before_or_equal' => 'The date cannot be in the future.']);
        if (empty($data['done']) && blank($data['description'] ?? null)) {
            throw ValidationException::withMessages(['done' => 'Tick what was done, or describe the work.']);
        }
        if (filled($data['amount'] ?? null) && $data['paid_by'] === 'driver') {
            throw ValidationException::withMessages(['paid_by' => 'Record a driver-paid bill as an expense on the driver\'s duty instead.']);
        }

        $started = substr($data['started_on'], 0, 10);
        Maintenance::record($vehicle, [
            'started_on' => $started,
            'finished_on' => $request->boolean('in_garage') ? null : $started,
            'odometer_km' => isset($data['odometer_km']) ? (int) $data['odometer_km'] : null,
            'garage' => $data['garage'] ?? null,
            'description' => $data['description'] ?? null,
        ], array_map('intval', $data['done'] ?? []),
            filled($data['amount'] ?? null) ? ['amount' => $data['amount'], 'paid_by' => $data['paid_by'], 'paid_from_account_id' => $data['paid_from_account_id'] ?? null] : null,
            $request->user());

        return to_route('vehicles.show', $vehicle)->with('status', $request->boolean('in_garage') ? 'Recorded. The vehicle shows as in maintenance until you mark it back on the road.' : 'Service recorded.');
    }

    public function finish(Request $request, MaintenanceJob $job): RedirectResponse
    {
        $data = $request->validate(['finished_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()]]);
        Maintenance::finish($job, substr($data['finished_on'], 0, 10));

        return back()->with('status', 'Back on the road.');
    }

    public function editSchedules(Vehicle $vehicle): View
    {
        return view('maintenance.schedules', ['vehicle' => $vehicle, 'schedules' => $vehicle->serviceSchedules()->get()]);
    }

    /** Edit intervals and when each item was last done; a blank new row adds an item. */
    public function updateSchedules(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['array'],
            'items.*.label' => ['nullable', 'string', 'max:60'],
            'items.*.every_km' => ['nullable', 'integer', 'between:100,500000'],
            'items.*.every_months' => ['nullable', 'integer', 'between:1,120'],
            'items.*.last_done_on' => ['nullable', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'items.*.last_done_km' => ['nullable', 'integer', 'between:0,9999999'],
            'items.*.is_active' => ['boolean'],
        ], ['items.*.last_done_on.before_or_equal' => 'The last done date cannot be in the future.']);

        DB::transaction(function () use ($data, $vehicle) {
            $existing = $vehicle->serviceSchedules()->get()->keyBy('id');
            foreach ($data['items'] ?? [] as $key => $item) {
                $schedule = $existing->get((int) $key);
                if (! $schedule && blank($item['label'] ?? null)) {
                    continue;   // the unused blank row
                }
                if (blank($item['label'] ?? null)) {
                    throw ValidationException::withMessages(["items.{$key}.label" => 'Give the item a name.']);
                }
                if (empty($item['every_km']) && empty($item['every_months'])) {
                    throw ValidationException::withMessages(["items.{$key}.every_km" => 'Set every how many km or months it is due.']);
                }
                $values = ['label' => trim($item['label']), 'every_km' => $item['every_km'] ?? null, 'every_months' => $item['every_months'] ?? null,
                    'last_done_on' => $item['last_done_on'] ?? null, 'last_done_km' => $item['last_done_km'] ?? null, 'is_active' => (bool) ($item['is_active'] ?? false)];
                if (($duplicate = $vehicle->serviceSchedules()->where('label', $values['label'])->first()) && $duplicate->id !== $schedule?->id) {
                    throw ValidationException::withMessages(["items.{$key}.label" => "There is already an item called {$values['label']}."]);
                }
                $schedule ? $schedule->update($values) : ServiceSchedule::create(['vehicle_id' => $vehicle->id, ...$values]);
            }
        });

        return to_route('vehicles.show', $vehicle)->with('status', 'Service schedule saved.');
    }

    public function defaults(Vehicle $vehicle): RedirectResponse
    {
        $created = Maintenance::setUpDefaults($vehicle);

        return to_route('maintenance.schedules', $vehicle)->with('status', $created ? "Added {$created} items. Enter when each was last done." : 'The default items are already there.');
    }
}
