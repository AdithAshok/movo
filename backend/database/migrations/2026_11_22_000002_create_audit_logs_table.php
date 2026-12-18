<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only: rows are never updated or deleted (App\Domain\Audit\AuditLog).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();  // null = system
            $table->string('subject_type', 64);                // morph alias, e.g. branch, user, role
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('event', 48);                       // created | updated | deleted | member.deactivated | ...
            $table->string('description')->nullable();
            $table->json('changes')->nullable();               // {"field": [old, new]}
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['organization_id', 'subject_type', 'subject_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
