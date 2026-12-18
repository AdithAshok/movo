<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets tenant tables reference a role with a composite key (roles.organization_id is spatie's team column).
        Schema::table('roles', function (Blueprint $table) {
            $table->unique(['organization_id', 'id']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 16)->nullable();          // E.164
            $table->tenantForeignId('role_id', 'roles');
            $table->tenantForeignId('branch_id', 'branches')->nullable();
            $table->char('token_hash', 64)->unique();         // sha256 of the link token; the token itself is never stored
            $table->foreignId('invited_by')->constrained('users');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'id']);
        });
    }
};
