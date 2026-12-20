<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The driver's phone GPS during a duty (M2). Kept apart from the vehicle tracker's positions so the two can be
// compared (M3). Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_positions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('duty_id', 'duties');
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->dateTime('fixed_at');                       // when the phone took the fix (UTC)
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->unsignedSmallInteger('accuracy_m');        // the phone's own estimate: 68% within this many metres
            $table->unsignedSmallInteger('speed_kmh')->nullable();
            $table->unsignedSmallInteger('heading')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['organization_id', 'duty_id', 'fixed_at']);
            $table->index(['organization_id', 'vehicle_id', 'fixed_at']);
        });

        Schema::table('duties', function (Blueprint $table) {
            $table->string('phone_token_hash', 64)->nullable()->unique();   // sha256 of the code the phone sends with positions
        });

        // Consent to share the phone's location on duty: which notice and when. Withdrawing clears both;
        // the change history keeps the record.
        Schema::table('drivers', function (Blueprint $table) {
            $table->string('location_notice', 16)->nullable();
            $table->timestamp('location_consent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_positions');
        Schema::table('duties', fn (Blueprint $table) => $table->dropColumn('phone_token_hash'));
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn(['location_notice', 'location_consent_at']));
    }
};
