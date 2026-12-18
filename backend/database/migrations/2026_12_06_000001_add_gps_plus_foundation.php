<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Extra tracker readings, fuel fills tied to GPS, tank size, and named places. All additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_positions', function (Blueprint $table) {
            $table->json('extra')->nullable();                // any other reading the vendor sends (engine hours, fuel level…)
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->boolean('full_tank')->default(false);     // fuel: filled to full, so km per litre can be measured between fills
            $table->decimal('gps_km', 12, 3)->nullable();     // fuel: the tracker's counter when the fill was entered
            $table->decimal('latitude', 9, 6)->nullable();    // fuel: where the vehicle was then
            $table->decimal('longitude', 9, 6)->nullable();
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->unsignedSmallInteger('tank_litres')->nullable();
        });

        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 100);
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->unsignedSmallInteger('radius_m')->default(300);
            $table->boolean('is_base')->default(false);      // where the vehicles are kept
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('places');
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('tank_litres'));
        Schema::table('expenses', fn (Blueprint $table) => $table->dropColumn(['full_tank', 'gps_km', 'latitude', 'longitude']));
        Schema::table('vehicle_positions', fn (Blueprint $table) => $table->dropColumn('extra'));
    }
};
