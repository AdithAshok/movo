<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Day totals kept when old GPS positions are deleted, so the GPS report still covers those days. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gps_days', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('vehicle_id', 'vehicles');
            $table->date('date');                 // in the organisation's timezone
            $table->json('totals');               // App\Domain\Telemetry\Track totals for that day
            $table->timestamp('created_at')->nullable();
            $table->unique(['organization_id', 'vehicle_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gps_days');
    }
};
