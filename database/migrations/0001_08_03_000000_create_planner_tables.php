<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Personal to-dos. Private to their owner: nobody else's screen or query ever reads them.
        Schema::create('todos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('notes')->nullable();
            $table->date('due_on')->nullable();
            $table->boolean('important')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'done_at', 'due_on']);
        });

        // Personal reminders. remind_at is UTC. A reminder is due when remind_at has passed and it has not been
        // delivered for that time yet (fired_at is empty or older than remind_at); a repeating one then moves remind_at on.
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('notes')->nullable();
            $table->timestamp('remind_at');
            $table->string('repeat', 12)->nullable();
            $table->boolean('send_email')->default(false);
            $table->timestamp('fired_at')->nullable();
            $table->timestamps();
            $table->index(['remind_at', 'fired_at']);
            $table->index(['user_id', 'remind_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
        Schema::dropIfExists('todos');
    }
};
