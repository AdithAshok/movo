<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invoices to customers and money received from them. Both post to the ledger; cancelling reverses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 24);
            $table->tenantForeignId('party_id', 'parties');
            $table->tenantForeignId('booking_id', 'bookings')->nullable();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->bigInteger('total_minor');
            $table->text('notes')->nullable();
            $table->string('status', 12)->default('issued');      // issued | cancelled
            $table->string('cancel_reason')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'invoice_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('invoice_id', 'invoices');
            $table->unsignedSmallInteger('position');
            $table->string('kind', 8);                              // trip (fare, km, bata, halt) | charge (toll, parking, permit at actuals)
            $table->string('label');
            $table->string('detail')->nullable();
            $table->bigInteger('amount_minor');                    // negative for a discount
            $table->tenantForeignId('expense_id', 'expenses')->nullable();
            $table->timestamps();
        });

        Schema::table('expenses', function (Blueprint $table) {
            // Set while a billable expense is on an issued invoice, so it is never billed twice.
            $table->tenantForeignId('invoice_id', 'invoices')->nullable()->after('billable');
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 24);
            $table->tenantForeignId('party_id', 'parties');
            $table->tenantForeignId('booking_id', 'bookings')->nullable();
            $table->date('received_on');
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 8);                            // cash | upi | bank | card | cheque
            // Exactly one of: the money account it went into, or the driver who collected it.
            $table->tenantForeignId('account_id', 'accounts')->nullable();
            $table->tenantForeignId('collected_by_driver_id', 'drivers')->nullable();
            $table->string('reference', 100)->nullable();           // UPI / cheque number
            $table->string('notes')->nullable();
            $table->string('status', 12)->default('received');     // received | cancelled
            $table->string('cancel_reason')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'received_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'invoice_id']);
            $table->dropColumn('invoice_id');
        });
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
