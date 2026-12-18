<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A vehicle's loan terms and depreciation rate. Amounts (cost, loan owed) live in the books, not here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('loan_lender', 100)->nullable();
            $table->decimal('loan_rate', 5, 2)->nullable();             // % a year, reducing balance
            $table->unsignedBigInteger('loan_emi_minor')->nullable();
            $table->decimal('depreciation_rate', 5, 2)->default(30);   // % a year, written-down value (IT Act rate for vehicles on hire)
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn(['loan_lender', 'loan_rate', 'loan_emi_minor', 'depreciation_rate']));
    }
};
