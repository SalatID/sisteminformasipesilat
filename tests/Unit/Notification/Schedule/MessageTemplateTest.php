<?php

namespace Tests\Unit\Notification\Schedule;

use App\Models\ScheduledNotification;
use App\Services\Notification\Schedule\MessageTemplate;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class MessageTemplateTest extends TestCase
{
    private function schedule(): ScheduledNotification
    {
        $schedule = new ScheduledNotification;
        $schedule->setRawAttributes(['name' => 'TC GOR Gondrong'], true);

        return $schedule;
    }

    public function test_render_replaces_all_supported_variables(): void
    {
        $template = new MessageTemplate;

        $text = $template->render(
            'Halo {nama_jadwal}, {hari} {tanggal}. Alasan: {alasan}',
            [
                'nama_jadwal' => 'TC GOR Gondrong',
                'hari' => 'Selasa',
                'tanggal' => '24 November 2026',
                'alasan' => 'hujan deras',
            ],
        );

        $this->assertSame(
            'Halo TC GOR Gondrong, Selasa 24 November 2026. Alasan: hujan deras',
            $text,
        );
    }

    public function test_values_use_indonesian_day_and_month_names(): void
    {
        $template = new MessageTemplate;

        $values = $template->values(
            $this->schedule(),
            CarbonImmutable::parse('2026-11-24 12:00', 'Asia/Jakarta'),
            'hujan deras',
        );

        $this->assertSame('Selasa', $values['hari']);
        $this->assertSame('Selasa, 24 November 2026', $values['tanggal']);
        $this->assertSame('24 November 2026', $values['tanggal_angka']);
        $this->assertSame('TC GOR Gondrong', $values['nama_jadwal']);
        $this->assertSame('hujan deras', $values['alasan']);
    }

    public function test_unknown_variables_are_detected(): void
    {
        $template = new MessageTemplate;

        $unknown = $template->unknownVariables('Halo {nama_jadwal} {pelatih} {tanggal}');

        $this->assertSame(['pelatih'], $unknown);
    }

    public function test_known_variables_are_accepted(): void
    {
        $template = new MessageTemplate;

        $this->assertSame(
            [],
            $template->unknownVariables('{nama_jadwal} {tanggal} {hari} {jam} {tempat} {alasan}'),
        );
    }

    public function test_jam_and_tempat_are_rendered(): void
    {
        $template = new MessageTemplate;

        $schedule = new ScheduledNotification;
        $schedule->setRawAttributes([
            'name' => 'TC Al Firdaus',
            'location' => 'Masjid Al Firdaus ( https://maps.app.goo.gl/abc )',
            'end_time' => '21:30:00',
        ], true);

        $values = $template->values(
            $schedule,
            CarbonImmutable::parse('2026-12-16 19:30', 'Asia/Jakarta'),
        );

        $this->assertSame('19:30', $values['jam']);
        $this->assertSame('21:30', $values['jam_selesai']);
        $this->assertSame('Masjid Al Firdaus ( https://maps.app.goo.gl/abc )', $values['tempat']);

        $this->assertSame(
            'Rabu, 16 Desember 2026 · 19:30 - 21:30 · Masjid Al Firdaus ( https://maps.app.goo.gl/abc )',
            $template->render('{tanggal} · {jam} - {jam_selesai} · {tempat}', $values),
        );
    }

    public function test_empty_end_time_renders_empty_string(): void
    {
        $template = new MessageTemplate;

        $schedule = new ScheduledNotification;
        $schedule->setRawAttributes(['name' => 'TC Al Firdaus'], true);

        $values = $template->values(
            $schedule,
            CarbonImmutable::parse('2026-12-16 19:30', 'Asia/Jakarta'),
        );

        $this->assertSame('', $values['jam_selesai']);
    }

    public function test_holiday_and_change_message_can_be_customized_per_schedule(): void
    {
        $template = new MessageTemplate;

        config([
            'notifications.schedules.default_holiday_message' => 'BAWAAN LIBUR',
            'notifications.schedules.default_change_message' => 'BAWAAN PERUBAHAN',
        ]);

        $custom = new ScheduledNotification;
        $custom->setRawAttributes([
            'name' => 'TC Al Firdaus',
            'holiday_message' => 'LIBUR KHUSUS {nama_jadwal} {tanggal}',
            'change_message' => 'PINDAH {jam} {tempat}',
        ], true);

        $this->assertSame('LIBUR KHUSUS {nama_jadwal} {tanggal}', $template->holidayMessage($custom));
        $this->assertSame('PINDAH {jam} {tempat}', $template->changeMessage($custom));

        $fallback = new ScheduledNotification;
        $fallback->setRawAttributes(['name' => 'TC Al Firdaus'], true);

        $this->assertSame('BAWAAN LIBUR', $template->holidayMessage($fallback));
        $this->assertSame('BAWAAN PERUBAHAN', $template->changeMessage($fallback));
    }

    public function test_empty_reason_renders_empty_string(): void
    {
        $template = new MessageTemplate;

        $text = $template->render('Alasan: {alasan}', ['alasan' => null]);

        $this->assertSame('Alasan: ', $text);
    }
}
