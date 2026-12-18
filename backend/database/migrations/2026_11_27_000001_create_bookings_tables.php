<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Business profile printed on quotes and invoices.
        Schema::table('organizations', function (Blueprint $table) {
            $table->text('address')->nullable()->after('state_code');
            $table->string('phone', 16)->nullable()->after('address');
            $table->string('email')->nullable()->after('phone');
            $table->boolean('gst_registered')->default(false)->after('gstin');
        });

        // Gapless document numbers per organisation and series (e.g. booking:2026-27).
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('series', 32);
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'series']);
        });

        Schema::create('rate_cards', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->string('vehicle_category', 32)->nullable();       // null = any vehicle type
            $table->string('basis', 8)->default('trip');                // trip | day
            $table->bigInteger('base_minor');                           // base fare, paise
            $table->unsignedInteger('included_km');                     // km covered by the base fare
            $table->bigInteger('extra_km_minor');                       // per km beyond that, paise
            $table->bigInteger('driver_bata_minor')->default(0);        // per day
            $table->bigInteger('night_halt_minor')->default(0);         // per night
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 32);
            $table->tenantForeignId('party_id', 'parties');              // the customer
            $table->string('status', 16)->default('enquiry');           // BookingStatus
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->string('pickup_location');
            $table->string('drop_location')->nullable();
            $table->unsignedSmallInteger('passengers')->nullable();
            $table->string('vehicle_category', 32)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('accepted_quotation_id')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'pickup_at']);
        });

        Schema::create('booking_stops', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('booking_id', 'bookings');
            $table->unsignedSmallInteger('position');
            $table->string('place');
            $table->date('day')->nullable();
            $table->boolean('night_halt')->default(false);
            $table->timestamps();
        });

        // Quotes are kept as sent: a revision is a new version, never an edit.
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('booking_id', 'bookings');
            $table->unsignedSmallInteger('version');
            $table->string('basis', 8);
            $table->bigInteger('base_minor');
            $table->unsignedInteger('included_km');
            $table->bigInteger('extra_km_minor');
            $table->unsignedInteger('estimated_km');
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('nights');
            $table->bigInteger('driver_bata_minor')->default(0);
            $table->bigInteger('night_halt_minor')->default(0);
            $table->bigInteger('permit_minor')->default(0);             // interstate permit / border tax estimate
            $table->bigInteger('discount_minor')->default(0);
            $table->json('lines');                                      // calculated lines as shown to the customer
            $table->bigInteger('total_minor');
            $table->date('valid_until')->nullable();
            $table->text('terms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'booking_id', 'version']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreign('accepted_quotation_id')->references('id')->on('quotations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropForeign(['accepted_quotation_id']));
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('booking_stops');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('rate_cards');
        Schema::dropIfExists('number_sequences');
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn(['address', 'phone', 'email', 'gst_registered']));
    }
};
