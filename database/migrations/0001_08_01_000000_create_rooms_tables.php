<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A site or building ("HQ - Κεντρικά"). Rooms belong to one area; the calendar shows one area at a time.
        Schema::create('room_areas', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained('room_areas')->cascadeOnDelete();
            $table->string('key')->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->json('equipment')->nullable();
            // The department that owns the room: department-scoped roles (e.g. "manager of Logistics") apply to it.
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('requires_approval')->default(false);
            $table->string('admin_email')->nullable();
            // Local (company timezone) opening hours as HH:MM, and the booking rules.
            $table->string('open_time', 5)->default('07:00');
            $table->string('close_time', 5)->default('19:00');
            $table->unsignedSmallInteger('slot_minutes')->default(30);
            $table->unsignedSmallInteger('max_duration_minutes')->nullable();
            $table->unsignedInteger('min_notice_minutes')->default(0);
            $table->unsignedSmallInteger('max_advance_days')->nullable();
            $table->string('color', 7)->nullable();
            $table->boolean('is_active')->default(true);
            // The wall display may show meeting titles for this room (off: only free / busy).
            $table->boolean('display_titles')->default(false);
            // Part of the wall display link: changing it invalidates links that were handed out.
            $table->string('display_secret', 40);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('booking_types', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('name');
            $table->string('color', 7)->default('#96CC66');
            $table->boolean('is_external')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Booking types a room does not accept ("invalid types" in MRBS).
        Schema::create('room_blocked_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_type_id')->constrained()->cascadeOnDelete();
            $table->unique(['room_id', 'booking_type_id']);
        });

        // A repeating booking. Its occurrences are real rows in `bookings` (so conflict checks stay plain SQL);
        // the nightly rooms:extend-series command materialises further occurrences.
        Schema::create('booking_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('rule');                       // freq, interval, weekdays, month_mode, until, count
            $table->date('starts_on');                  // local date of the first occurrence
            $table->string('start_time', 5);            // local HH:MM
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('timezone', 64);
            $table->date('generated_until');            // local date up to which occurrences exist
            $table->boolean('is_ended')->default(false);
            // What new occurrences are created with.
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->foreignId('type_id')->nullable()->constrained('booking_types')->nullOnDelete();
            $table->unsignedSmallInteger('attendees')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();     // the person the booking is for
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->dateTime('starts_at');                                                // UTC
            $table->dateTime('ends_at');                                                  // UTC
            $table->foreignId('type_id')->nullable()->constrained('booking_types')->nullOnDelete();
            $table->string('status', 12)->default('confirmed');                           // confirmed | tentative | cancelled | rejected
            $table->foreignId('series_id')->nullable()->constrained('booking_series')->nullOnDelete();
            $table->boolean('series_exception')->default(false);                          // changed on its own, apart from its series
            $table->unsignedSmallInteger('attendees')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['room_id', 'starts_at', 'ends_at']);
            $table->index(['user_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
            $table->index('series_id');
        });
    }

    public function down(): void
    {
        foreach (['bookings', 'booking_series', 'room_blocked_types', 'booking_types', 'rooms', 'room_areas'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
