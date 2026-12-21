<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            // A pass for several days (a contractor): one visit per day, so the front desk works as it always did, all with the same ticket.
            $table->string('pass_id', 24)->nullable()->index()->after('token');
            $table->date('pass_until')->nullable()->after('pass_id');
            $table->boolean('weekdays_only')->default(false)->after('pass_until');
            // The site safety briefing: read on the ticket (self) or given at the desk.
            $table->timestamp('briefing_ack_at')->nullable()->after('invited_at');
            $table->string('briefing_via', 8)->nullable()->after('briefing_ack_at');
            $table->string('briefing_hash', 12)->nullable()->after('briefing_via');
        });
        // The days of a pass share one ticket address, so it is no longer one visit per token.
        Schema::table('visitors', function (Blueprint $table) {
            $table->dropUnique(['token']);
            $table->index('token');
        });
    }

    public function down(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            $table->dropIndex(['token']);
            $table->unique('token');
            $table->dropIndex(['pass_id']);
            $table->dropColumn(['pass_id', 'pass_until', 'weekdays_only', 'briefing_ack_at', 'briefing_via', 'briefing_hash']);
        });
    }
};
