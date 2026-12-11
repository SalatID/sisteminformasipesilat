<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Memberi role admin akses ke modul "Jadwal Notifikasi" (notif-jadwal).
 *
 * Migration 2026_11_20_000003 hanya memberi akses ke super-admin, sehingga
 * menu Master Data -> Jadwal Notifikasi tidak muncul untuk pengurus/admin
 * lain. Migration ini menambah role admin tanpa mengubah permission yang
 * sudah ada, dan aman dijalankan berulang (insertOrIgnore).
 *
 * Nama role yang dicoba: `pengurus-komwil` (admin komisariat) dan `admin`
 * (dipakai di mapRoleToText, mungkin ada di DB produksi). Role yang tidak ada
 * dilewati, bukan gagal.
 */
return new class extends Migration
{
    private const MODULE = 'notif-jadwal';

    private const SUFFIXES = ['list', 'create', 'edit', 'delete'];

    /** Role yang dianggap "admin" selain super-admin. */
    private const ADMIN_ROLES = ['pengurus-komwil', 'admin'];

    public function up(): void
    {
        $guard = 'web';
        $now = now();

        // Pastikan permission tetap ada walau migration pembuatnya sudah
        // di-rollback sebagian.
        foreach (self::SUFFIXES as $suffix) {
            DB::table('permissions')->insertOrIgnore([
                'name' => self::MODULE.'_'.$suffix,
                'guard_name' => $guard,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', $this->permissionNames())
            ->where('guard_name', $guard)
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', self::ADMIN_ROLES)
            ->where('guard_name', $guard)
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        // Cache permission Spatie memakai driver cache aplikasi (default file)
        // dan bertahan 24 jam. Tanpa reset, menu tetap tersembunyi walau
        // pivot sudah benar sampai cache kedaluwarsa.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Hanya melepas dari role admin; permission & akses super-admin
        // dibiarkan agar modul tidak ikut hilang saat rollback.
        $permissionIds = DB::table('permissions')
            ->whereIn('name', $this->permissionNames())
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', self::ADMIN_ROLES)
            ->pluck('id');

        if ($roleIds->isEmpty()) {
            return;
        }

        DB::table('role_has_permissions')
            ->whereIn('permission_id', $permissionIds)
            ->whereIn('role_id', $roleIds)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array<int, string>
     */
    private function permissionNames(): array
    {
        return array_map(fn (string $suffix) => self::MODULE.'_'.$suffix, self::SUFFIXES);
    }
};
