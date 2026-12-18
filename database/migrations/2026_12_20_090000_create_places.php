<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Oppah's own named places (stands, markets, offices...) that the public map does not know. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('aliases', 255)->nullable(); // other names people use, comma separated
            $table->string('category', 30)->default('other');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('description', 255)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('uses')->default(0); // trips that started or ended here
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['active', 'zone_id']);
            $table->index(['lat', 'lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('places');
    }
};
