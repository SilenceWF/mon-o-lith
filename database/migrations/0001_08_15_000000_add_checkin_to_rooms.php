<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Check-in: a room can ask for someone to confirm (by scanning the sticker on the door, or one tap) shortly after a booking
        // starts; if nobody does, the booking is released and the room is free again. checkin_minutes = 0 means the room does not ask.
        Schema::table('rooms', function (Blueprint $table) {
            $table->unsignedSmallInteger('checkin_minutes')->default(0)->after('min_notice_minutes');
            $table->string('door_token', 24)->nullable()->unique()->after('display_secret'); // what the QR sticker on the door carries
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable()->after('decision_note');
            $table->foreignId('checked_in_by')->nullable()->after('checked_in_at')->constrained('users')->nullOnDelete();
            $table->timestamp('checkin_reminded_at')->nullable()->after('checked_in_by');
            $table->timestamp('released_at')->nullable()->after('checkin_reminded_at');   // cancelled because nobody checked in
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_in_by');
            $table->dropColumn(['checked_in_at', 'checkin_reminded_at', 'released_at']);
        });
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropUnique(['door_token']);
            $table->dropColumn(['checkin_minutes', 'door_token']);
        });
    }
};
