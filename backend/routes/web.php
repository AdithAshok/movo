<?php

use App\Domain\Ai\Http\AiController;
use App\Domain\Billing\Http\InvoiceController;
use App\Domain\Billing\Http\ReceiptController;
use App\Domain\Bookings\Http\BookingController;
use App\Domain\Bookings\Http\QuotationController;
use App\Domain\Bookings\Http\RateCardController;
use App\Domain\Documents\Http\DocumentController;
use App\Domain\Expenses\Http\ExpenseController;
use App\Domain\Fleet\Http\VehicleController;
use App\Domain\Fleet\Http\VehiclePhotoController;
use App\Domain\Identity\Http\InvitationController;
use App\Domain\Identity\Http\RoleController;
use App\Domain\Identity\Http\TeamController;
use App\Domain\Ledger\Http\DriverAccountController;
use App\Domain\Ledger\Http\JournalController;
use App\Domain\Ledger\Http\MoneyCategoryController;
use App\Domain\Ledger\Http\MoneyController;
use App\Domain\Ledger\Http\VehicleFinanceController;
use App\Domain\Maintenance\Http\MaintenanceController;
use App\Domain\Operations\Http\DutyController;
use App\Domain\Operations\Http\MyDutyController;
use App\Domain\Parties\Http\PartnerController;
use App\Domain\Parties\Http\PartyController;
use App\Domain\People\Http\DriverController;
use App\Domain\People\Models\Driver;
use App\Domain\Reports\Http\ProfitController;
use App\Domain\Reports\Http\StatementController;
use App\Domain\Telemetry\Http\GpsHistoryController;
use App\Domain\Telemetry\Http\GpsSettingsController;
use App\Domain\Telemetry\Http\PhonePositionController;
use App\Domain\Telemetry\Http\PlaceController;
use App\Domain\Telemetry\Http\PlanController;
use App\Domain\Telemetry\Http\TripShareController;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Http\BusinessProfileController;
use App\Domain\Tenancy\Http\SetCurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Sign-in, sign-up, password reset, email verification and 2FA routes come from Laravel Fortify.

// Invitation links work signed in or not; the link token is the credential.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitations.accept');

// The MOVO Android app sends the driver's phone positions during a duty; the duty's code is the credential.
Route::post('/api/phone/positions', [PhonePositionController::class, 'store'])->middleware('throttle:120,1')->name('phone.positions');

// Live trip links for passengers: no sign-in, the link token is the credential.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/t/{token}', [TripShareController::class, 'show'])->name('track.show');
    Route::get('/t/{token}/data', [TripShareController::class, 'data'])->name('track.data');
});

Route::middleware(['auth', 'verified', 'organization'])->group(function () {
    // Office staff get the dashboard; drivers linked to a driver record go straight to their duties.
    Route::get('/', function (Request $request) {
        if ($request->user()->can('dashboard.view')) {
            return view('dashboard');
        }
        if (Driver::where('user_id', $request->user()->id)->whereNull('archived_at')->exists()) {
            return redirect()->route('my.duties');
        }

        return view('home');
    })->name('dashboard');
    // The dashboard's figures, fetched by the dashboard when they are shown (desktop) or opened (phone).
    Route::view('dashboard/figures', 'partials.dashboard-figures')->middleware('can:dashboard.view')->name('dashboard.figures');

    // The driver's own duties (access by the linked driver record, not by permission).
    Route::get('my/duties', [MyDutyController::class, 'index'])->name('my.duties');
    Route::get('my/duties/{duty}', [MyDutyController::class, 'show'])->name('my.duties.show');
    Route::get('my/expenses', [MyDutyController::class, 'expenses'])->name('my.expenses');
    Route::post('my/expenses', [MyDutyController::class, 'looseExpense'])->name('my.expenses.store');
    Route::post('my/duties/{duty}/accept', [MyDutyController::class, 'accept'])->name('my.duties.accept');
    Route::post('my/duties/{duty}/start', [MyDutyController::class, 'start'])->name('my.duties.start');
    Route::post('my/duties/{duty}/end', [MyDutyController::class, 'end'])->name('my.duties.end');
    Route::post('my/duties/{duty}/expenses', [MyDutyController::class, 'expense'])->name('my.duties.expenses');
    Route::post('my/duties/{duty}/share', [MyDutyController::class, 'share'])->name('my.duties.share');
    Route::post('my/duties/{duty}/phone', [MyDutyController::class, 'phone'])->name('my.duties.phone');
    // Consent to share the phone's location on duty: read the notice, agree, or withdraw.
    Route::get('my/location', [MyDutyController::class, 'location'])->name('my.location');
    Route::post('my/location', [MyDutyController::class, 'consent'])->name('my.location.consent');
    Route::delete('my/location', [MyDutyController::class, 'withdraw'])->name('my.location.withdraw');
    Route::post('my/duties/{duty}/share/off', [MyDutyController::class, 'unshare'])->name('my.duties.unshare');

    Route::get('/account/security', function (CurrentOrganization $current) {
        return view('account.security', [
            'loginEvents' => auth()->user()->loginEvents()->latest('id')->limit(20)->get(),
            'timezone' => $current->get()->timezone,
        ]);
    })->name('account.security');

    Route::put('/account/notifications', function (Request $request) {
        $user = $request->user();
        $user->forceFill(['settings' => [...($user->settings ?? []), 'reminder_email' => $request->boolean('reminder_email')]])->save();

        return to_route('account.security')->with('status', 'Notification settings saved.');
    })->name('account.notifications');

    // This phone or browser wants alerts (web push). The endpoint is the browser's own address for it.
    Route::post('/push', function (Request $request) {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        DB::table('push_subscriptions')->updateOrInsert(['endpoint' => $data['endpoint']], [
            'user_id' => $request->user()->id, 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->noContent();
    })->name('push.store');

    Route::delete('/push', function (Request $request) {
        DB::table('push_subscriptions')->where('user_id', $request->user()->id)->where('endpoint', (string) $request->input('endpoint'))->delete();

        return response()->noContent();
    })->name('push.destroy');

    // Only notifications about the current organisation can be opened or cleared from here.
    Route::get('/notifications/{id}', function (string $id, Request $request, CurrentOrganization $current) {
        $notification = $request->user()->notificationsFor($current->require())->findOrFail($id);
        $notification->markAsRead();

        return redirect($notification->data['url'] ?? '/');
    })->name('notifications.open');

    Route::post('/notifications/read-all', function (Request $request, CurrentOrganization $current) {
        $request->user()->notificationsFor($current->require())->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    })->name('notifications.read-all');

    Route::post('/organizations/{organization}/switch', function (Organization $organization, Request $request) {
        $isMember = $request->user()->organizations()->wherePivot('status', 'active')->whereKey($organization->id)->exists();
        abort_unless($isMember, 404);

        $request->session()->put(SetCurrentOrganization::SESSION_KEY, $organization->id);

        return redirect()->route('dashboard');
    })->name('organizations.switch');

    // A record's change history, loaded when its History section is opened.
    Route::get('history/{type}/{id}', function (string $type, int $id) {
        $class = Relation::getMorphedModel($type);
        // Only business records: their organisation scope keeps other businesses' records out.
        abort_unless($class && in_array(BelongsToOrganization::class, class_uses_recursive($class), true), 404);
        $subject = $class::findOrFail($id);

        return Blade::render('<x-audit-trail :subject="$subject" />', ['subject' => $subject]);
    })->middleware('can:activity.view')->whereNumber('id')->name('history.show');

    Route::middleware('can:gps.view')->group(function () {
        Route::view('live-map', 'gps.index')->name('gps.index');
        Route::get('gps/report', [GpsHistoryController::class, 'report'])->name('gps.report');
        Route::get('gps/analytics', [GpsHistoryController::class, 'analytics'])->name('gps.analytics');
        Route::view('insights', 'insights.index')->name('insights.index');
        Route::post('gps/places', [PlaceController::class, 'store'])->name('places.store');
        Route::delete('gps/places/{place}', [PlaceController::class, 'destroy'])->name('places.destroy');
        Route::post('gps/places/{place}/alerts', [PlaceController::class, 'alerts'])->name('places.alerts');
        Route::get('gps/{vehicle}/history', [GpsHistoryController::class, 'show'])->name('gps.history');
        Route::get('gps/{vehicle}/history.csv', [GpsHistoryController::class, 'csv'])->name('gps.history.csv');
    });

    Route::middleware('can:maintenance.view')->group(function () {
        Route::get('maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::middleware('can:maintenance.manage')->group(function () {
            Route::get('vehicles/{vehicle}/maintenance/create', [MaintenanceController::class, 'create'])->name('maintenance.create');
            Route::post('vehicles/{vehicle}/maintenance', [MaintenanceController::class, 'store'])->name('maintenance.store');
            Route::post('maintenance/{job}/finish', [MaintenanceController::class, 'finish'])->name('maintenance.finish');
            Route::get('vehicles/{vehicle}/service-schedule', [MaintenanceController::class, 'editSchedules'])->name('maintenance.schedules');
            Route::put('vehicles/{vehicle}/service-schedule', [MaintenanceController::class, 'updateSchedules'])->name('maintenance.schedules.update');
            Route::post('vehicles/{vehicle}/service-schedule/defaults', [MaintenanceController::class, 'defaults'])->name('maintenance.defaults');
        });
    });

    Route::middleware('can:vehicles.view')->group(function () {
        Route::get('vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
        Route::middleware('can:vehicles.manage')->group(function () {
            Route::get('vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create');
            Route::post('vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
            Route::get('vehicles/{vehicle}/edit', [VehicleController::class, 'edit'])->name('vehicles.edit');
            Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
            Route::post('vehicles/{vehicle}/archive', [VehicleController::class, 'archive'])->name('vehicles.archive');
            Route::post('vehicles/{vehicle}/restore', [VehicleController::class, 'restore'])->name('vehicles.restore');
            Route::post('vehicles/{vehicle}/odometer', [VehicleController::class, 'odometer'])->name('vehicles.odometer');
            Route::post('vehicles/{vehicle}/photos', [VehiclePhotoController::class, 'store'])->name('vehicles.photos.store');
            Route::delete('vehicles/{vehicle}/photos/{photo}', [VehiclePhotoController::class, 'destroy'])->scopeBindings()->name('vehicles.photos.destroy');
        });
        Route::get('vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
        Route::get('vehicles/{vehicle}/photos/{photo}', [VehiclePhotoController::class, 'show'])->scopeBindings()->name('vehicles.photos.show');
    });

    Route::middleware('can:drivers.view')->group(function () {
        Route::get('drivers', [DriverController::class, 'index'])->name('drivers.index');
        Route::middleware('can:drivers.manage')->group(function () {
            Route::get('drivers/create', [DriverController::class, 'create'])->name('drivers.create');
            Route::post('drivers', [DriverController::class, 'store'])->name('drivers.store');
            Route::get('drivers/{driver}/edit', [DriverController::class, 'edit'])->name('drivers.edit');
            Route::put('drivers/{driver}', [DriverController::class, 'update'])->name('drivers.update');
            Route::post('drivers/{driver}/archive', [DriverController::class, 'archive'])->name('drivers.archive');
            Route::post('drivers/{driver}/restore', [DriverController::class, 'restore'])->name('drivers.restore');
        });
        // Creating a login is team management, so it also needs users.manage.
        Route::post('drivers/{driver}/invite', [DriverController::class, 'invite'])->middleware(['can:drivers.manage', 'can:users.manage'])->name('drivers.invite');
        Route::get('drivers/{driver}', [DriverController::class, 'show'])->name('drivers.show');
    });

    // Anyone in the business, drivers included, can send a trip enquiry; it waits for someone with bookings.review.
    // Registered before bookings/{booking} so "create" is not taken for a booking id.
    Route::get('bookings/create', [BookingController::class, 'create'])->name('bookings.create');
    Route::post('bookings', [BookingController::class, 'store'])->middleware('throttle:30,1')->name('bookings.store');

    Route::middleware('can:bookings.view')->group(function () {
        Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::middleware('can:bookings.review')->group(function () {
            Route::post('bookings/{booking}/approve', [BookingController::class, 'approve'])->name('bookings.approve');
            Route::post('bookings/{booking}/reject', [BookingController::class, 'reject'])->name('bookings.reject');
        });
        Route::middleware('can:bookings.manage')->group(function () {
            Route::post('bookings/{booking}/reschedule', [BookingController::class, 'reschedule'])->name('bookings.reschedule');
            Route::post('bookings/{booking}/follow-ups', [BookingController::class, 'storeFollowUp'])->name('bookings.follow-ups.store');
            Route::post('bookings/{booking}/follow-ups/{followUp}/done', [BookingController::class, 'followUpDone'])->scopeBindings()->name('bookings.follow-ups.done');
            Route::get('bookings/{booking}/edit', [BookingController::class, 'edit'])->name('bookings.edit');
            Route::put('bookings/{booking}', [BookingController::class, 'update'])->name('bookings.update');
            Route::post('bookings/{booking}/quotations/{quotation}/confirm', [BookingController::class, 'confirm'])->scopeBindings()->name('bookings.confirm');
            Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
            Route::post('bookings/{booking}/complete', [BookingController::class, 'complete'])->name('bookings.complete');
        });
        Route::get('plan', [PlanController::class, 'show'])->name('plan');
        Route::get('plan/places', [PlanController::class, 'places'])->middleware('throttle:60,1')->name('plan.places');
        Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::get('bookings/{booking}/quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->scopeBindings()->name('bookings.quotations.pdf');
    });

    Route::middleware('can:billing.view')->group(function () {
        Route::middleware('can:billing.manage')->group(function () {
            Route::get('bookings/{booking}/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
            Route::post('bookings/{booking}/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
            Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
            Route::post('receipts', [ReceiptController::class, 'store'])->name('receipts.store');
            Route::post('receipts/{receipt}/cancel', [ReceiptController::class, 'cancel'])->name('receipts.cancel');
        });
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
    });

    Route::middleware('can:ai.use')->group(function () {
        Route::get('ai', [AiController::class, 'index'])->name('ai.index');
        Route::post('ai', [AiController::class, 'store'])->middleware('throttle:10,1')->name('ai.store');
    });

    Route::middleware('can:money.view')->prefix('money')->name('money.')->group(function () {
        Route::middleware('can:money.manage')->group(function () {
            Route::put('books-start', [MoneyController::class, 'booksStart'])->name('books-start');
            Route::put('books-closed', [MoneyController::class, 'close'])->name('books-closed');
            Route::post('accounts', [MoneyController::class, 'storeAccount'])->name('accounts.store');
            Route::post('accounts/{account}/opening', [MoneyController::class, 'opening'])->name('accounts.opening');
            Route::post('transfers', [MoneyController::class, 'transfer'])->name('transfers.store');
            Route::post('owner', [JournalController::class, 'owner'])->name('owner.store');
            Route::get('journal', [JournalController::class, 'create'])->name('journal.create');
            Route::post('journal', [JournalController::class, 'store'])->name('journal.store');
            Route::post('ledger-accounts', [JournalController::class, 'storeAccount'])->name('ledger-accounts.store');
            Route::post('entries/{entry}/reverse', [JournalController::class, 'reverse'])->name('entries.reverse');
            Route::post('vehicles/{vehicle}/books', [VehicleFinanceController::class, 'store'])->name('vehicles.books');
            Route::post('vehicles/{vehicle}/emi', [VehicleFinanceController::class, 'emi'])->name('vehicles.emi');
            Route::post('vehicles/{vehicle}/depreciation', [VehicleFinanceController::class, 'depreciate'])->name('vehicles.depreciation');
            Route::post('drivers/{driver}/move', [DriverAccountController::class, 'move'])->name('drivers.move');
            Route::post('drivers/{driver}/entries/{entry}/undo', [DriverAccountController::class, 'undo'])->name('drivers.undo');
            Route::post('categories', [MoneyCategoryController::class, 'store'])->name('categories.store');
            Route::put('categories/{moneyCategory}', [MoneyCategoryController::class, 'update'])->name('categories.update');
            Route::get('income/create', [MoneyCategoryController::class, 'createIncome'])->name('incomes.create');
            Route::post('income', [MoneyCategoryController::class, 'storeIncome'])->name('incomes.store');
            Route::post('income/{income}/void', [MoneyCategoryController::class, 'voidIncome'])->name('incomes.void');
        });
        Route::get('categories', [MoneyCategoryController::class, 'index'])->name('categories');
        Route::get('by-category', [MoneyCategoryController::class, 'report'])->name('by-category');
        Route::get('income', [MoneyCategoryController::class, 'incomes'])->name('incomes');
        Route::get('income/{income}/receipt', [MoneyCategoryController::class, 'incomeReceipt'])->name('incomes.receipt');
        Route::get('accounts', [MoneyController::class, 'accounts'])->name('accounts');
        Route::get('accounts/{account}', [MoneyController::class, 'account'])->name('accounts.show');
        Route::get('trial-balance', [MoneyController::class, 'trialBalance'])->name('trial-balance');
        Route::get('entries/{entry}', [MoneyController::class, 'entry'])->name('entries.show');
        Route::get('drivers', [DriverAccountController::class, 'index'])->name('drivers');
        Route::get('profit', ProfitController::class)->name('profit');
        Route::get('profit-and-loss', [StatementController::class, 'profitAndLoss'])->name('pnl');
        Route::get('balance-sheet', [StatementController::class, 'balanceSheet'])->name('balance-sheet');
        Route::get('receivables', [StatementController::class, 'ageing'])->name('receivables');
        Route::get('day-book', [StatementController::class, 'dayBook'])->name('day-book');
        Route::get('customers/{party}', [StatementController::class, 'customer'])->name('statement');
        Route::get('drivers/{driver}', [DriverAccountController::class, 'show'])->name('drivers.show');
    });

    Route::middleware('can:expenses.view')->group(function () {
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::middleware('can:expenses.manage')->group(function () {
            Route::get('expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
            Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        });
        Route::middleware('can:expenses.approve')->group(function () {
            Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
            Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('expenses.reject');
            Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        });
        Route::get('expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
        Route::get('expenses/{expense}/receipt/{file?}', [ExpenseController::class, 'receipt'])->whereNumber('file')->name('expenses.receipt');
    });

    Route::middleware('can:duties.view')->group(function () {
        Route::get('calendar', [DutyController::class, 'calendar'])->name('calendar');
        Route::get('trips', [DutyController::class, 'index'])->name('trips.index');
        Route::middleware('can:duties.manage')->group(function () {
            Route::post('bookings/{booking}/duties', [DutyController::class, 'store'])->name('duties.store');
            Route::post('duties/{duty}/start', [DutyController::class, 'start'])->name('duties.start');
            Route::post('duties/{duty}/end', [DutyController::class, 'end'])->name('duties.end');
            Route::post('duties/{duty}/cancel', [DutyController::class, 'cancel'])->name('duties.cancel');
            Route::post('duties/{duty}/pay', [DutyController::class, 'updatePay'])->name('duties.pay');
            Route::post('duties/{duty}/correct', [DutyController::class, 'correct'])->name('duties.correct');
        });
        Route::delete('duties/{duty}', [DutyController::class, 'destroy'])->middleware('can:duties.delete')->name('duties.destroy');
        Route::middleware('can:gps.share')->group(function () {
            Route::post('duties/{duty}/share', [TripShareController::class, 'store'])->name('duties.share');
            Route::post('duties/{duty}/share/off', [TripShareController::class, 'destroy'])->name('duties.unshare');
        });
        Route::get('duties/{duty}', [DutyController::class, 'show'])->name('duties.show');
        Route::get('duties/{duty}/slip', [DutyController::class, 'slip'])->name('duties.slip');
        Route::get('duties/{duty}/readings/{reading}/photo', [DutyController::class, 'photo'])->name('duties.photo');
    });

    Route::middleware('can:parties.view')->group(function () {
        Route::get('parties', [PartyController::class, 'index'])->name('parties.index');
        Route::middleware('can:parties.manage')->group(function () {
            Route::get('parties/create', [PartyController::class, 'create'])->name('parties.create');
            Route::post('parties', [PartyController::class, 'store'])->name('parties.store');
            Route::get('parties/{party}/edit', [PartyController::class, 'edit'])->name('parties.edit');
            Route::put('parties/{party}', [PartyController::class, 'update'])->name('parties.update');
            Route::post('parties/{party}/archive', [PartyController::class, 'archive'])->name('parties.archive');
            Route::post('parties/{party}/restore', [PartyController::class, 'restore'])->name('parties.restore');
        });
        Route::get('parties/{party}', [PartyController::class, 'show'])->name('parties.show');

        // Hotels and restaurants we have contacts or tie-ups with.
        Route::get('partners', [PartnerController::class, 'index'])->name('partners.index');
        Route::middleware('can:parties.manage')->group(function () {
            Route::get('partners/categories', [PartnerController::class, 'categories'])->name('partners.categories');
            Route::post('partners/categories', [PartnerController::class, 'storeCategory'])->name('partners.categories.store');
            Route::put('partners/categories/{category}', [PartnerController::class, 'updateCategory'])->name('partners.categories.update');
            Route::get('partners/create', [PartnerController::class, 'create'])->name('partners.create');
            Route::post('partners', [PartnerController::class, 'store'])->name('partners.store');
            Route::get('partners/{partner}/edit', [PartnerController::class, 'edit'])->name('partners.edit');
            Route::put('partners/{partner}', [PartnerController::class, 'update'])->name('partners.update');
            Route::post('partners/{partner}/archive', [PartnerController::class, 'archive'])->name('partners.archive');
        });
    });

    Route::middleware('can:documents.view')->group(function () {
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::middleware('can:documents.manage')->group(function () {
            Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
            Route::put('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
            Route::post('documents/{document}/versions', [DocumentController::class, 'upload'])->name('documents.upload');
            Route::post('documents/{document}/verify', [DocumentController::class, 'verify'])->name('documents.verify');
            Route::post('documents/{document}/unverify', [DocumentController::class, 'unverify'])->name('documents.unverify');
            Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
        });
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::get('documents/{document}/versions/{version}', [DocumentController::class, 'file'])->scopeBindings()->name('documents.file');
    });

    // The business logo, for report headers; any member of the business may see it.
    Route::get('business/logo', [BusinessProfileController::class, 'logo'])->name('business.logo');

    Route::prefix('settings')->middleware('can:settings.manage')->group(function () {
        Route::get('business', [BusinessProfileController::class, 'edit'])->name('settings.business');
        Route::put('business', [BusinessProfileController::class, 'update'])->name('settings.business.update');
        Route::post('business/logo', [BusinessProfileController::class, 'uploadLogo'])->name('settings.business.logo');
        Route::delete('business/logo', [BusinessProfileController::class, 'removeLogo'])->name('settings.business.logo.remove');
        Route::get('rate-cards', [RateCardController::class, 'index'])->name('rate-cards.index');
        Route::get('rate-cards/create', [RateCardController::class, 'create'])->name('rate-cards.create');
        Route::post('rate-cards', [RateCardController::class, 'store'])->name('rate-cards.store');
        Route::get('rate-cards/{rateCard}/edit', [RateCardController::class, 'edit'])->name('rate-cards.edit');
        Route::put('rate-cards/{rateCard}', [RateCardController::class, 'update'])->name('rate-cards.update');
        Route::get('gps', [GpsSettingsController::class, 'index'])->name('gps.settings');
        Route::put('gps', [GpsSettingsController::class, 'limits'])->name('gps.settings.limits');
        Route::get('gps/{vehicle}', [GpsSettingsController::class, 'edit'])->name('gps.settings.edit');
        Route::put('gps/{vehicle}', [GpsSettingsController::class, 'update'])->name('gps.settings.update');
        Route::delete('gps/{vehicle}', [GpsSettingsController::class, 'destroy'])->name('gps.settings.destroy');
    });

    Route::prefix('settings')->group(function () {
        Route::view('activity', 'settings.activity')->middleware('can:activity.view')->name('activity.index');

        Route::get('team', [TeamController::class, 'index'])->middleware('can:users.view')->name('team.index');

        Route::middleware('can:users.manage')->group(function () {
            Route::post('team/invitations', [TeamController::class, 'invite'])->name('team.invite');
            Route::post('team/invitations/{invitation}/renew', [TeamController::class, 'renewInvitation'])->name('team.invitations.renew');
            Route::delete('team/invitations/{invitation}', [TeamController::class, 'revokeInvitation'])->name('team.invitations.revoke');
            Route::get('team/{member}', [TeamController::class, 'edit'])->name('team.edit');
            Route::put('team/{member}', [TeamController::class, 'update'])->name('team.update');
            Route::post('team/{member}/deactivate', [TeamController::class, 'deactivate'])->name('team.deactivate');
            Route::post('team/{member}/reactivate', [TeamController::class, 'reactivate'])->name('team.reactivate');
        });

        Route::middleware('can:roles.manage')->group(function () {
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::get('roles/{role}', [RoleController::class, 'edit'])->name('roles.edit');
            Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });
    });
});

// Design reference for development and staging only; never in production.
if (app()->environment('local', 'staging', 'testing')) {
    Route::view('/styleguide', 'styleguide')->name('styleguide');
}
