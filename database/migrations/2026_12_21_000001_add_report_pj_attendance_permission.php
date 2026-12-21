<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permission menu "Persentase Kehadiran PJ" (docs/rencana-implementasi-persentase-kehadiran-pj.md §9).
 *
 * Sementara hanya role super-admin yang diberi izin (K5). Role lain dapat diberi
 * belakangan lewat menu User Management → Role tanpa perubahan kode.
 *
 * Idempotent: permission / grant yang sudah ada tidak diduplikasi.
 */
return new class extends Migration
{
    private const PERMISSION = 'report-pj-attendance_list';

    private const ROLE = 'super-admin';

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $now = now()->toDateTimeString();

        if (! DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->exists()) {
            DB::table('permissions')->insert([
                'name' => self::PERMISSION,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        $roleId = DB::table('roles')
            ->where('name', self::ROLE)
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId === null || $roleId === null) {
            return;
        }

        $exists = DB::table('role_has_permissions')
            ->where('permission_id', $permissionId)
            ->where('role_id', $roleId)
            ->exists();

        if (! $exists) {
            DB::table('role_has_permissions')->insert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
    }
};
