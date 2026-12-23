<?php

namespace Database\Seeders;

use App\Domain\Billing\Billing;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Bookings\Models\RateCard;
use App\Domain\Expenses\Expenses;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Roles;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Maintenance\Maintenance;
use App\Domain\Maintenance\Models\ServiceSchedule;
use App\Domain\Operations\Duties;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Partner;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Organization;
use App\Support\Models\NumberSequence;
use Illuminate\Database\Seeder;

/**
 * Local development data only. All passwords: "password".
 * owner@example.com (or 98470 12345) owns two organisations, so the switcher can be tried.
 * Demo Travels also has a fleet manager (manager@example.com) and a mobile-only driver (98470 54321).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::factory()->create(['name' => 'Demo Owner', 'email' => 'owner@example.com', 'phone' => '+919847012345']);
        $manager = User::factory()->create(['name' => 'Demo Manager', 'email' => 'manager@example.com']);
        $driver = User::factory()->create(['name' => 'Demo Driver', 'email' => null, 'email_verified_at' => null, 'phone' => '+919847054321']);

        foreach (['Demo Travels', 'Second Demo Tours'] as $name) {
            $organization = Organization::factory()->create(['name' => $name])->refresh();   // refresh: DB defaults such as the timezone
            Roles::setUpOrganization($organization);

            $members = $name === 'Demo Travels'
                ? [[$owner, 'Owner'], [$manager, 'Fleet Manager'], [$driver, 'Driver']]
                : [[$owner, 'Owner']];

            app(CurrentOrganization::class)->runAs($organization, function () use ($organization, $members, $driver, $owner) {
                Branch::factory()->create(['name' => 'Head office', 'is_head_office' => true]);
                foreach ($members as [$user, $role]) {
                    $organization->users()->attach($user, ['status' => 'active', 'joined_at' => now()]);
                    $user->assignRole($role);
                }
                if ($organization->name === 'Demo Travels') {
                    Vehicle::factory()->create(['registration_no' => 'KL07CD4521', 'color' => 'White', 'is_ac' => true,
                        'purchase_date' => '2023-03-15', 'purchase_price_minor' => 1_545_000_00]);
                    Driver::factory()->create(['name' => 'Demo Driver', 'phone' => '+919847054321', 'licence_expiry' => now()->addDays(20)->toDateString(),
                        'pay_type' => 'monthly', 'pay_rate_minor' => 18_000_00, 'daily_allowance_minor' => 500_00])
                        ->forceFill(['user_id' => $driver->id])->save();
                    Driver::factory()->create(['name' => 'Relief Driver', 'licence_expiry' => now()->subDays(5)->toDateString()]);
                    $organization->update(['address' => "MG Road\nKochi 682016", 'phone' => '+919847000000', 'email' => 'hello@demo-travels.example']);
                    RateCard::factory()->create(['name' => 'Winger standard', 'vehicle_category' => 'van']);
                    $ravi = Party::factory()->create(['name' => 'Ravi Menon', 'phone' => '+919847011111']);
                    $booking = Booking::factory()->create(['party_id' => $ravi->id, 'number' => 'BK/2026-27/0001', 'pickup_location' => 'Kochi Airport',
                        'drop_location' => 'Kochi Airport', 'vehicle_category' => 'van']);
                    foreach (['Munnar', 'Thekkady', 'Alleppey'] as $i => $place) {
                        $booking->stops()->create(['position' => $i + 1, 'place' => $place]);
                    }
                    // Confirmed at a quote and assigned, so the calendar has something to show.
                    $quote = Quotation::factory()->create(['booking_id' => $booking->id]);
                    $booking->forceFill(['status' => 'confirmed', 'accepted_quotation_id' => $quote->id])->save();
                    Duty::factory()->create([
                        'number' => 'DS/2026-27/0001', 'booking_id' => $booking->id, 'driver_pay_minor' => 1_500_00,
                        'vehicle_id' => Vehicle::where('registration_no', 'KL07CD4521')->value('id'),
                        'driver_id' => Driver::where('name', 'Demo Driver')->value('id'),
                        'planned_start_at' => $booking->pickup_at, 'planned_end_at' => $booking->return_at,
                    ]);
                    Booking::factory()->create(['party_id' => $ravi->id, 'number' => 'BK/2026-27/0002', 'status' => 'confirmed',
                        'pickup_at' => now('Asia/Kolkata')->addDays(5)->setTime(7, 0)->utc(), 'return_at' => now('Asia/Kolkata')->addDays(5)->setTime(21, 0)->utc()]);
                    NumberSequence::create(['series' => 'BK:2026-27'])->forceFill(['next_number' => 3])->save();
                    NumberSequence::create(['series' => 'DS:2026-27'])->forceFill(['next_number' => 2])->save();
                    // One expense waiting for approval, one already approved.
                    $wingerId = Vehicle::where('registration_no', 'KL07CD4521')->value('id');
                    // Default service schedule; the last service was almost a year ago, so it shows as due soon.
                    Maintenance::setUpDefaults(Vehicle::findOrFail($wingerId));
                    ServiceSchedule::where('vehicle_id', $wingerId)->where('label', 'Service')
                        ->update(['last_done_on' => now('Asia/Kolkata')->subMonths(11)->toDateString(), 'last_done_km' => 34_000]);
                    Expense::factory()->create(['vehicle_id' => $wingerId, 'category' => 'repair', 'amount_minor' => 45000, 'billable' => false,
                        'paid_by' => 'driver', 'description' => 'Puncture repair, front left', 'driver_id' => Driver::where('name', 'Demo Driver')->value('id')]);
                    // Books from 1 April with cash, bank and FASTag opening balances; then an approved, posted fuel bill.
                    $organization->update(['settings' => [...($organization->settings ?? []), 'books_start_on' => '2026-04-01']]);
                    $accounts = [];
                    foreach ([['1000', 'Cash in hand', 'cash', 15_000_00], ['1001', 'SBI current account', 'bank', 2_40_000_00], ['1002', 'FASTag', 'wallet', 1_200_00]] as [$code, $name, $kind, $opening]) {
                        $accounts[$kind] = Account::create(['code' => $code, 'name' => $name, 'type' => 'asset', 'money_kind' => $kind]);
                        Ledger::post("opening:{$accounts[$kind]->id}:1", '2026-04-01', "Opening balance: {$name}", [
                            ['account' => $accounts[$kind], 'debit' => $opening], ['account' => 'opening_balance', 'credit' => $opening],
                        ], $accounts[$kind], $owner);
                    }
                    Billing::receive(['party_id' => $ravi->id, 'booking_id' => $booking->id, 'received_on' => now('Asia/Kolkata')->subDays(3)->toDateString(),
                        'amount_minor' => 3_000_00, 'method' => 'upi', 'account_id' => $accounts['bank']->id, 'collected_by_driver_id' => null,
                        'reference' => 'UPI 4410', 'notes' => 'Advance'], $owner);
                    Expenses::record(['spent_on' => now('Asia/Kolkata')->subDays(2)->toDateString(), 'category' => 'fuel', 'amount' => '4200', 'litres' => 45,
                        'paid_by' => 'office', 'paid_from_account_id' => $accounts['bank']->id, 'vehicle_id' => $wingerId], null, $owner, approve: true);
                    // Yesterday's finished trip: 352 km, a toll the driver paid, cash he collected, a parking bill sent after the trip.
                    $demoDriver = Driver::where('name', 'Demo Driver')->firstOrFail();
                    $done = Booking::factory()->create(['party_id' => $ravi->id, 'number' => 'BK/2026-27/0003', 'status' => 'confirmed',
                        'pickup_location' => 'Kochi', 'drop_location' => 'Kochi', 'pickup_at' => now('Asia/Kolkata')->subDays(2)->setTime(6, 0)->utc(),
                        'return_at' => now('Asia/Kolkata')->subDay()->setTime(20, 0)->utc()]);
                    $done->stops()->create(['position' => 1, 'place' => 'Munnar']);
                    $trip = Duty::factory()->create(['number' => 'DS/2026-27/0002', 'booking_id' => $done->id, 'driver_pay_minor' => 1_500_00,
                        'vehicle_id' => $wingerId, 'driver_id' => $demoDriver->id, 'planned_start_at' => $done->pickup_at, 'planned_end_at' => $done->return_at]);
                    Duties::start($trip, 48_000, now('Asia/Kolkata')->subDays(2)->setTime(6, 5)->utc(), null, $owner);
                    Duties::end($trip->fresh(), 48_352, now('Asia/Kolkata')->subDay()->setTime(19, 30)->utc(), null, 'Ravi Menon', $owner);
                    Expenses::record(['spent_on' => now('Asia/Kolkata')->subDays(2)->toDateString(), 'category' => 'toll', 'amount' => '180', 'paid_by' => 'driver',
                        'vehicle_id' => $wingerId, 'duty_id' => $trip->id, 'driver_id' => $demoDriver->id, 'description' => 'Walayar'], null, $owner, approve: true);
                    Expenses::record(['spent_on' => now('Asia/Kolkata')->subDay()->toDateString(), 'category' => 'parking', 'amount' => '60', 'paid_by' => 'driver',
                        'vehicle_id' => $wingerId, 'duty_id' => $trip->id, 'driver_id' => $demoDriver->id, 'description' => 'Munnar top station'], null, $driver);
                    Billing::receive(['party_id' => $ravi->id, 'booking_id' => $done->id, 'received_on' => now('Asia/Kolkata')->subDay()->toDateString(),
                        'amount_minor' => 2_000_00, 'method' => 'cash', 'account_id' => null, 'collected_by_driver_id' => $demoDriver->id, 'reference' => null, 'notes' => null], $owner);
                    NumberSequence::where('series', 'BK:2026-27')->update(['next_number' => 4]);
                    NumberSequence::where('series', 'DS:2026-27')->update(['next_number' => 3]);
                    Partner::create(['type' => 'resort', 'name' => 'Tea County Resort', 'place' => 'Munnar', 'contact_person' => 'Biju', 'phone' => '+919847033333',
                        'has_tie_up' => true, 'tie_up' => "Deluxe room ₹2,800 with breakfast\nDriver room free · 10% commission"]);
                    Partner::create(['type' => 'restaurant', 'name' => 'Saravana Bhavan', 'place' => 'Munnar', 'phone' => '+919847044444', 'tie_up' => 'Group lunch ₹220 a head']);
                    Party::factory()->create(['kind' => 'company', 'name' => 'Sree Travels', 'contact_person' => 'Sreekumar',
                        'phone' => '+919847022222', 'is_customer' => false, 'is_supplier' => true]);
                }
            });
        }
    }
}
