<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Variabel `{tanggal}` kini berisi hari + tanggal ("Kamis, 17 Desember 2026").
 *
 * Template yang sudah terlanjur menulis `{hari}, {tanggal}` akan menampilkan
 * hari dua kali, jadi pasangan variabel itu dinormalisasi menjadi `{tanggal}`
 * saja. Tanggal tetap disimpan sebagai DATE; nama hari dihitung saat render.
 */
return new class extends Migration
{
    private const COLUMNS = ['message', 'holiday_message', 'change_message'];

    /** @var array<int, string> */
    private const PATTERNS = [
        '/\{\s*hari\s*\}\s*,\s*\{\s*tanggal\s*\}/iu',
        '/\{\s*hari\s*\}\s*\{\s*tanggal\s*\}/iu',
        '/\{\s*tanggal\s*\}\s*,\s*\{\s*hari\s*\}/iu',
        '/\{\s*tanggal\s*\}\s*\{\s*hari\s*\}/iu',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('scheduled_notifications', $column)) {
                continue;
            }

            $rows = DB::table('scheduled_notifications')
                ->whereNotNull($column)
                ->get(['id', $column]);

            foreach ($rows as $row) {
                $value = (string) $row->{$column};
                $normalized = preg_replace(self::PATTERNS, '{tanggal}', $value);

                if ($normalized === null || $normalized === $value) {
                    continue;
                }

                DB::table('scheduled_notifications')
                    ->where('id', $row->id)
                    ->update([$column => $normalized]);
            }
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: pemisahan hari dari tanggal tidak bisa dipulihkan
        // dengan aman tanpa menebak template asal.
    }
};