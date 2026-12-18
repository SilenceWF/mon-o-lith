<?php

use App\Support\Icons;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** App tiles saved with Lucide icon names ("calendar-days") now carry the Boxicons name ("bx-calendar"). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('apps')->get(['id', 'icon']) as $app) {
            $canonical = Icons::canonical($app->icon) ?? Icons::DEFAULT_TILE;
            if ($canonical !== $app->icon) {
                DB::table('apps')->where('id', $app->id)->update(['icon' => $canonical]);
            }
        }
    }

    public function down(): void
    {
        // Lucide names are still understood (App\Support\Icons maps them), so there is nothing to undo.
    }
};
