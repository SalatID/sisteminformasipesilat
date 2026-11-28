<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attendance_id')
                ->constrained('attendances')->cascadeOnDelete();

            $table->string('drive_file_id', 191);
            $table->text('source_url');
            $table->string('kind', 10)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();

            $table->string('path', 255)->nullable();
            $table->string('status', 20)->default('pending');

            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('sent_channels')->nullable();
            $table->text('error')->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->unique(['attendance_id', 'drive_file_id'], 'am_attendance_drive_unique');
            $table->index(['status', 'sent_at'], 'am_status_sent_index');
            $table->index(['status', 'failed_at'], 'am_status_failed_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_media');
    }
};
