<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('gstin', 15)->nullable();
            $table->char('state_code', 2);                 // GST state code, config/india.php
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->char('currency', 3)->default('INR');
            $table->unsignedTinyInteger('fy_start_month')->default(4);  // India: April
            $table->string('status', 32)->default('active');
            $table->string('plan_code', 32)->default('pilot');
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->string('code', 16)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->char('state_code', 2);
            $table->text('address')->nullable();
            $table->boolean('is_head_office')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->tenantForeignId('branch_id', 'branches')->nullable();  // null = all branches
            $table->string('status', 32)->default('active');                // active | invited | disabled
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 16);                   // login | failed | logout | lockout
            $table->string('identifier')->nullable();       // what was typed, for failed attempts
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_events');
        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('organizations');
    }
};
