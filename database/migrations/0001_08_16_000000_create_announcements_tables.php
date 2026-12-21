<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Short notices shown as a banner under the header: "the office is closed on Friday", "VPN maintenance tonight".
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->json('title');                                   // per language
            $table->json('body')->nullable();                        // per language
            $table->string('level', 10)->default('info');            // info | warning | urgent
            $table->string('audience', 12)->default('all');          // all | departments
            $table->string('link_url', 300)->nullable();
            $table->boolean('dismissible')->default(true);
            $table->boolean('notify')->default(false);               // also ring the bell (and the phones) when it starts
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('starts_at')->nullable();              // null: from the moment it was made
            $table->timestamp('ends_at')->nullable();                // null: until somebody ends it
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['starts_at', 'ends_at']);
        });
        Schema::create('announcement_departments', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->primary(['announcement_id', 'department_id']);
        });
        // Who closed which banner (so it stays closed for them). Gone with the announcement.
        Schema::create('announcement_dismissals', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('dismissed_at');
            $table->primary(['announcement_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_dismissals');
        Schema::dropIfExists('announcement_departments');
        Schema::dropIfExists('announcements');
    }
};
