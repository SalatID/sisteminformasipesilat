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
        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->text('holiday_message')->nullable()->after('message');
            $table->text('change_message')->nullable()->after('holiday_message');
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->dropColumn(['holiday_message', 'change_message']);
        });
    }
};