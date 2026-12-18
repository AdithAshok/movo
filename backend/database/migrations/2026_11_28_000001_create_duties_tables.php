<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One vehicle + one driver for one stretch of time. A booking can have several duties
        // (more vehicles, or a change of vehicle or driver during the trip).
        Schema::create('duties', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 32);
            $table->tenantForeignId('booking_id', 'bookings')->nullable();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->tenantForeignId('driver_id', 'drivers');
            $table->string('status', 16)->default('assigned');      // DutyStatus
            $table->dateTime('planned_start_at');
            $table->dateTime('planned_end_at');
            $table->dateTime('actual_start_at')->nullable();
            $table->dateTime('actual_end_at')->nullable();
            $table->unsignedBigInteger('start_reading_id')->nullable();
            $table->unsignedBigInteger('end_reading_id')->nullable();
            $table->string('customer_ack_name')->nullable();         // who signed the duty slip
            $table->text('notes')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'vehicle_id', 'planned_start_at']);
            $table->index(['organization_id', 'driver_id', 'planned_start_at']);
        });

        // Every odometer reading, with where it came from. Billing km comes from these.
        Schema::create('odometer_readings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->tenantForeignId('duty_id', 'duties')->nullable();
            $table->unsignedInteger('reading_km');
            $table->dateTime('read_at');
            $table->string('source', 16);                            // duty_start | duty_end | manual
            $table->string('photo_path')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'vehicle_id', 'read_at']);
        });

        Schema::table('duties', function (Blueprint $table) {
            $table->foreign('start_reading_id')->references('id')->on('odometer_readings')->nullOnDelete();
            $table->foreign('end_reading_id')->references('id')->on('odometer_readings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('duties', function (Blueprint $table) {
            $table->dropForeign(['start_reading_id']);
            $table->dropForeign(['end_reading_id']);
        });
        Schema::dropIfExists('odometer_readings');
        Schema::dropIfExists('duties');
    }
};
