<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Places suggested from the apps by riders and drivers standing there; staff approve them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('app', 10); // rider / driver
            $table->string('name', 120);
            $table->string('category', 30)->default('other');
            $table->string('note', 255)->nullable();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedSmallInteger('accuracy_m')->nullable(); // GPS accuracy when sent
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('pending'); // pending, approved, rejected
            $table->foreignId('place_id')->nullable()->constrained()->nullOnDelete();
            $table->string('review_note', 255)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_suggestions');
    }
};
