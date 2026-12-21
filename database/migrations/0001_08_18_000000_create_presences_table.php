<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Where I work on that day", said by the person themselves, for today and the days ahead. Nothing is detected, and a day
        // is deleted the night after it has passed: no history of where anybody was.
        Schema::create('presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('on');
            $table->string('status', 8); // office | remote | away
            $table->timestamps();
            $table->unique(['user_id', 'on']);
            $table->index('on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presences');
    }
};
