<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pesan pengumuman yang bisa diubah per jadwal.
 *
 * Kosong = memakai template bawaan di `config/notifications.php`
 * (`schedules.default_holiday_message` / `default_change_message`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('scheduled_notifications', 'holiday_message')) {
            Schema::table('scheduled_notifications', function (Blueprint $table) {
                $table->text('holiday_message')->nullable()->after('message');
            });
        }

        if (! Schema::hasColumn('scheduled_notifications', 'change_message')) {
            Schema::table('scheduled_notifications', function (Blueprint $table) {
                $table->text('change_message')->nullable()->after('holiday_message');
            });
        }
    }

    public function down(): void
    {
        foreach (['holiday_message', 'change_message'] as $column) {
            if (Schema::hasColumn('scheduled_notifications', $column)) {
                Schema::table('scheduled_notifications', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};