<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A wall display (digital signage): what it shows, how fast it turns, and the secret in its link.
        Schema::create('screens', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('secret', 40);
            $table->boolean('is_active')->default(true);
            $table->json('slides');
            $table->unsignedSmallInteger('seconds')->default(12);
            $table->foreignId('area_id')->nullable()->constrained('room_areas')->nullOnDelete();
            $table->boolean('show_titles')->default(false);
            $table->string('locale', 5)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screens');
    }
};
