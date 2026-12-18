<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duties', function (Blueprint $table) {
            // Fixed pay for this trip, agreed when assigning; owed to the driver once the duty is completed.
            $table->unsignedBigInteger('driver_pay_minor')->nullable()->after('driver_id');
        });
    }

    public function down(): void
    {
        Schema::table('duties', function (Blueprint $table) {
            $table->dropColumn('driver_pay_minor');
        });
    }
};
