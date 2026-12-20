<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable();   // since when the person has no access (their data is kept for a while, then anonymised)
            $table->timestamp('anonymised_at')->nullable();    // when the person was made anonymous: nothing identifying is left
        });

        // People who are already deactivated: count from the last time anything about them changed.
        DB::table('users')->where('is_active', false)->update(['deactivated_at' => DB::raw('coalesce(deactivated_by_sync_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['deactivated_at', 'anonymised_at']);
        });
    }
};
