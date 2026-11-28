<?php

namespace App\Services\Notification\Schedule;

use Carbon\CarbonImmutable;

/**
 * Satu kemunculan jadwal.
 *
 * `activityAt` adalah tanggal & jam kegiatan yang ditulis di pesan (mis.
 * latihan Senin 22 November pukul 16:00). `deliverAt` adalah waktu pesan
 * sebenarnya dikirim, yaitu `activityAt` dikurangi `advance_days` pada
 * jadwal (mis. H-1 → Minggu 21 November pukul 16:00).
 *
 * `occurrence_at` pada tabel run menyimpan `deliverAt` karena runner
 * membandingkannya dengan jam sekarang. Tanggal kegiatan disimpan terpisah
 * pada kolom `activity_at` agar pesan/riwayat tetap menyebut tanggal yang
 * benar.
 */
final class Occurrence
{
    public function __construct(
        public readonly CarbonImmutable $activityAt,
        public readonly CarbonImmutable $deliverAt,
    ) {}

    public function advanceDays(): int
    {
        // diffInDays() Carbon 2/3 bisa mengembalikan nilai negatif; abs()
        // membuat hasilnya bebas versi.
        return (int) abs($this->activityAt->startOfDay()->diffInDays($this->deliverAt->startOfDay()));
    }
}
