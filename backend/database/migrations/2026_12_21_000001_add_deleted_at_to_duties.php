<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A deleted trip is hidden, not erased: the ledger keeps its reversed driver-pay lines, which point at it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duties', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('duties', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
