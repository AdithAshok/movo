<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Public live-location links for a duty, sent to passengers. Only the token's hash is stored. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_shares', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('duty_id', 'duties');
            $table->char('token_hash', 64)->unique();            // sha256 of the token in the link
            $table->boolean('show_driver_phone')->default(false);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_shares');
    }
};
