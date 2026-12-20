<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A whiteboard. scope: personal (its owner, plus whoever they share it with), department (that department's people)
        // or everyone (the whole company, like an announcement). rev counts every saved change: the browsers ask
        // for "everything after rev N", which is all the live sync there is. floor is the newest rev whose
        // deletions have been forgotten: a browser older than that reloads the board instead.
        Schema::create('boards', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('description', 280)->nullable();
            $table->string('scope', 12)->default('personal');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('members_can_edit')->default(false);
            $table->string('surface', 8)->default('dots');
            $table->boolean('pinned')->default(false);
            $table->unsignedBigInteger('rev')->default(0);
            $table->unsignedBigInteger('floor')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['scope', 'archived_at']);
            $table->index(['department_id', 'archived_at']);
            $table->index(['owner_id', 'archived_at']);
        });

        // People a board is shared with one by one (on top of its scope).
        Schema::create('board_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 6)->default('view');
            $table->timestamps();
            $table->unique(['board_id', 'user_id']);
        });

        // Everything on a board. eid is made by the browser, so a new item can be drawn before the server has heard
        // of it; deleted rows stay as tombstones until pruned, so other browsers learn that they are gone.
        Schema::create('board_elements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->string('eid', 26);
            $table->string('type', 12);
            $table->double('x')->default(0);
            $table->double('y')->default(0);
            $table->double('w')->default(0);
            $table->double('h')->default(0);
            $table->integer('z')->default(0);
            $table->boolean('locked')->default(false);
            $table->json('props')->nullable();
            $table->unsignedBigInteger('rev');
            $table->boolean('deleted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['board_id', 'eid']);
            $table->index(['board_id', 'rev']);
        });

        // Who has a board open right now (and where their pointer is), and what each person has already seen.
        Schema::create('board_presence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->double('x')->nullable();
            $table->double('y')->nullable();
            $table->timestamp('seen_at');
            $table->unique(['board_id', 'user_id']);
            $table->index(['board_id', 'seen_at']);
        });

        Schema::create('board_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('rev')->default(0);
            $table->timestamps();
            $table->unique(['board_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_reads');
        Schema::dropIfExists('board_presence');
        Schema::dropIfExists('board_elements');
        Schema::dropIfExists('board_members');
        Schema::dropIfExists('boards');
    }
};
