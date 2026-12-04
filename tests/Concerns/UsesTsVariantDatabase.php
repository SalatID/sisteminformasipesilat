<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Menyiapkan database uji terpisah (`sip_testing`) berisi tabel minimal untuk
 * fitur varian tingkatan sabuk, lalu **menjalankan migrasi asli** fitur ini:
 *
 *   100000 create ts_variants
 *   100001 add ts_variant_id to coachs
 *   100002 move ts.multiplier -> ts_variants + backfill coach
 *   100003 drop ts.multiplier
 *
 * Karena migrasi dijalankan setelah data contoh disisipkan, pengujian ini juga
 * memverifikasi backfill: coach ST menjadi A, jenjang lain menjadi DEF.
 *
 * Database pengembangan (`sip`) tidak pernah disentuh.
 */
trait UsesTsVariantDatabase
{
    protected function prepareTsVariantDatabase(): void
    {
        $database = (string) env('DB_TEST_DATABASE', 'sip_testing');
        $base = (array) config('database.connections.mysql');

        $connection = array_merge($base, [
            'database' => $database,
            'prefix' => '',
            'strict' => true,
        ]);

        config([
            'database.connections.ts_test' => $connection,
            'database.default' => 'ts_test',
            'cache.default' => 'array',
            'queue.default' => 'sync',
        ]);

        $this->ensureTestDatabase($connection);
        DB::purge('ts_test');

        // Urutan drop mengikuti FK: coachs -> ts_variants -> ts. Tabel `users`
        // dipakai bersama kelas test lain (dan direferensikan tabel notifikasi),
        // jadi hanya dibersihkan isinya, bukan di-drop.
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('coachs');
        Schema::dropIfExists('ts_variants');
        Schema::dropIfExists('ts');
        Schema::enableForeignKeyConstraints();

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('fullname')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        DB::table('users')->delete();

        // Skema `ts` dan `coachs` versi SEBELUM fitur: masih ada
        // `ts.multiplier` dan `coachs` belum punya varian.
        Schema::create('ts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('alias');
            $table->decimal('multiplier', 5, 2);
            $table->integer('ts_seq')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('deleted_by')->nullable();
        });

        Schema::create('coachs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->uuid('ts_id');
            $table->string('nomor_whatsapp')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('deleted_by')->nullable();
        });

        $now = now()->toDateTimeString();

        $jenjang = [
            ['id' => '00000000-0000-4000-8000-000000000001', 'name' => 'Pratama Taruna', 'alias' => 'PT', 'multiplier' => 0.00, 'ts_seq' => 1],
            ['id' => '00000000-0000-4000-8000-000000000002', 'name' => 'Pratama Madya', 'alias' => 'PM', 'multiplier' => 0.00, 'ts_seq' => 2],
            ['id' => '00000000-0000-4000-8000-000000000003', 'name' => 'Pratama Utama', 'alias' => 'PU', 'multiplier' => 0.00, 'ts_seq' => 3],
            ['id' => '00000000-0000-4000-8000-000000000004', 'name' => 'Satria Taruna', 'alias' => 'ST', 'multiplier' => 1.00, 'ts_seq' => 4],
            ['id' => '00000000-0000-4000-8000-000000000005', 'name' => 'Satria Madya', 'alias' => 'SM', 'multiplier' => 2.00, 'ts_seq' => 5],
            ['id' => '00000000-0000-4000-8000-000000000006', 'name' => 'Satria Utama', 'alias' => 'SU', 'multiplier' => 3.00, 'ts_seq' => 6],
            ['id' => '00000000-0000-4000-8000-000000000007', 'name' => 'Pendekar Muda Taruna', 'alias' => 'PMT', 'multiplier' => 4.00, 'ts_seq' => 7],
            ['id' => '00000000-0000-4000-8000-000000000008', 'name' => 'Pendekar Muda Madya', 'alias' => 'PMM', 'multiplier' => 4.00, 'ts_seq' => 8],
            ['id' => '00000000-0000-4000-8000-000000000009', 'name' => 'Pendekar Muda Utama', 'alias' => 'PMU', 'multiplier' => 4.00, 'ts_seq' => 9],
            ['id' => '00000000-0000-4000-8000-00000000000a', 'name' => 'Dewan Guru', 'alias' => 'DG', 'multiplier' => 4.00, 'ts_seq' => 10],
        ];

        foreach ($jenjang as $row) {
            DB::table('ts')->insert($row + ['created_at' => $now, 'updated_at' => $now]);
        }

        $coaches = [
            ['id' => '10000000-0000-4000-8000-000000000001', 'name' => 'Udin ST A', 'ts_id' => '00000000-0000-4000-8000-000000000004'],
            ['id' => '10000000-0000-4000-8000-000000000002', 'name' => 'Bambang ST A', 'ts_id' => '00000000-0000-4000-8000-000000000004'],
            ['id' => '10000000-0000-4000-8000-000000000003', 'name' => 'Coach SU', 'ts_id' => '00000000-0000-4000-8000-000000000006'],
            ['id' => '10000000-0000-4000-8000-000000000004', 'name' => 'Coach PMT', 'ts_id' => '00000000-0000-4000-8000-000000000007'],
        ];

        foreach ($coaches as $row) {
            DB::table('coachs')->insert($row + ['created_at' => $now, 'updated_at' => $now]);
        }

        (require database_path('migrations/2026_12_04_100000_create_ts_variants_table.php'))->up();
        (require database_path('migrations/2026_12_04_100001_add_ts_variant_id_to_coachs.php'))->up();
        (require database_path('migrations/2026_12_04_100002_move_ts_multiplier_to_variants.php'))->up();
        (require database_path('migrations/2026_12_04_100003_drop_multiplier_from_ts.php'))->up();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function ensureTestDatabase(array $config): void
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;charset=utf8mb4',
            (string) ($config['host'] ?? '127.0.0.1'),
            (string) ($config['port'] ?? '3306'),
        );

        $pdo = new PDO(
            $dsn,
            (string) ($config['username'] ?? 'root'),
            (string) ($config['password'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $database = str_replace('`', '', (string) $config['database']);

        $pdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $database,
        ));
    }
}
