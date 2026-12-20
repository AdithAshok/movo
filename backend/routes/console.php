<?php

use App\Domain\Documents\Reminders;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Actions\CreateNewUser;
use App\Domain\Identity\Roles;
use App\Domain\Maintenance\Maintenance;
use App\Domain\Telemetry\Gps;
use App\Domain\Telemetry\Models\GpsDay;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\PhonePosition;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Telemetry\Track;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Run on every deploy, after migrate.
Artisan::command('movo:sync-permissions', function () {
    $new = Roles::sync();
    $this->info($new ? 'Created and granted: '.implode(', ', $new) : 'Permissions are up to date.');
})->purpose('Create new catalogue permissions and grant them to matching template roles');

// Hourly; each organisation is handled from 08:00 its local time. Safe to run any number of times.
Artisan::command('movo:send-reminders {--date= : Act as if today were YYYY-MM-DD (ignores the 08:00 start)}', function () {
    $date = $this->option('date');
    if ($date !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
        $this->error('Use --date=YYYY-MM-DD');

        return 1;
    }

    $current = app(CurrentOrganization::class);
    $sent = 0;
    Organization::where('status', 'active')->orderBy('id')->each(function (Organization $organization) use ($current, $date, &$sent) {
        $now = CarbonImmutable::now($organization->timezone);
        if ($date === null && $now->hour < 8) {
            return;
        }
        $today = $date !== null ? CarbonImmutable::parse($date, $organization->timezone) : $now->startOfDay();

        $sent += $current->runAs($organization, fn () => Reminders::send($organization, $today) + Maintenance::sendReminders($organization, $today));
    });

    $this->info("Reminder items sent: {$sent}");

    return 0;
})->purpose('Send document expiry, missing-document and service due reminders');

Schedule::command('movo:send-reminders')->hourly()->withoutOverlapping();

// Every minute: the latest position of every tracked vehicle, and "moving with no duty" alerts.
Artisan::command('movo:poll-gps', function () {
    $current = app(CurrentOrganization::class);
    $saved = 0;
    $organizationIds = GpsTracker::withoutGlobalScope('organization')->where('is_active', true)->distinct()->pluck('organization_id');
    Organization::whereIn('id', $organizationIds)->where('status', 'active')->each(function (Organization $organization) use ($current, &$saved) {
        $saved += $current->runAs($organization, fn () => Gps::poll());
    });
    $this->info("New positions: {$saved}");
})->purpose('Read the latest position of every vehicle with a GPS tracker');

Schedule::command('movo:poll-gps')->everyMinute()->withoutOverlapping();

// Nightly: positions older than gps.retention_days are deleted, after each of those days' totals is saved for the GPS report.
Artisan::command('movo:prune-gps', function () {
    $current = app(CurrentOrganization::class);
    $deleted = 0;
    $organizationIds = VehiclePosition::withoutGlobalScope('organization')->where('fixed_at', '<', now()->subDays((int) config('gps.retention_days')))
        ->distinct()->pluck('organization_id');
    Organization::whereIn('id', $organizationIds)->each(function (Organization $organization) use ($current, &$deleted) {
        $deleted += $current->runAs($organization, function () {
            $keepFrom = CarbonImmutable::parse(now()->subDays((int) config('gps.retention_days')), Track::timezone())->startOfDay();
            $old = VehiclePosition::where('fixed_at', '<', $keepFrom->utc());
            foreach ((clone $old)->groupBy('vehicle_id')->selectRaw('vehicle_id, MIN(fixed_at) AS first')->toBase()->get() as $row) {
                $day = CarbonImmutable::parse($row->first.' UTC')->timezone(Track::timezone())->startOfDay();
                for (; $day->lt($keepFrom); $day = $day->addDay()) {
                    if (VehiclePosition::where('vehicle_id', $row->vehicle_id)->whereBetween('fixed_at', [$day->utc(), $day->addDay()->utc()])->exists()) {
                        GpsDay::firstOrCreate(['vehicle_id' => $row->vehicle_id, 'date' => $day->toDateString()],
                            ['totals' => Track::day($row->vehicle_id, $day->toDateString())['totals']]);
                    }
                }
            }

            return $old->delete();
        });
    });
    // The drivers' phone positions: kept as long as the notice says (gps.retention_days), then gone.
    $deleted += PhonePosition::withoutGlobalScope('organization')->where('fixed_at', '<', now()->subDays((int) config('gps.retention_days')))->delete();
    $this->info("Old positions deleted: {$deleted}");
})->purpose('Delete GPS positions past the retention period, keeping their day totals');

Schedule::command('movo:prune-gps')->dailyAt('02:30')->withoutOverlapping();

// Platform admin (P6): new businesses are made here, not by public sign-up.
Artisan::command('movo:create-organization {name : Business name} {email : Owner email} {owner : Owner name} {--state=32 : GST state code (32 is Kerala)} {--phone= : Owner mobile}', function () {
    try {
        $user = app(CreateNewUser::class)->create([
            'name' => $this->argument('owner'), 'email' => $this->argument('email'), 'phone' => $this->option('phone'),
            'organization_name' => $this->argument('name'), 'state_code' => (string) $this->option('state'),
            'password' => $password = Str::password(24), 'password_confirmation' => $password,
        ]);
    } catch (ValidationException $e) {
        foreach ($e->errors() as $messages) {
            $this->error($messages[0]);
        }

        return 1;
    }
    $user->forceFill(['email_verified_at' => now()])->save();   // the platform admin vouches for the address
    $link = url(route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email], false));
    $this->info("Created \"{$this->argument('name')}\" with owner {$user->email}.");
    $this->line('Send the owner this link to set their password (it expires in '.config('auth.passwords.users.expire').' minutes):');
    $this->line($link);

    return 0;
})->purpose('Create a business and its owner; prints a set-your-password link');

Artisan::command('movo:organizations', function () {
    $this->table(['ID', 'Business', 'Status', 'Members', 'Vehicles', 'Created'], Organization::withCount(['users'])->orderBy('id')->get()
        ->map(fn (Organization $o) => [$o->id, $o->name, $o->status, $o->users_count,
            Vehicle::withoutGlobalScope('organization')->where('organization_id', $o->id)->count(), $o->created_at?->toDateString()])->all());
})->purpose('List every business on this server');

Artisan::command('movo:suspend-organization {id} {--undo : Make it active again}', function () {
    $organization = Organization::findOrFail($this->argument('id'));
    $organization->update(['status' => $this->option('undo') ? 'active' : 'suspended']);
    $this->info("{$organization->name} is now {$organization->status}. Suspended businesses cannot sign in, get no reminders and no GPS checks.");
})->purpose('Suspend a business (or --undo)');
