<?php

namespace App\Services\Notification\Schedule;

use App\Models\ScheduledNotification;
use App\Services\Notification\Reminder\ReminderCalculator;
use Carbon\CarbonImmutable;

/**
 * Menyusun teks balasan bot untuk `/cancel-schedule`.
 */
class CancelResponder
{
    public function formatHelp(): string
    {
        return "Format belum sesuai.\n\n".
            "Balas pesan bot, lalu tulis:\n".
            CancelScheduleParser::PREFIX."\n".
            "Alasan : hujan deras\n\n".
            "Atau sebutkan kode tanggal latihan:\n".
            CancelScheduleParser::PREFIX." TCFIR-20261216\n".
            'Alasan : hujan deras';
    }

    public function missingReason(): string
    {
        return "Alasan wajib diisi (minimal 3 karakter).\n\nContoh:\n".
            CancelScheduleParser::PREFIX."\nAlasan : hujan deras";
    }

    public function reasonTooShort(): string
    {
        return 'Alasan terlalu pendek. Tulis minimal 3 karakter.';
    }

    public function reasonTooLong(): string
    {
        return 'Alasan maksimal 255 karakter.';
    }

    public function duplicateReason(): string
    {
        return 'Alasan ditulis lebih dari sekali. Kirim satu alasan saja.';
    }

    public function unknownLine(string $line): string
    {
        return 'Baris "'.$line."\" tidak dikenali.\n\n".$this->formatHelp();
    }

    public function notFound(): string
    {
        return "Kode jadwal tidak ditemukan.\n\n".$this->formatHelp();
    }

    public function missingQuote(): string
    {
        return 'Balas (reply) pesan bot yang ingin dibatalkan, atau sebutkan kodenya: '.
            CancelScheduleParser::PREFIX.' TCFIR-20261216';
    }

    public function mismatch(): string
    {
        return 'Kode dan pesan yang dibalas menunjuk jadwal yang berbeda. Kirim salah satu saja.';
    }

    public function already(): string
    {
        return 'Jadwal ini sudah dibatalkan sebelumnya.';
    }

    public function past(?ScheduledNotification $schedule, ?CarbonImmutable $date): string
    {
        return sprintf(
            'Jadwal tersebut sudah lewat (%s).',
            $date ? ReminderCalculator::dateLabel($date) : '-',
        );
    }

    public function inactive(): string
    {
        return 'Jadwal sedang nonaktif.';
    }

    public function systemError(): string
    {
        return 'Maaf, jadwal gagal dibatalkan. Silakan coba lagi atau hubungi admin.';
    }

    public function forParseError(CancelScheduleCommand $command): string
    {
        return match ($command->error) {
            'missing_reason' => $this->missingReason(),
            'reason_too_short' => $this->reasonTooShort(),
            'reason_too_long' => $this->reasonTooLong(),
            'duplicate_reason' => $this->duplicateReason(),
            'unknown_line' => $this->formatHelp(),
            default => $this->formatHelp(),
        };
    }

    public function forResolution(CancelResolution $resolution): string
    {
        return match ($resolution->status) {
            'not_found' => $this->notFound(),
            'missing_quote' => $this->missingQuote(),
            'mismatch' => $this->mismatch(),
            'already' => $this->already(),
            'past' => $this->past($resolution->schedule, $resolution->date),
            'inactive' => $this->inactive(),
            default => $this->formatHelp(),
        };
    }

    public function forOutcome(CancelOutcome $outcome): string
    {
        return match ($outcome->status) {
            'already' => $this->already(),
            'past' => $this->past($outcome->schedule, $outcome->date),
            'inactive' => $this->inactive(),
            'not_found' => $this->notFound(),
            'missing_quote' => $this->missingQuote(),
            'mismatch' => $this->mismatch(),
            default => $this->systemError(),
        };
    }

    /**
     * @param  array<int, array{date: CarbonImmutable, time: string, is_extra: bool}>  $dates
     */
    public function scheduleOnly(?ScheduledNotification $schedule, array $dates): string
    {
        if ($dates === []) {
            return 'Tidak ada tanggal latihan terdekat untuk jadwal tersebut.';
        }

        $code = (string) ($schedule->code ?? 'JADWAL');
        $lines = ['Tanggal latihan terdekat'.($schedule ? ' untuk '.$schedule->name : '').':'];

        foreach ($dates as $row) {
            $lines[] = sprintf(
                '- %s (%s, %s %s)',
                $code.'-'.$row['date']->format('Ymd'),
                ReminderCalculator::dayName($row['date']),
                ReminderCalculator::dateLabel($row['date']),
                $row['time'],
            );
        }

        $lines[] = '';
        $lines[] = 'Kirim ulang dengan kode lengkap, contoh:';
        $lines[] = CancelScheduleParser::PREFIX.' '.$code.'-'.$dates[0]['date']->format('Ymd');
        $lines[] = 'Alasan : hujan deras';

        return implode("\n", $lines);
    }

    public function success(
        ScheduledNotification $schedule,
        CarbonImmutable $date,
        string $reason,
        bool $announcementSent,
    ): string {
        $text = "Sudah saya batalkan:\n".sprintf(
            '%s, %s, %s',
            (string) $schedule->name,
            ReminderCalculator::dayName($date),
            ReminderCalculator::dateLabel($date),
        )."\nAlasan : ".$reason;

        $text .= $announcementSent
            ? "\n\nPengumuman libur sudah dikirim."
            : "\n\nJadwal sudah dibatalkan, tetapi pengumuman libur gagal dikirim.\nSilakan coba \"Kirim ulang pengumuman\" di halaman detail jadwal.";

        return $text;
    }
}
