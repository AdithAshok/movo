<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// An "outside driver": another tour operator's driver on a trip with our vehicle. Set = not one of ours
// (no app, no pay, no licence checks, not in the driver list).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->string('operator_name')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn('operator_name');
        });
    }
};
