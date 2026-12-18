<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Current state of each document; the files and their history are in document_versions.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('documentable_type', 32);           // morph alias: vehicle | driver
            $table->unsignedBigInteger('documentable_id');
            $table->string('type', 32);                         // key in config/documents.php
            $table->string('number', 64)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->bigInteger('amount_minor')->nullable();     // premium / tax paid, paise
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('current_version_id')->nullable();  // null = no copy uploaded yet
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'documentable_type', 'documentable_id', 'type'], 'documents_one_per_type');
            $table->index(['organization_id', 'expires_on']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('document_id', 'documents');
            $table->string('path');                              // private disk
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            // What the document said when this copy was uploaded.
            $table->string('number', 64)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('document_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropForeign(['current_version_id']));
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
