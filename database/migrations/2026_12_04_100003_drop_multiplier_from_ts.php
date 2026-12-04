<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus `ts.multiplier` setelah tarif dipindah ke `ts_variants`.
 *
 * Dijalankan sebagai migrasi terpisah dan paling akhir: kode baru harus sudah
 * ter-deploy sebelum kolom ini hilang.
 *
 * `down()` membuat kembali kolom dan mengisinya dari varian: jenjang non-ST
 * memakai `DEF`, ST memakai `A` (nilai lama = 1.00).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ts', function (Blueprint $table) {
            $table->dropColumn('multiplier');
        });
    }

    public function down(): void
    {
        Schema::table('ts', function (Blueprint $table) {
            $table->decimal('multiplier', 5, 2)->default(0)->after('alias');
        });

        $variants = DB::table('ts_variants')
            ->whereIn('code', ['DEF', 'A'])
            ->orderByRaw("FIELD(code, 'DEF', 'A')")
            ->get();

        foreach ($variants as $variant) {
            // DEF menang untuk jenjang non-ST; A hanya dipakai bila jenjang
            // tidak punya DEF (kasus ST).
            $hasDef = DB::table('ts_variants')
                ->where('ts_id', $variant->ts_id)
                ->where('code', 'DEF')
                ->exists();

            if ($variant->code === 'A' && $hasDef) {
                continue;
            }

            DB::table('ts')->where('id', $variant->ts_id)->update([
                'multiplier' => $variant->multiplier,
            ]);
        }
    }
};