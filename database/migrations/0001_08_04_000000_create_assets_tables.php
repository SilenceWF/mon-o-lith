<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('name');
            $table->string('icon', 60)->default('bx-laptop');
            // "vehicle" categories ask for a destination and the fuel level when taking and returning.
            $table->string('kind', 12)->default('equipment');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('asset_categories')->restrictOnDelete();
            $table->string('key', 60)->nullable()->unique(); // set by company packs, matched when a pack is installed again
            $table->string('name', 120);
            $table->string('tag', 40)->nullable()->unique(); // inventory tag or number plate
            $table->text('notes')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete(); // who looks after it (department-scoped roles apply)
            $table->boolean('is_active')->default(true); // false = retired: hidden from everybody, history kept
            $table->timestamp('out_of_service_at')->nullable();
            $table->string('out_of_service_note', 200)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // One row per time somebody had an item. "Free" simply means: no row for it without returned_at.
        Schema::create('asset_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who has it
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete(); // who entered it (IT can do it for someone)
            $table->timestamp('taken_at');
            $table->timestamp('expected_return_at')->nullable();
            $table->string('purpose', 160)->nullable();
            $table->string('fuel_out', 16)->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('returned_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('fuel_in', 16)->nullable();
            $table->string('return_note', 300)->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            // Equals asset_id while the loan is open and NULL afterwards. The unique index makes it impossible,
            // whatever happens at the same moment, for one item to be out twice.
            $table->unsignedBigInteger('open_asset_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['asset_id', 'taken_at']);
            $table->index(['user_id', 'returned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_loans');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('asset_categories');
    }
};
