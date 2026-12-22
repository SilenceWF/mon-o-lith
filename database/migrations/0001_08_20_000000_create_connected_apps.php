<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Other apps of the company (training, expenses…) that may tell a person here that something waits for them there.
        Schema::create('connected_apps', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 80);
            $table->text('secret');                    // encrypted with APP_KEY; the other app signs its calls with it
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->json('last_result')->nullable();   // counts only
            $table->timestamps();
        });
        // The notices themselves: a title, maybe a date and a link. No history: cleared by the app, or gone when not confirmed any more.
        Schema::create('app_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_id')->constrained('connected_apps')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 80);           // the app's own name for this notice
            $table->json('title');                     // per language
            $table->string('url', 500)->nullable();
            $table->date('due_on')->nullable();
            $table->date('dismissed_on')->nullable();  // closed for the rest of that day
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['app_id', 'user_id', 'reference']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_alerts');
        Schema::dropIfExists('connected_apps');
    }
};
