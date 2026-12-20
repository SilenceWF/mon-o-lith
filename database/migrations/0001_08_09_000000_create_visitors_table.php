<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // People expected at the front desk. Personal data: removed automatically after portal.visitors.retention_days.
        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('host_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 160);
            $table->string('company', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('purpose', 200)->nullable();
            $table->string('plate', 20)->nullable();
            $table->text('notes')->nullable();
            $table->string('badge', 20)->nullable();
            $table->date('expected_on');
            $table->string('expected_time', 5)->nullable(); // "H:i", the company's local time
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['expected_on', 'host_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitors');
    }
};
