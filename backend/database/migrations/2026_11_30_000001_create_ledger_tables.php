<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Double-entry ledger core. Every money event becomes one journal entry whose lines balance;
 * every report reads journal_lines. Entries are never edited or deleted: a correction is a reversal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('code', 10);
            $table->string('name');
            $table->string('type', 10);                      // asset | liability | equity | income | expense
            $table->string('system_key', 32)->nullable();    // accounts MOVO posts to by itself
            $table->string('money_kind', 8)->nullable();     // cash | bank | wallet: a money account
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
            $table->unique(['organization_id', 'system_key']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 24);
            $table->date('entry_date');                       // organisation-local
            $table->string('narration');
            $table->string('source_type', 32)->nullable();    // what caused it: expense, account, transfer...
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('idempotency_key', 64);            // posting the same event twice returns the first entry
            $table->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->unique(['organization_id', 'number']);
            $table->unique(['organization_id', 'reversal_of_id']);   // an entry is reversed at most once
            $table->index(['organization_id', 'source_type', 'source_id']);
            $table->index(['organization_id', 'entry_date']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('journal_entry_id', 'journal_entries');
            $table->tenantForeignId('account_id', 'accounts');
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            // Dimensions as real columns, so vehicle / duty / customer / driver reports are one GROUP BY.
            $table->tenantForeignId('vehicle_id', 'vehicles')->nullable();
            $table->tenantForeignId('duty_id', 'duties')->nullable();
            $table->tenantForeignId('booking_id', 'bookings')->nullable();
            $table->tenantForeignId('party_id', 'parties')->nullable();
            $table->tenantForeignId('driver_id', 'drivers')->nullable();
            $table->string('memo')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['organization_id', 'account_id']);
        });
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_one_side CHECK ((debit_minor > 0 AND credit_minor = 0) OR (credit_minor > 0 AND debit_minor = 0))');

        Schema::table('expenses', function (Blueprint $table) {
            $table->tenantForeignId('paid_from_account_id', 'accounts')->nullable()->after('paid_by');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'paid_from_account_id']);
            $table->dropColumn('paid_from_account_id');
        });
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
