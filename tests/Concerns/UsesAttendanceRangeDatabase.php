<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Menyiapkan database uji terpisah (`sip_testing`) untuk fitur input libur per
 * rentang tanggal: tabel minimal `units`, `attendances`, `attendance_details`,
 * `contributions`, `users`, dan tabel permission Spatie (karena route baru
 * dijaga `$user->can('attendance-coach_create')`).
 *
 * Database pengembangan (`sip`) tidak pernah disentuh.
 */
trait UsesAttendanceRangeDatabase
{
    protected function prepareAttendanceRangeDatabase(): void
    {
        $database = (string) env('DB_TEST_DATABASE', 'sip_testing');
        $base = (array) config('database.connections.mysql');

        $connection = array_merge($base, [
            'database' => $database,
            'prefix' => '',
            'strict' => true,
        ]);

        config([
            'database.connections.attendance_range_test' => $connection,
            'database.default' => 'attendance_range_test',
            'cache.default' => 'array',
            'queue.default' => 'sync',
        ]);

        $this->ensureAttendanceRangeDatabase($connection);
        DB::purge('attendance_range_test');

        // Tabel sisa kelas test lain bisa mereferensikan `users`/`units`;
        // matikan pemeriksaan FK saat membersihkan.
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('attendance_details');
        Schema::dropIfExists('contributions');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('units');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
        Schema::enableForeignKeyConstraints();

        $this->createAttendanceRangeUsers();
        $this->createAttendanceRangePermissions();

        Schema::create('units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('training_day')->nullable();
            $table->time('training_hours_start')->nullable();
            $table->time('training_hours_end')->nullable();
            $table->uuid('pj_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('deleted_by')->nullable();
        });

        // Skema mengikuti `2026_01_09_144400_attendances.php` + migrasi lanjutan,
        // dengan kolom pelaku aksi dibuat string agar user test (bigint) bisa dipakai.
        Schema::create('attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('unit_id');
            $table->enum('attendance_status', ['training', 'cancelled', 'school_holiday', 'ramadhan_break']);
            $table->date('attendance_date');
            $table->integer('new_member_cnt')->default(0);
            $table->integer('old_member_cnt')->default(0);
            $table->string('report_maker_id', 36);
            $table->text('attendance_image')->nullable();
            $table->boolean('is_notif_send')->default(false);
            $table->json('notif_sent_channels')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->string('created_by', 36);
            $table->string('updated_by', 36)->nullable();
            $table->string('deleted_by', 36)->nullable();
        });

        Schema::create('attendance_details', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('attendance_id');
            $table->uuid('coach_id');
            $table->timestamps();
            $table->softDeletes();
            $table->string('created_by', 36)->nullable();
        });

        Schema::create('contributions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('unit_id');
            $table->string('periode', 7);
            $table->decimal('contribution_amount', 15, 2)->default(0);
            $table->decimal('pj_share', 15, 2)->default(0);
            $table->decimal('kas_share', 15, 2)->default(0);
            $table->decimal('saving_share', 15, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function createAttendanceRangeUsers(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('fullname')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->uuid('coach_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    private function createAttendanceRangePermissions(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->primary(['role_id', 'model_id', 'model_type'], 'model_has_roles_role_model_type_primary');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->primary(['permission_id', 'model_id', 'model_type'], 'model_has_permissions_permission_model_type_primary');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_permission_id_role_id_primary');
        });

        $now = now()->toDateTimeString();

        foreach (['attendance-coach_create', 'attendance-coach_delete'] as $name) {
            DB::table('permissions')->insert([
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function ensureAttendanceRangeDatabase(array $config): void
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
