<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kinds of partner (resort, homestay, houseboat, fuel station...): a list each business keeps, filled with
// PartnerCategory::DEFAULTS the first time it is used. partners.type holds the category's key, so the
// existing "hotel" and "restaurant" partners keep theirs. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_categories', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('key', 40);                          // what partners.type holds
            $table->string('name', 100);
            $table->string('group', 16);                        // stay | food | activity | vehicle
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'key']);
        });
        Schema::table('partners', fn (Blueprint $table) => $table->string('type', 40)->change());
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_categories');
    }
};
