<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Core Oppah Ride schema: who rides and drives, what they drive, what it
 * costs, and the trips themselves. Money is stored in whole TZS (integers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->index();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicle_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();   // boda, bajaji, lite, comfort, xl
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('icon')->nullable();
            $table->unsignedTinyInteger('seats');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // A city or area where Oppah Ride operates; polygon is GeoJSON.
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('polygon')->nullable();
            $table->decimal('center_lat', 10, 7);
            $table->decimal('center_lng', 10, 7);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('fare_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_category_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('base_fare');
            $table->unsignedInteger('per_km');
            $table->unsignedInteger('per_minute');
            $table->unsignedInteger('minimum_fare');
            $table->unsignedInteger('cancellation_fee')->default(0);
            $table->decimal('commission_pct', 5, 2)->default(15);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['zone_id', 'vehicle_category_id']);
        });

        Schema::create('surge_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_category_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('multiplier', 4, 2);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('auto')->default(false);
            $table->timestamps();
        });

        Schema::create('rider_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('rating', 3, 2)->default(5);
            $table->unsignedInteger('trips_count')->default(0);
            $table->string('default_payment', 20)->default('cash');
            $table->string('referral_code', 12)->unique()->nullable();
            $table->timestamps();
        });

        Schema::create('driver_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('incomplete')->index(); // incomplete, pending (sent for review), approved, rejected, suspended
            $table->string('rejection_reason')->nullable();
            $table->string('licence_no')->nullable();
            $table->string('nida_no')->nullable();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('rating', 3, 2)->default(5);
            $table->unsignedInteger('trips_count')->default(0);
            $table->decimal('acceptance_rate', 5, 2)->default(100);
            $table->boolean('is_online')->default(false)->index();
            $table->decimal('last_lat', 10, 7)->nullable();
            $table->decimal('last_lng', 10, 7)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->integer('balance')->default(0); // negative = commission owed to Oppah
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_category_id')->constrained();
            $table->string('plate_no', 20)->unique();
            $table->string('make')->nullable();
            $table->string('model')->nullable();
            $table->string('colour')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('latra_no')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->boolean('is_current')->default(true);
            $table->timestamps();
        });

        Schema::create('driver_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_profile_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // licence, nida, photo, insurance, latra, vehicle_registration
            $table->string('file_path');
            $table->date('expires_on')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->foreignId('rider_id')->constrained('users');
            $table->foreignId('driver_id')->nullable()->constrained('users');
            $table->foreignId('vehicle_id')->nullable()->constrained();
            $table->foreignId('vehicle_category_id')->constrained();
            $table->foreignId('zone_id')->nullable()->constrained();
            // requested, searching, driver_assigned, driver_arrived, in_progress,
            // completed, cancelled, no_driver_found
            $table->string('status', 20)->default('requested')->index();
            $table->decimal('pickup_lat', 10, 7);
            $table->decimal('pickup_lng', 10, 7);
            $table->string('pickup_address');
            $table->decimal('dropoff_lat', 10, 7);
            $table->decimal('dropoff_lng', 10, 7);
            $table->string('dropoff_address');
            $table->unsignedInteger('estimated_distance_m')->nullable();
            $table->unsignedInteger('estimated_duration_s')->nullable();
            $table->unsignedInteger('estimated_fare');
            $table->unsignedInteger('distance_m')->nullable();
            $table->unsignedInteger('duration_s')->nullable();
            $table->unsignedInteger('final_fare')->nullable();
            $table->decimal('surge_multiplier', 4, 2)->default(1);
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('commission')->nullable();
            $table->string('payment_method', 20)->default('cash'); // cash, mobile_money, wallet
            $table->string('payment_status', 20)->default('pending');
            $table->string('passenger_name')->nullable();  // ride for someone else
            $table->string('passenger_phone', 20)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 10)->nullable(); // rider, driver, system
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->index(['rider_id', 'status']);
            $table->index(['driver_id', 'status']);
        });

        Schema::create('trip_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('address');
            $table->timestamp('reached_at')->nullable();
        });

        // Each driver a trip was offered to, in order, and what they did.
        Schema::create('trip_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('users');
            $table->string('status', 20)->default('sent'); // sent, accepted, declined, expired
            $table->unsignedInteger('distance_m')->nullable();
            $table->dateTime('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['driver_id', 'status']);
        });

        // Actual path of the trip: final fare and disputes.
        Schema::create('trip_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->dateTime('recorded_at');
        });

        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->constrained('users');
            $table->foreignId('to_user_id')->constrained('users');
            $table->unsignedTinyInteger('stars');
            $table->string('comment')->nullable();
            $table->unsignedInteger('tip')->default(0);
            $table->timestamps();
            $table->unique(['trip_id', 'from_user_id']);
        });

        Schema::create('saved_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40); // Home, Work, ...
            $table->string('address');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamps();
        });

        // FCM tokens, one row per phone.
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('app', 10); // rider, driver
            $table->string('platform', 10);
            $table->string('token', 500);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['app', 'token'], 'devices_app_token_unique');
        });
    }

    public function down(): void
    {
        foreach (['devices', 'saved_places', 'ratings', 'trip_locations', 'trip_offers', 'trip_stops', 'trips',
                  'driver_documents', 'vehicles', 'driver_profiles', 'rider_profiles', 'surge_rules',
                  'fare_rules', 'zones', 'vehicle_categories', 'otp_codes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
