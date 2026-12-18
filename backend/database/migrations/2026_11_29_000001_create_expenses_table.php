<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->date('spent_on');                                   // organisation-local date
            $table->string('category', 24);
            $table->unsignedBigInteger('amount_minor');
            $table->decimal('litres', 8, 2)->nullable();                // fuel only, for mileage later
            $table->string('paid_by', 8);                               // driver (to be settled) | office
            $table->boolean('billable')->default(false);                // charged to the customer at actuals
            $table->tenantForeignId('vehicle_id', 'vehicles')->nullable();
            $table->tenantForeignId('duty_id', 'duties')->nullable();
            $table->tenantForeignId('driver_id', 'drivers')->nullable();
            $table->string('description')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_mime', 32)->nullable();
            $table->string('status', 12)->default('submitted');
            $table->string('reject_reason')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
