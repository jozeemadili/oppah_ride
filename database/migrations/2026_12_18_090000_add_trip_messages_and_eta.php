<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->unsignedInteger('eta_s')->nullable()->after('route_polyline');
            $table->dateTime('eta_at')->nullable()->after('eta_s');
            $table->json('fare_breakdown')->nullable()->after('estimated_fare');
            $table->unsignedTinyInteger('destination_changes')->default(0)->after('dropoff_address');
        });

        Schema::create('trip_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->constrained('users');
            $table->string('body', 500);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['trip_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_messages');
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['eta_s', 'eta_at', 'fare_breakdown', 'destination_changes']));
    }
};
