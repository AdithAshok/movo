<?php

namespace App\Domain\Reports;

use App\Domain\Documents\Documents;
use App\Domain\Documents\ExpiryStatus;
use App\Domain\Documents\Models\Document;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Enums\DriverStatus;
use App\Domain\People\Models\Driver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Fleet and compliance figures for the current organisation. Report query: the dashboard uses it
 * now and MOVO AI will call the same methods later, so both always show the same numbers.
 */
final class FleetOverview
{
    public function __construct(private CarbonImmutable $today) {}

    /**
     * @return array{vehicles: array<string, int>, vehicles_total: int, vehicles_on_trip: int, drivers_active: int, documents: array<string, int>}
     */
    public function counts(): array
    {
        $byLifecycle = Vehicle::whereNull('archived_at')->toBase()
            ->selectRaw('lifecycle_status, COUNT(*) AS total')->groupBy('lifecycle_status')->pluck('total', 'lifecycle_status');

        $vehicles = [];
        foreach (Lifecycle::cases() as $lifecycle) {
            $vehicles[$lifecycle->value] = (int) ($byLifecycle[$lifecycle->value] ?? 0);
        }

        $documents = [];
        foreach ([ExpiryStatus::Expired, ExpiryStatus::Expiring, ExpiryStatus::Missing] as $status) {
            $query = Documents::ofActiveRecords();
            Documents::whereStatus($query, $status, $this->today);
            $documents[$status->value] = $query->count();
        }

        return [
            'vehicles' => $vehicles,
            'vehicles_total' => array_sum($vehicles),
            'vehicles_on_trip' => Duty::where('status', DutyStatus::InProgress)->distinct()->count('vehicle_id'),
            'drivers_active' => Driver::ours()->whereNull('archived_at')->where('status', DriverStatus::Active)->count(),
            'documents' => $documents,
        ];
    }

    /**
     * The most urgent documents: expired (oldest first), then expiring (soonest first), then missing.
     *
     * @return Collection<int, Document>
     */
    public function needsAttention(int $limit = 8): Collection
    {
        $list = collect();
        foreach ([ExpiryStatus::Expired, ExpiryStatus::Expiring, ExpiryStatus::Missing] as $status) {
            if ($list->count() >= $limit) {
                break;
            }
            $query = Documents::ofActiveRecords()->with('documentable')->orderBy('expires_on')->orderBy('id');
            Documents::whereStatus($query, $status, $this->today);
            $list = $list->concat($query->limit($limit - $list->count())->get());
        }

        return $list->values();
    }
}
