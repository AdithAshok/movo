<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Hotels and restaurants the business has contacts or tie-ups with, shown on trip plans and bookings
// near the route. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('type', 16);                         // hotel | restaurant
            $table->string('name');
            $table->string('place')->nullable();                // town or area, e.g. "Munnar"
            $table->string('address', 1000)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();      // from Google when the address is found
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('tie_up', 2000)->nullable();         // rates, discount, commission, driver room...
            $table->boolean('has_tie_up')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'type', 'place']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
