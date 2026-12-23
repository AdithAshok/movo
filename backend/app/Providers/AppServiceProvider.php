<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\Receipt;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Bookings\Models\RateCard;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentVersion;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePhoto;
use App\Domain\Identity\Listeners\RecordLoginEvent;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Push;
use App\Domain\Identity\Roles;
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
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // MOVO AI's Claude client; the key comes from config so it survives config:cache. Tests swap in a fake transport.
        $this->app->bind(AnthropicClient::class, fn () => new AnthropicClient(apiKey: (string) config('services.anthropic.key'), requestOptions: ['maxRetries' => 2, 'timeout' => 120]));
    }

    public function boot(): void
    {
        // `artisan serve` strips most env vars from the PHP server it starts; keep the workspace ini (CA bundle, upload limits).
        ServeCommand::$passthroughVariables[] = 'PHP_INI_SCAN_DIR';

        // Alpine (bundled with Livewire) on every page, also those without a Livewire component (the driver's duty forms).
        Livewire::forceAssetInjection();

        // Catch N+1 queries during development; never throw in production.
        Model::preventLazyLoading(! $this->app->isProduction());

        // The breached-password check calls the HIBP API, so it runs only in production.
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->uncompromised()
            : Password::min(10));

        Event::listen([Login::class, Failed::class, Logout::class, Lockout::class], RecordLoginEvent::class);

        // Every bell notification also goes to the person's phones, after the response so nobody waits for it.
        Event::listen(function (NotificationSent $event) {
            if ($event->channel === 'database' && $event->notifiable instanceof User) {
                defer(fn () => Push::send($event->notifiable, $event->response));
            }
        });

        // Short, stable names in polymorphic columns (audit_logs.subject_type, spatie model_type) instead of class names.
        Relation::morphMap([
            'organization' => Organization::class,
            'branch' => Branch::class,
            'user' => User::class,
            'role' => Role::class,
            'invitation' => Invitation::class,
            'vehicle' => Vehicle::class,
            'vehicle_photo' => VehiclePhoto::class,
            'driver' => Driver::class,
            'document' => Document::class,
            'document_version' => DocumentVersion::class,
            'party' => Party::class,
            'booking' => Booking::class,
            'quotation' => Quotation::class,
            'rate_card' => RateCard::class,
            'duty' => Duty::class,
            'odometer_reading' => OdometerReading::class,
            'duty_inspection' => DutyInspection::class,
            'expense' => Expense::class,
            'account' => Account::class,
            'journal_entry' => JournalEntry::class,
            'journal_line' => JournalLine::class,
            'invoice' => Invoice::class,
            'invoice_line' => InvoiceLine::class,
            'receipt' => Receipt::class,
            'service_schedule' => ServiceSchedule::class,
            'maintenance_job' => MaintenanceJob::class,
            'partner' => Partner::class,
            'partner_category' => PartnerCategory::class,
            'income' => Income::class,          // Statements::byCategory joins on this name
            'money_category' => MoneyCategory::class,
        ]);

        Paginator::useBootstrapFive();

        // The Owner role of the current organisation passes every check and cannot be edited.
        Gate::before(fn (User $user) => $user->hasRole(Roles::ownerName()) ? true : null);
    }
}
