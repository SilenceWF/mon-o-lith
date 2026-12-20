<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pins with a conversation on the canvas.
        Schema::create('board_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained('boards')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('board_comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->double('x')->default(0);
            $table->double('y')->default(0);
            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['board_id', 'parent_id']);
        });

        // Dot voting: each person has a few dots to put on the notes they care about.
        Schema::create('board_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained('boards')->cascadeOnDelete();
            $table->string('eid', 40);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('dots')->default(1);
            $table->timestamps();

            $table->unique(['board_id', 'eid', 'user_id']);
            $table->index(['board_id', 'user_id']);
        });

        Schema::table('boards', function (Blueprint $table) {
            $table->boolean('votes_open')->default(false);
            $table->unsignedTinyInteger('votes_per')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->dropColumn(['votes_open', 'votes_per']);
        });
        Schema::dropIfExists('board_votes');
        Schema::dropIfExists('board_comments');
    }
};
