<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('branch_id', 'branches')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();  // app login, once invited
            $table->string('name');
            $table->string('phone', 16);                            // E.164
            $table->text('address')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 16)->nullable();
            $table->string('licence_no', 32)->nullable();           // compact, upper case
            $table->string('licence_class', 64)->nullable();        // e.g. LMV, LMV-TR, HMV
            $table->date('licence_expiry')->nullable();
            $table->date('joining_date')->nullable();
            $table->string('pay_type', 16)->nullable();             // PayType
            $table->bigInteger('pay_rate_minor')->nullable();       // paise per month / day / trip
            $table->bigInteger('daily_allowance_minor')->nullable(); // bata, paise per day
            $table->string('status', 16)->default('active');        // DriverStatus
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'phone']);
            $table->unique(['organization_id', 'licence_no']);
            $table->unique(['organization_id', 'user_id']);
            $table->index(['organization_id', 'licence_expiry']);
        });

        Schema::table('invitations', function (Blueprint $table) {
            $table->tenantForeignId('driver_id', 'drivers')->nullable()->after('branch_id');  // accepting links the driver record
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'driver_id']);
            $table->dropColumn('driver_id');
        });
        Schema::dropIfExists('drivers');
    }
};
