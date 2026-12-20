<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Things that run out: a car's insurance or KTEO, a service, a licence, a warranty. See App\Services\Assets\Deadlines.
        Schema::create('asset_deadlines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('title', 120)->nullable();
            $table->date('due_on');
            $table->string('notes', 300)->nullable();
            $table->smallInteger('notified_stage')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index('due_on');
            $table->index('asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_deadlines');
    }
};
