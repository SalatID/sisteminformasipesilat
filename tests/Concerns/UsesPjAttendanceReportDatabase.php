<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Database uji terpisah (`sip_testing`) untuk laporan persentase kehadiran PJ:
 * tabel minimal `units`, `coachs`, `attendances`, `attendance_details`, `users`,
 * dan tabel permission Spatie.
 *
 * Database pengembangan (`sip`) tidak pernah disentuh.
 */
trait UsesPjAttendanceReportDatabase
{
    protected function preparePjAttendanceReportDatabase(): void
    {
        $database = (string) env('DB_TEST_DATABASE', 'sip_testing');
        $base = (array) config('database.connections.mysql');

        $connection = array_merge($base, [
            'database' => $database,
            'prefix' => '',
            'strict' => true,
        ]);

        config([
            'database.connections.pj_attendance_test' => $connection,
            'database.default' => 'pj_attendance_test',
            'cache.default' => 'array',
            'queue.default' => 'sync',
        ]);

        $this->ensurePjAttendanceDatabase($connection);
        DB::purge('pj_attendance_test');

        // Tabel sisa kelas test lain bisa mereferensikan `users`/`units`;
        // matikan pemeriksaan FK saat membersihkan.
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('attendance_details');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('unit_pj_histories');
        Schema::dropIfExists('contribution_details');
        Schema::dropIfExists('contributions');
        Schema::dropIfExists('coachs');
        Schema::dropIfExists('units');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
        Schema::enableForeignKeyConstraints();

        $this->createPjAttendanceUsers();
        $this->createPjAttendancePermissions();

        Schema::create('units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('training_day')->nullable();
            $table->uuid('pj_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('coachs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->uuid('ts_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('unit_id');
            $table->enum('attendance_status', ['training', 'cancelled', 'school_holiday', 'ramadhan_break']);
            $table->date('attendance_date');
            $table->integer('new_member_cnt')->default(0);
            $table->integer('old_member_cnt')->default(0);
            $table->string('report_maker_id', 36)->nullable();
            $table->text('attendance_image')->nullable();
            $table->boolean('is_notif_send')->default(false);
            $table->json('notif_sent_channels')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->string('created_by', 36)->nullable();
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

        Schema::create('unit_pj_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('unit_id');
            $table->uuid('pj_id');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('source', 32)->default('initial');
            $table->string('created_by', 36)->nullable();
            $table->timestamps();
            $table->index(['unit_id', 'effective_from']);
        });

        Schema::create('contributions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('unit_id');
            $table->string('periode', 7);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('contribution_details', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('contribution_id');
            $table->uuid('coach_id');
            $table->boolean('is_pj')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function createPjAttendanceUsers(): void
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

    private function createPjAttendancePermissions(): void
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

        foreach (['report-pj-attendance_list', 'report-attendance-unit_list'] as $name) {
            DB::table('permissions')->insert([
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (['super-admin', 'pj-unit'] as $name) {
            DB::table('roles')->insert([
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
    private function ensurePjAttendanceDatabase(array $config): void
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
