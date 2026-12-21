<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a new starter needs, written once per department (or for everybody).
        Schema::create('onboarding_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->nullable()->unique();            // set for templates that come from a company pack
            $table->json('name');                                       // per language
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete(); // null: for everybody
            $table->timestamps();
        });
        Schema::create('onboarding_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('onboarding_templates')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('title');                                      // per language
            $table->json('detail')->nullable();                         // per language
            $table->string('owner', 8)->default('starter');             // starter | manager | role
            $table->string('owner_role', 60)->nullable();               // the role key when owner = role
            $table->string('kind', 10)->default('task');                // task | equipment | room
            $table->foreignId('asset_category_id')->nullable()->constrained('asset_categories')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->string('room_time', 5)->nullable();                 // "10:00"
            $table->unsignedSmallInteger('room_minutes')->nullable();
            $table->smallInteger('day_offset')->default(0);             // days from the start date (negative: before)
            $table->string('url', 300)->nullable();                     // e.g. the induction course in the training system
        });

        // One person's checklist. The steps are copied in, so changing a template never rewrites a checklist that is under way.
        Schema::create('onboardings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index('start_date');
        });
        Schema::create('onboarding_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onboarding_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('title');
            $table->json('detail')->nullable();
            $table->string('owner', 8)->default('starter');
            $table->string('owner_role', 60)->nullable();
            $table->string('kind', 10)->default('task');
            $table->foreignId('asset_category_id')->nullable()->constrained('asset_categories')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->string('room_time', 5)->nullable();
            $table->unsignedSmallInteger('room_minutes')->nullable();
            $table->string('url', 300)->nullable();
            $table->date('due_on');
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->index(['onboarding_id', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_items');
        Schema::dropIfExists('onboardings');
        Schema::dropIfExists('onboarding_steps');
        Schema::dropIfExists('onboarding_templates');
    }
};
