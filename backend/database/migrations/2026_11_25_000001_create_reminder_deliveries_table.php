<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per reminder already sent. The unique key is what stops duplicates;
        // a changed expiry date gives a new due_on, so reminders start again.
        Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // Written out (not tenantForeignId) because removing a document must also remove its reminder history.
            $table->foreignId('document_id');
            $table->foreign(['organization_id', 'document_id'])->references(['organization_id', 'id'])->on('documents')->cascadeOnDelete();
            $table->string('kind', 32);          // expiry:30 | expiry:0 | overdue:2 | missing:1 ...
            $table->date('due_on');               // the expiry date (or creation date for missing documents)
            $table->unsignedSmallInteger('recipients');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['organization_id', 'document_id', 'kind', 'due_on'], 'reminder_once');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('settings')->nullable()->after('phone');   // personal preferences, e.g. reminder_email
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('settings'));
        Schema::dropIfExists('reminder_deliveries');
    }
};
