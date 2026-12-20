<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A short code that never changes, printed in the QR code on the item: scanning it opens that item. It is not the
        // inventory tag (tags get renamed); a code on a sticker stays valid for as long as the item exists.
        Schema::table('assets', function (Blueprint $table) {
            $table->string('code', 12)->nullable()->unique()->after('key');
        });

        foreach (DB::table('assets')->whereNull('code')->pluck('id') as $id) {
            do {
                $code = self::make();
            } while (DB::table('assets')->where('code', $code)->exists());
            DB::table('assets')->where('id', $id)->update(['code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }

    /** 8 characters without the look-alikes (0 O 1 I l), easy to type if a camera is not at hand. */
    public static function make(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }
};
