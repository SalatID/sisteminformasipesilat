<?php

namespace App\Services\Notification;

use App\Services\Notification\Channels\TelegramChannel;
use App\Services\Notification\Channels\WhatsAppChannel;
use App\Services\Notification\Contracts\NotificationChannel;
use App\Services\Notification\Media\MediaItem;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class NotificationManager
{
    /** @var array<string, NotificationChannel> */
    private array $channels = [];

    public function __construct(TelegramChannel $telegram, WhatsAppChannel $whatsapp)
    {
        foreach ([$telegram, $whatsapp] as $channel) {
            $this->channels[$channel->name()] = $channel;
        }
    }

    /**
     * Daftar provider aktif sesuai `notifications.providers`.
     *
     * @return array<int, string>
     */
    public function activeProviders(): array
    {
        $active = [];

        foreach ((array) config('notifications.providers', []) as $provider) {
            if (isset($this->channels[$provider])) {
                $active[] = $provider;
            }
        }

        return array_values(array_unique($active));
    }

    /**
     * @return array<int, NotificationChannel>
     */
    public function activeChannels(): array
    {
        return array_map(fn (string $provider) => $this->channels[$provider], $this->activeProviders());
    }

    public function channel(string $provider): NotificationChannel
    {
        if (! isset($this->channels[$provider])) {
            throw new InvalidArgumentException("Provider notifikasi tidak dikenal: {$provider}");
        }

        return $this->channels[$provider];
    }

    /**
     * Apakah ada provider aktif yang mendukung @mention.
     */
    public function supportsMentions(): bool
    {
        foreach ($this->activeChannels() as $channel) {
            if ($channel->supportsMentions()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kirim teks ke seluruh provider aktif. Kegagalan satu provider TIDAK
     * menghentikan provider lain.
     *
     * @param  string  $text  teks ber-tag `@<nomor>` (varian kaya) — dipakai channel pendukung mention
     * @param  array<int, string>  $mentions  chat id lengkap (hanya dipakai channel pendukung mention)
     * @param  array<int, string>  $onlyProviders  batasi ke provider tertentu (retry per provider)
     * @param  string|null  $textWithoutTags  teks tanpa `@<nomor>` untuk channel tanpa tag (Telegram)
     * @return array<int, ChannelResult>
     */
    public function send(string $text, array $mentions = [], array $onlyProviders = [], ?string $textWithoutTags = null): array
    {
        $targets = $onlyProviders === []
            ? $this->activeProviders()
            : array_values(array_intersect($this->activeProviders(), $onlyProviders));

        $results = [];

        foreach ($targets as $provider) {
            $channel = $this->channels[$provider];

            try {
                // Channel tanpa mention (Telegram) memakai teks tanpa `@<nomor>` bila disediakan.
                $channelText = $channel->supportsMentions() ? $text : ($textWithoutTags ?? $text);

                $results[] = $channel->send($channelText, $channel->supportsMentions() ? $mentions : []);
            } catch (\Throwable $e) {
                Log::channel('cron')->error("Notification channel {$provider} exception", [
                    'error' => $e->getMessage(),
                ]);
                $results[] = ChannelResult::failure($provider, null, $e->getMessage());
            }
        }

        return $results;
    }

    /**
     * Kirim kumpulan media ke satu provider. Bila provider mendukung album
     * dan ada lebih dari satu item, album dicoba lebih dulu; bila gagal,
     * fallback mengirim satu per satu.
     *
     * Caption hanya dipasang pada media pertama yang BERHASIL, sehingga
     * kegagalan media pertama tidak menghilangkan teks laporan.
     *
     * @param  array<int, MediaItem>  $items
     * @param  array<int, string>  $mentions
     * @return array<int, ChannelResult>
     */
    public function sendMedia(string $provider, array $items, ?string $caption = null, array $mentions = []): array
    {
        $channel = $this->channel($provider);
        $items = array_values($items);

        if ($items === []) {
            return [];
        }

        if ($channel->supportsMediaGroup() && count($items) > 1) {
            try {
                $groupResults = $channel->sendMediaGroup($items, $caption, $mentions);

                if ($groupResults !== [] && $this->allSucceeded($groupResults)) {
                    return $groupResults;
                }
            } catch (\Throwable $e) {
                Log::channel('cron')->warning("Media group {$provider} gagal, fallback individual", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $results = [];
        $captionPending = $caption;

        foreach ($items as $item) {
            if ($item->path === null) {
                $results[] = ChannelResult::failure($provider, null, 'Media tanpa file.');

                continue;
            }

            try {
                $result = $channel->sendMedia(
                    $item->path,
                    (string) $item->kind,
                    $captionPending,
                    $captionPending !== null ? $mentions : [],
                );
            } catch (\Throwable $e) {
                Log::channel('cron')->error("Notification media {$provider} exception", [
                    'error' => $e->getMessage(),
                ]);
                $result = ChannelResult::failure($provider, null, $e->getMessage());
            }

            if ($result->success && $captionPending !== null) {
                $captionPending = null;
            }

            $results[] = $result;

            if ($channel->supportsMediaGroup()) {
                // Telegram mengirim album dalam satu request; tidak perlu jeda.
                continue;
            }

            $this->paceMedia();
        }

        return $results;
    }

    /**
     * Apakah channel mendukung album.
     */
    public function supportsMediaGroup(string $provider): bool
    {
        return $this->channel($provider)->supportsMediaGroup();
    }

    /**
     * Jeda antar media agar pola pengiriman tetap manusiawi.
     */
    private function pace(): void
    {
        $seconds = (int) config('notifications.send_delay_seconds', 3);

        if ($seconds > 0) {
            usleep($seconds * 1_000_000);
        }
    }

    /**
     * Jeda khusus antar media dalam satu laporan.
     *
     * WhatsApp tidak punya endpoint album: satu-satunya cara agar beberapa
     * foto tampil menyatu adalah mengirimnya beruntun. Jeda panjang (mis.
     * NOTIF_SEND_DELAY_SECONDS=3) membuat WhatsApp memperlakukannya sebagai
     * pesan terpisah, jadi media memakai jeda sendiri yang lebih pendek.
     */
    private function paceMedia(): void
    {
        $ms = (int) config('notifications.media.send_delay_ms', 500);

        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    /**
     * Apakah semua provider yang dituju sukses.
     *
     * @param  array<int, ChannelResult>  $results
     */
    public function allSucceeded(array $results): bool
    {
        if ($results === []) {
            return false;
        }

        foreach ($results as $result) {
            if (! $result->success) {
                return false;
            }
        }

        return true;
    }

    /**
     * Daftar provider yang sukses dari sekumpulan hasil.
     *
     * @param  array<int, ChannelResult>  $results
     * @return array<int, string>
     */
    public function succeededProviders(array $results): array
    {
        return array_values(array_map(
            fn (ChannelResult $r) => $r->provider,
            array_filter($results, fn (ChannelResult $r) => $r->success)
        ));
    }
}
