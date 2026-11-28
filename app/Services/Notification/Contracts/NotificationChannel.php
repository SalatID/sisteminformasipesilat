<?php

namespace App\Services\Notification\Contracts;

use App\Services\Notification\ChannelResult;
use App\Services\Notification\Media\MediaItem;

interface NotificationChannel
{
    /**
     * Nama provider (dipakai pada config `notifications.providers`).
     */
    public function name(): string;

    /**
     * Kirim satu pesan.
     *
     * @param  string  $text  Teks pesan (sudah diformat sesuai channel bila perlu).
     * @param  array<int, string>  $mentions  Daftar chat id lengkap untuk channel yang mendukung mention
     *                                        (contoh: ["6281234567890@c.us"]). Channel yang tidak
     *                                        mendukung mention mengabaikan parameter ini.
     */
    public function send(string $text, array $mentions = []): ChannelResult;

    /**
     * Kirim satu media (foto/video) dengan caption opsional.
     */
    public function sendMedia(
        string $path,
        string $kind,
        ?string $caption = null,
        array $mentions = [],
    ): ChannelResult;

    /**
     * Apakah channel mendukung pengiriman beberapa media sekaligus (album).
     */
    public function supportsMediaGroup(): bool;

    /**
     * Kirim beberapa media dalam satu grup (album). Channel yang tidak
     * mendukung dapat mengembalikan array kosong.
     *
     * @param  array<int, MediaItem>  $items
     * @return array<int, ChannelResult>
     */
    public function sendMediaGroup(array $items, ?string $caption = null, array $mentions = []): array;

    /**
     * Apakah channel mendukung @mention.
     */
    public function supportsMentions(): bool;
}
