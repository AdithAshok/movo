<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// More GPS alerts: arriving at / leaving a place, engine running while parked, tracker gone quiet. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->boolean('alert_on_visit')->default(false)->after('is_base');   // alert when a vehicle arrives or leaves
        });
        Schema::table('gps_trackers', function (Blueprint $table) {
            $table->unsignedBigInteger('current_place_id')->nullable()->after('alerted_at');   // the alerting place it is in now
            $table->timestamp('idle_alerted_at')->nullable()->after('current_place_id');
            $table->timestamp('silent_alerted_at')->nullable()->after('idle_alerted_at');
        });
    }

    public function down(): void
    {
        Schema::table('places', fn (Blueprint $table) => $table->dropColumn('alert_on_visit'));
        Schema::table('gps_trackers', fn (Blueprint $table) => $table->dropColumn(['current_place_id', 'idle_alerted_at', 'silent_alerted_at']));
    }
};
