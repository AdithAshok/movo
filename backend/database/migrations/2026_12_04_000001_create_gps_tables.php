<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** GPS trackers (which vendor and login each vehicle uses) and the positions polled from them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gps_trackers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->string('provider', 32);                   // a key of config('gps.providers')
            $table->text('credential');                       // the vendor login for this vehicle, encrypted
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_polled_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamp('alerted_at')->nullable();      // last "moving with no duty" alert, so it is not repeated every minute
            $table->timestamps();
            $table->unique(['organization_id', 'vehicle_id']);
        });

        Schema::create('vehicle_positions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->dateTime('fixed_at');                     // when the device took the fix (UTC)
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->unsignedSmallInteger('speed_kmh');
            $table->unsignedSmallInteger('heading')->nullable();
            $table->boolean('ignition')->nullable();
            $table->decimal('device_km', 12, 3)->nullable();  // the tracker's own distance counter
            $table->timestamp('created_at')->nullable();
            $table->unique(['organization_id', 'vehicle_id', 'fixed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_positions');
        Schema::dropIfExists('gps_trackers');
    }
};
