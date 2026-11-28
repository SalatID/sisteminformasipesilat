<?php

namespace App\Services\Notification\Channels;

use App\Services\Notification\ChannelResult;
use App\Services\Notification\Contracts\NotificationChannel;
use App\Services\Notification\Media\MediaItem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppChannel implements NotificationChannel
{
    public function name(): string
    {
        return 'whatsapp';
    }

    public function supportsMentions(): bool
    {
        return true;
    }

    public function supportsMediaGroup(): bool
    {
        // WhatsApp tidak menyediakan album untuk bot; media dikirim berurutan.
        return false;
    }

    /**
     * WhatsApp tidak me-render markdown link, sehingga [label](url) diubah
     * menjadi label: url (atau url saja bila label generik).
     */
    public function formatForWhatsApp(string $text): string
    {
        return preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s\)]+)\)/', '$1: $2', $text);
    }

    /**
     * ChAT ID tujuan efektif. Saat test mode aktif, selalu diarahkan ke
     * NOTIF_TEST_CHAT_ID (chat pribadi) alih-alih grup produksi.
     */
    public function resolveChatId(): ?string
    {
        if ((bool) config('notifications.test_mode', false)) {
            return (string) config('notifications.test_chat_id');
        }

        $chatId = (string) config('notifications.whatsapp.chat_id');

        return $chatId !== '' ? $chatId : null;
    }

    public function send(string $text, array $mentions = []): ChannelResult
    {
        $chatId = $this->resolveChatId();

        if ($chatId === null || $chatId === '') {
            return ChannelResult::failure($this->name(), null, 'WAHA url/session/chat id belum dikonfigurasi.');
        }

        return $this->sendTo($chatId, $text, $mentions);
    }

    /**
     * Kirim ke chat tertentu (mis. membalas di grup tempat balasan admin
     * masuk). Saat test mode aktif, tujuan tetap dialihkan ke
     * NOTIF_TEST_CHAT_ID agar grup produksi tidak terganggu.
     *
     * @param  array<int, string>  $mentions
     */
    public function sendTo(string $chatId, string $text, array $mentions = []): ChannelResult
    {
        [$baseUrl, $apiKey, $session, $error] = $this->connection();

        if ($error !== null) {
            return ChannelResult::failure($this->name(), null, $error);
        }

        $chatId = $this->effectiveChatId($chatId);

        if ($chatId === '') {
            return ChannelResult::failure($this->name(), null, 'WAHA url/session/chat id belum dikonfigurasi.');
        }

        $text = $this->applyTestPrefix($text);
        $text = $this->formatForWhatsApp($text);

        $payload = [
            'session' => $session,
            'chatId' => $chatId,
            'text' => $text,
        ];

        // Field nama yang benar pada WAHA (verified engine NOWEB) adalah `mentions`.
        // Nilai `mentioned`/`mentionIds` diabaikan server dan menghasilkan teks biasa.
        // Hanya dikirim bila ada mention; menjaga payload minimal.
        if ($mentions !== []) {
            $payload['mentions'] = array_values(array_unique($mentions));
        }

        return $this->post(
            "{$baseUrl}/api/sendText",
            $payload,
            $apiKey,
            (int) config('notifications.whatsapp.timeout', 30),
            $chatId,
        );
    }

    /**
     * Kirim satu foto/video. File dikirim sebagai base64 (`file.data`) agar
     * tidak memerlukan URL publik — WAHA berjalan di host terpisah.
     *
     * @param  array<int, string>  $mentions
     */
    public function sendMedia(
        string $path,
        string $kind,
        ?string $caption = null,
        array $mentions = [],
    ): ChannelResult {
        [$baseUrl, $apiKey, $session, $error] = $this->connection();

        if ($error !== null) {
            return ChannelResult::failure($this->name(), null, $error);
        }

        $chatId = $this->effectiveChatId((string) $this->resolveChatId());

        if ($chatId === '') {
            return ChannelResult::failure($this->name(), null, 'WAHA url/session/chat id belum dikonfigurasi.');
        }

        if (! is_file($path)) {
            return ChannelResult::failure($this->name(), null, 'File media tidak ditemukan: '.basename($path));
        }

        $isVideo = $kind === 'video';
        $contents = @file_get_contents($path);

        if ($contents === false) {
            return ChannelResult::failure($this->name(), null, 'Gagal membaca file media.');
        }

        $mime = @mime_content_type($path) ?: ($isVideo ? 'video/mp4' : 'image/jpeg');

        $payload = [
            'session' => $session,
            'chatId' => $chatId,
            'file' => [
                'mimetype' => $mime,
                'filename' => basename($path),
                'data' => base64_encode($contents),
            ],
        ];

        // Field `convert` wajib pada /api/sendVideo.
        if ($isVideo) {
            $payload['convert'] = false;
        }

        if ($caption !== null && $caption !== '') {
            $payload['caption'] = $this->formatForWhatsApp($this->applyTestPrefix($caption));
        }

        if ($mentions !== []) {
            $payload['mentions'] = array_values(array_unique($mentions));
        }

        $endpoint = $isVideo ? '/api/sendVideo' : '/api/sendImage';

        return $this->post(
            "{$baseUrl}{$endpoint}",
            $payload,
            $apiKey,
            (int) config('notifications.media.timeout', 120),
            $chatId,
        );
    }

    /**
     * @param  array<int, MediaItem>  $items
     * @return array<int, ChannelResult>
     */
    public function sendMediaGroup(array $items, ?string $caption = null, array $mentions = []): array
    {
        return [];
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: ?string}
     */
    private function connection(): array
    {
        $baseUrl = rtrim((string) config('notifications.whatsapp.url'), '/');
        $apiKey = (string) config('notifications.whatsapp.api_key');
        $session = (string) config('notifications.whatsapp.session');

        if ($baseUrl === '' || $session === '') {
            return [$baseUrl, $apiKey, $session, 'WAHA url/session/chat id belum dikonfigurasi.'];
        }

        return [$baseUrl, $apiKey, $session, null];
    }

    private function effectiveChatId(string $chatId): string
    {
        if ((bool) config('notifications.test_mode', false)) {
            return (string) config('notifications.test_chat_id');
        }

        return $chatId;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(string $url, array $payload, string $apiKey, int $timeout, string $chatId): ChannelResult
    {
        try {
            $request = Http::timeout($timeout)->acceptJson()->asJson();

            if ($apiKey !== '') {
                $request = $request->withHeaders(['X-Api-Key' => $apiKey]);
            }

            $response = $request->post($url, $payload);

            if ($response->successful()) {
                return ChannelResult::success(
                    $this->name(),
                    $response->status(),
                    (string) (
                        $response->json('key.id')
                        ?? $response->json('id._serialized')
                        ?? $response->json('id')
                        ?? ''
                    )
                );
            }

            $error = mb_substr((string) ($response->json('message') ?? $response->body()), 0, 500);
            Log::channel('cron')->error('WhatsApp send failed', [
                'status' => $response->status(),
                'error' => $error,
                'chat_id' => $chatId,
                'endpoint' => $url,
            ]);

            return ChannelResult::failure($this->name(), $response->status(), $error);
        } catch (Throwable $e) {
            Log::channel('cron')->error('WhatsApp send exception', ['error' => $e->getMessage()]);

            return ChannelResult::failure($this->name(), null, $e->getMessage());
        }
    }

    private function applyTestPrefix(string $text): string
    {
        if (! (bool) config('notifications.test_mode', false)) {
            return $text;
        }

        if (str_starts_with($text, '[TEST]')) {
            return $text;
        }

        return '[TEST] '.$text;
    }
}
