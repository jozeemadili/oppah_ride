<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->unsignedInteger('cancellation_fee')->default(0)->after('cancel_reason');
            $table->json('route_polyline')->nullable()->after('estimated_duration_s');
        });
        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->decimal('last_heading', 5, 1)->nullable()->after('last_lng');
            $table->index(['is_online', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['cancellation_fee', 'route_polyline']));
        Schema::table('driver_profiles', function (Blueprint $t) {
            $t->dropIndex(['is_online', 'last_seen_at']);
            $t->dropColumn('last_heading');
        });
    }
};
