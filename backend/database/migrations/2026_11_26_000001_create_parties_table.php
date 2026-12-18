<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Customers and suppliers in one register: the same business can be both.
        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('kind', 16)->default('individual');   // individual | company
            $table->string('name');
            $table->string('contact_person')->nullable();         // for companies
            $table->string('phone', 16)->nullable();              // E.164
            $table->string('email')->nullable();
            $table->string('gstin', 15)->nullable();
            $table->char('state_code', 2)->nullable();            // place of supply for GST
            $table->text('address')->nullable();
            $table->boolean('is_customer')->default(true);
            $table->boolean('is_supplier')->default(false);
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'phone']);
            $table->unique(['organization_id', 'gstin']);
            $table->index(['organization_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
    }
};
