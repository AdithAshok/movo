<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('branch_id', 'branches')->nullable();
            $table->string('registration_no', 16);              // normalised: KL07AB1234 (App\Domain\Fleet\RegistrationNumber)
            $table->string('make', 64);
            $table->string('model', 64);
            $table->string('variant', 64)->nullable();
            $table->unsignedSmallInteger('manufacture_year')->nullable();
            $table->string('category', 32);                     // VehicleCategory
            $table->unsignedTinyInteger('seating_capacity');    // passengers, driver not counted
            $table->string('fuel_type', 16);                    // FuelType
            $table->boolean('is_ac')->default(true);
            $table->string('color', 32)->nullable();
            $table->string('ownership_type', 16)->default('owned');  // Ownership
            $table->string('chassis_no', 32)->nullable();
            $table->string('engine_no', 32)->nullable();
            $table->date('purchase_date')->nullable();
            $table->bigInteger('purchase_price_minor')->nullable();   // paise
            $table->string('lifecycle_status', 16)->default('active'); // Lifecycle
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'registration_no']);
            $table->index(['organization_id', 'archived_at']);
        });

        Schema::create('vehicle_photos', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->string('path');                              // private disk
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_photos');
        Schema::dropIfExists('vehicles');
    }
};
