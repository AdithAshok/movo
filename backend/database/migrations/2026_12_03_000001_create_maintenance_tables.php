<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Service schedules (what is due when) and maintenance jobs (what was done, where, for how much). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_schedules', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->string('label', 60);                              // Service, Tyres, Battery, AC service...
            $table->unsignedInteger('every_km')->nullable();          // due every this many km, and/or
            $table->unsignedTinyInteger('every_months')->nullable();  // every this many months, whichever first
            $table->date('last_done_on')->nullable();
            $table->unsignedInteger('last_done_km')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('reminded_key', 60)->nullable();           // last reminder sent, so each stage is sent once
            $table->timestamps();
            $table->unique(['organization_id', 'vehicle_id', 'label']);
        });

        Schema::create('maintenance_jobs', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->date('started_on');
            $table->date('finished_on')->nullable();                  // null while the vehicle is in the garage
            $table->unsignedInteger('odometer_km')->nullable();
            $table->string('garage')->nullable();
            $table->text('description')->nullable();
            $table->json('done_items');                               // labels of the schedule items done
            $table->tenantForeignId('expense_id', 'expenses')->nullable();   // the bill, booked as a repair expense
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'vehicle_id', 'started_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_jobs');
        Schema::dropIfExists('service_schedules');
    }
};
