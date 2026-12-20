<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The last run of each scheduled job (and the one-minute heartbeat), so Administration can say whether the scheduler works.
        Schema::create('scheduler_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 80)->unique();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->string('status', 12)->default('ok'); // running | ok | failed
            $table->string('message', 300)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedBigInteger('runs')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduler_runs');
    }
};
