<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An invitation: the visitor's email (only until the day of the visit), the language of the mail, a secret address for
        // the ticket page (token) and a short code the front desk can type when a scan is not possible.
        Schema::table('visitors', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->after('phone');
            $table->string('locale', 8)->nullable()->after('email');
            $table->string('token', 40)->nullable()->unique()->after('badge');
            $table->string('code', 8)->nullable()->index()->after('token');
            $table->timestamp('invited_at')->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            $table->dropUnique(['token']);
            $table->dropIndex(['code']);
            $table->dropColumn(['email', 'locale', 'token', 'code', 'invited_at']);
        });
    }
};
