<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Ai\Models\AiRequest;
use App\Domain\Audit\AuditLog;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\Receipt;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Bookings\Models\RateCard;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentVersion;
use App\Domain\Documents\Models\ReminderDelivery;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePhoto;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\Income;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Domain\Maintenance\Models\MaintenanceJob;
use App\Domain\Maintenance\Models\ServiceSchedule;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\DutyInspection;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Parties\Models\Partner;
use App\Domain\Parties\Models\PartnerCategory;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Models\GpsDay;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Models\TripShare;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\MissingOrganizationContext;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Tenant isolation contract. Every tenant model (uses BelongsToOrganization and has a factory)
 * must be listed in tenantModels(); every module adds its models here.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{class-string<Model>}> */
    public static function tenantModels(): array
    {
        return [
            'branch' => [Branch::class],
            'invitation' => [Invitation::class],
            'audit log' => [AuditLog::class],
            'vehicle' => [Vehicle::class],
            'vehicle photo' => [VehiclePhoto::class],
            'driver' => [Driver::class],
            'document' => [Document::class],
            'document version' => [DocumentVersion::class],
            'reminder delivery' => [ReminderDelivery::class],
            'party' => [Party::class],
            'booking' => [Booking::class],
            'quotation' => [Quotation::class],
            'rate card' => [RateCard::class],
            'duty' => [Duty::class],
            'odometer reading' => [OdometerReading::class],
            'duty inspection' => [DutyInspection::class],
            'expense' => [Expense::class],
            'account' => [Account::class],
            'journal entry' => [JournalEntry::class],
            'journal line' => [JournalLine::class],
            'invoice' => [Invoice::class],
            'invoice line' => [InvoiceLine::class],
            'receipt' => [Receipt::class],
            'service schedule' => [ServiceSchedule::class],
            'maintenance job' => [MaintenanceJob::class],
            'gps tracker' => [GpsTracker::class],
            'vehicle position' => [VehiclePosition::class],
            'gps day' => [GpsDay::class],
            'place' => [Place::class],
            'partner' => [Partner::class],
            'partner category' => [PartnerCategory::class],
            'money category' => [MoneyCategory::class],
            'income' => [Income::class],
            'trip share' => [TripShare::class],
            'ai request' => [AiRequest::class],
        ];
    }

    /**
     * Every URL that takes a tenant record id. Modules add their routes here.
     *
     * @return array<string, array{string, string}> method, URI with {vehicle} / {photo}
     */
    public static function tenantRoutes(): array
    {
        return [
            'vehicle page' => ['GET', '/vehicles/{vehicle}'],
            'vehicle edit' => ['GET', '/vehicles/{vehicle}/edit'],
            'vehicle update' => ['PUT', '/vehicles/{vehicle}'],
            'vehicle archive' => ['POST', '/vehicles/{vehicle}/archive'],
            'vehicle restore' => ['POST', '/vehicles/{vehicle}/restore'],
            'vehicle odometer' => ['POST', '/vehicles/{vehicle}/odometer'],
            'vehicle photo upload' => ['POST', '/vehicles/{vehicle}/photos'],
            'vehicle photo' => ['GET', '/vehicles/{vehicle}/photos/{photo}'],
            'vehicle photo delete' => ['DELETE', '/vehicles/{vehicle}/photos/{photo}'],
            'driver page' => ['GET', '/drivers/{driver}'],
            'driver edit' => ['GET', '/drivers/{driver}/edit'],
            'driver update' => ['PUT', '/drivers/{driver}'],
            'driver archive' => ['POST', '/drivers/{driver}/archive'],
            'driver restore' => ['POST', '/drivers/{driver}/restore'],
            'driver invite' => ['POST', '/drivers/{driver}/invite'],
            'document page' => ['GET', '/documents/{document}'],
            'document update' => ['PUT', '/documents/{document}'],
            'document upload' => ['POST', '/documents/{document}/versions'],
            'document verify' => ['POST', '/documents/{document}/verify'],
            'document delete' => ['DELETE', '/documents/{document}'],
            'document file' => ['GET', '/documents/{document}/versions/{version}'],
            'party page' => ['GET', '/parties/{party}'],
            'party edit' => ['GET', '/parties/{party}/edit'],
            'party update' => ['PUT', '/parties/{party}'],
            'party archive' => ['POST', '/parties/{party}/archive'],
            'party restore' => ['POST', '/parties/{party}/restore'],
            'customer statement' => ['GET', '/money/customers/{party}'],
            'booking page' => ['GET', '/bookings/{booking}'],
            'booking edit' => ['GET', '/bookings/{booking}/edit'],
            'booking update' => ['PUT', '/bookings/{booking}'],
            'booking cancel' => ['POST', '/bookings/{booking}/cancel'],
            'booking complete' => ['POST', '/bookings/{booking}/complete'],
            'booking confirm' => ['POST', '/bookings/{booking}/quotations/{quotation}/confirm'],
            'quote pdf' => ['GET', '/bookings/{booking}/quotations/{quotation}/pdf'],
            'rate card edit' => ['GET', '/settings/rate-cards/{rate_card}/edit'],
            'rate card update' => ['PUT', '/settings/rate-cards/{rate_card}'],
            'assign duty' => ['POST', '/bookings/{booking}/duties'],
            'duty page' => ['GET', '/duties/{duty}'],
            'duty start' => ['POST', '/duties/{duty}/start'],
            'duty end' => ['POST', '/duties/{duty}/end'],
            'duty cancel' => ['POST', '/duties/{duty}/cancel'],
            'duty slip' => ['GET', '/duties/{duty}/slip'],
            'odometer photo' => ['GET', '/duties/{duty}/readings/{reading}/photo'],
            'my duty' => ['GET', '/my/duties/{duty}'],
            'my duty accept' => ['POST', '/my/duties/{duty}/accept'],
            'my duty start' => ['POST', '/my/duties/{duty}/start'],
            'my duty end' => ['POST', '/my/duties/{duty}/end'],
            'my duty expense' => ['POST', '/my/duties/{duty}/expenses'],
            'expense page' => ['GET', '/expenses/{expense}'],
            'expense receipt' => ['GET', '/expenses/{expense}/receipt'],
            'expense approve' => ['POST', '/expenses/{expense}/approve'],
            'expense reject' => ['POST', '/expenses/{expense}/reject'],
            'money account' => ['GET', '/money/accounts/{account}'],
            'opening balance' => ['POST', '/money/accounts/{account}/opening'],
            'journal entry' => ['GET', '/money/entries/{entry}'],
            'journal entry reverse' => ['POST', '/money/entries/{entry}/reverse'],
            'vehicle into the books' => ['POST', '/money/vehicles/{vehicle}/books'],
            'vehicle emi' => ['POST', '/money/vehicles/{vehicle}/emi'],
            'vehicle depreciation' => ['POST', '/money/vehicles/{vehicle}/depreciation'],
            'invoice create' => ['GET', '/bookings/{booking}/invoices/create'],
            'invoice store' => ['POST', '/bookings/{booking}/invoices'],
            'invoice page' => ['GET', '/invoices/{invoice}'],
            'invoice pdf' => ['GET', '/invoices/{invoice}/pdf'],
            'invoice cancel' => ['POST', '/invoices/{invoice}/cancel'],
            'receipt page' => ['GET', '/receipts/{receipt}'],
            'receipt cancel' => ['POST', '/receipts/{receipt}/cancel'],
            'duty pay' => ['POST', '/duties/{duty}/pay'],
            'record service' => ['GET', '/vehicles/{vehicle}/maintenance/create'],
            'save service' => ['POST', '/vehicles/{vehicle}/maintenance'],
            'finish service' => ['POST', '/maintenance/{job}/finish'],
            'service schedule' => ['GET', '/vehicles/{vehicle}/service-schedule'],
            'save service schedule' => ['PUT', '/vehicles/{vehicle}/service-schedule'],
            'default service schedule' => ['POST', '/vehicles/{vehicle}/service-schedule/defaults'],
            'driver account' => ['GET', '/money/drivers/{driver}'],
            'driver settle' => ['POST', '/money/drivers/{driver}/move'],
            'driver undo' => ['POST', '/money/drivers/{driver}/entries/{entry}/undo'],
            'gps tracker edit' => ['GET', '/settings/gps/{vehicle}'],
            'gps tracker save' => ['PUT', '/settings/gps/{vehicle}'],
            'gps tracker remove' => ['DELETE', '/settings/gps/{vehicle}'],
            'route history' => ['GET', '/gps/{vehicle}/history'],
            'duty share' => ['POST', '/duties/{duty}/share'],
            'duty share off' => ['POST', '/duties/{duty}/share/off'],
            'my duty share' => ['POST', '/my/duties/{duty}/share'],
            'my duty share off' => ['POST', '/my/duties/{duty}/share/off'],
            'place delete' => ['DELETE', '/gps/places/{place}'],
            'partner edit' => ['GET', '/partners/{partner}/edit'],
            'partner update' => ['PUT', '/partners/{partner}'],
            'partner archive' => ['POST', '/partners/{partner}/archive'],
            'partner category update' => ['PUT', '/partners/categories/{category}'],
            'money category update' => ['PUT', '/money/categories/{moneyCategory}'],
            'income void' => ['POST', '/money/income/{income}/void'],
            'income receipt' => ['GET', '/money/income/{income}/receipt'],
            'expense change' => ['PUT', '/expenses/{expense}'],
            'duty history' => ['GET', '/history/duty/{duty}'],
            'booking history' => ['GET', '/history/booking/{booking}'],
        ];
    }

    #[DataProvider('tenantRoutes')]
    public function test_another_organisations_records_are_not_found_by_url(string $method, string $uri): void
    {
        $this->signInWithOrganization();
        $theirs = $this->createOrganization();
        $ids = $this->current()->runAs($theirs, function () {
            $vehicle = Vehicle::factory()->create();
            $version = DocumentVersion::factory()->create();

            return [
                '{vehicle}' => $vehicle->id,
                '{photo}' => VehiclePhoto::factory()->create(['vehicle_id' => $vehicle->id])->id,
                '{driver}' => Driver::factory()->create()->id,
                '{document}' => $version->document_id,
                '{version}' => $version->id,
                '{party}' => Party::factory()->create()->id,
                '{place}' => Place::factory()->create()->id,
                '{partner}' => Partner::factory()->create()->id,
                '{category}' => PartnerCategory::factory()->create()->id,
                '{moneyCategory}' => MoneyCategory::factory()->create()->id,
                '{income}' => Income::factory()->create(['receipt_path' => 'x.jpg'])->id,
                ...(function () {
                    $quotation = Quotation::factory()->create();

                    return ['{booking}' => $quotation->booking_id, '{quotation}' => $quotation->id, '{rate_card}' => RateCard::factory()->create()->id];
                })(),
                ...(function () {
                    $duty = Duty::factory()->create();
                    $reading = OdometerReading::factory()->create(['vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'photo_path' => 'x.jpg']);

                    return ['{duty}' => $duty->id, '{reading}' => $reading->id,
                        '{expense}' => Expense::factory()->create(['receipt_path' => 'x.jpg'])->id,
                        '{account}' => Account::factory()->create()->id, '{entry}' => JournalEntry::factory()->create()->id,
                        '{invoice}' => Invoice::factory()->create()->id, '{receipt}' => Receipt::factory()->create()->id,
                        '{job}' => MaintenanceJob::factory()->create(['finished_on' => null])->id];
                })(),
            ];
        });

        $this->call($method, strtr($uri, $ids))->assertNotFound();
    }

    private function current(): CurrentOrganization
    {
        return app(CurrentOrganization::class);
    }

    /** @param class-string<Model> $model */
    #[DataProvider('tenantModels')]
    public function test_another_organisations_records_cannot_be_read_changed_or_deleted(string $model): void
    {
        [$mine, $theirs] = Organization::factory()->count(2)->create();
        $foreign = $this->current()->runAs($theirs, fn () => $model::factory()->create());

        $this->current()->runAs($mine, function () use ($model, $foreign) {
            $own = $model::factory()->create();

            // Factories may create related rows too (e.g. a vehicle's placeholder documents): all must be ours.
            $this->assertContains($own->id, $model::pluck('id')->all());
            $this->assertSame([$own->organization_id], $model::pluck('organization_id')->unique()->values()->all());
            $this->assertNull($model::find($foreign->id));
            // created_at exists on every tenant table (append-only ones have no updated_at).
            $this->assertSame(0, $model::whereKey($foreign->id)->update(['created_at' => now()->subDay()]));
            $this->assertSame(0, $model::whereKey($foreign->id)->delete());
        });

        $this->assertTrue($this->current()->runAs($theirs, fn () => $model::whereKey($foreign->id)->exists()));
    }

    /** @param class-string<Model> $model */
    #[DataProvider('tenantModels')]
    public function test_new_records_belong_to_the_current_organisation(string $model): void
    {
        $organization = Organization::factory()->create();

        $record = $this->current()->runAs($organization, fn () => $model::factory()->create());

        $this->assertSame($organization->id, $record->organization_id);
    }

    /** @param class-string<Model> $model */
    #[DataProvider('tenantModels')]
    public function test_records_cannot_be_created_for_another_organisation(string $model): void
    {
        [$mine, $theirs] = Organization::factory()->count(2)->create();

        $this->expectException(LogicException::class);
        $this->current()->runAs($mine, fn () => $model::factory()->create(['organization_id' => $theirs->id]));
    }

    /** @param class-string<Model> $model */
    #[DataProvider('tenantModels')]
    public function test_queries_without_an_organisation_fail_closed(string $model): void
    {
        $this->assertNull($this->current()->id());

        $this->expectException(MissingOrganizationContext::class);
        $model::query()->count();
    }

    /** @param class-string<Model> $model */
    #[DataProvider('tenantModels')]
    public function test_creating_without_an_organisation_fails_closed(string $model): void
    {
        $this->expectException(MissingOrganizationContext::class);
        $model::factory()->create();
    }

    public function test_the_database_rejects_a_reference_into_another_organisation(): void
    {
        [$mine, $theirs] = Organization::factory()->count(2)->create();
        $foreignBranch = $this->current()->runAs($theirs, fn () => Branch::factory()->create());

        $this->expectException(QueryException::class);
        $mine->users()->attach(User::factory()->create(), ['status' => 'active', 'branch_id' => $foreignBranch->id]);
    }

    public function test_a_member_of_two_organisations_switches_between_them(): void
    {
        $user = User::factory()->create();
        $alpha = Organization::factory()->create(['name' => 'Alpha Travels']);
        $beta = Organization::factory()->create(['name' => 'Beta Tours']);
        foreach ([$alpha, $beta] as $organization) {
            $organization->users()->attach($user, ['status' => 'active']);
        }

        $this->actingAs($user)->get('/')->assertOk()->assertSee('Switch organisation, current: Alpha Travels');

        $this->post("/organizations/{$beta->id}/switch")->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Switch organisation, current: Beta Tours');
        $this->assertSame($beta->id, $this->current()->id());

        // Removing the membership takes effect on the very next request.
        $beta->users()->updateExistingPivot($user->id, ['status' => 'disabled']);
        $this->get('/')->assertOk()->assertSee('Alpha Travels')->assertDontSee('Beta Tours');
    }

    public function test_switching_to_an_organisation_without_active_membership_is_not_found(): void
    {
        $user = User::factory()->create();
        $mine = Organization::factory()->create();
        $disabled = Organization::factory()->create();
        $stranger = Organization::factory()->create();
        $mine->users()->attach($user, ['status' => 'active']);
        $disabled->users()->attach($user, ['status' => 'disabled']);

        $this->actingAs($user);
        $this->post("/organizations/{$stranger->id}/switch")->assertNotFound();
        $this->post("/organizations/{$disabled->id}/switch")->assertNotFound();
    }

    public function test_a_user_without_an_active_organisation_is_refused(): void
    {
        $user = User::factory()->create();
        Organization::factory()->create()->users()->attach($user, ['status' => 'disabled']);

        $this->actingAs($user)->get('/')->assertForbidden();
    }
}
