<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Income and expense categories each business keeps (MoneyCategory: the built-in expense kinds, a few income
// kinds, and its own), each posting to a line in the books; and income recorded by hand (commission, hire to
// another operator, a cash trip with no invoice). expenses.category keeps the category's key: the built-in
// keys are the old ones, so existing expenses need no change. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_categories', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('type', 8);                          // income | expense
            $table->string('key', 40);                          // what expenses.category / incomes.category hold
            $table->string('name', 100);
            $table->tenantForeignId('account_id', 'accounts');  // the line in the books it posts to
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'type', 'key']);
        });

        Schema::create('incomes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('category', 40);
            $table->unsignedBigInteger('amount_minor');
            $table->date('received_on');                        // organisation-local
            $table->tenantForeignId('account_id', 'accounts');  // the cash, bank or UPI account it came into
            $table->tenantForeignId('vehicle_id', 'vehicles')->nullable();
            $table->tenantForeignId('duty_id', 'duties')->nullable();
            $table->tenantForeignId('party_id', 'parties')->nullable();   // who paid, when it is a customer or partner
            $table->string('description')->nullable();
            $table->string('receipt_path')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();         // removed: its entry is reversed, the record kept
            $table->timestamps();
            $table->index(['organization_id', 'received_on']);
        });

        Schema::table('expenses', fn (Blueprint $table) => $table->string('category', 40)->change());
    }

    public function down(): void
    {
        Schema::dropIfExists('incomes');
        Schema::dropIfExists('money_categories');
    }
};
