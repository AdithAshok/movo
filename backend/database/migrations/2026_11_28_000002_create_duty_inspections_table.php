<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duty_inspections', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('duty_id', 'duties');
            $table->string('stage', 8)->default('start');
            $table->json('items');                              // {"tyres": "ok", "ac": "problem", ...}
            $table->unsignedTinyInteger('problems')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duty_inspections');
    }
};
