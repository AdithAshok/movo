<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Enquiries sent by anyone in the team wait for a reviewer; trips can be postponed or preponed; follow-ups per enquiry. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('schedule_change', 16)->nullable()->after('return_at');   // postponed | preponed | rescheduled
            $table->dateTime('previous_pickup_at')->nullable()->after('schedule_change');
            $table->string('schedule_reason')->nullable()->after('previous_pickup_at');
            $table->foreignId('reviewed_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable()->after('reviewed_by');
        });

        Schema::create('booking_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('booking_id', 'bookings');
            $table->dateTime('due_at');
            $table->string('note', 500);
            $table->dateTime('done_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'done_at', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_follow_ups');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['schedule_change', 'previous_pickup_at', 'schedule_reason', 'reviewed_at']);
        });
    }
};
