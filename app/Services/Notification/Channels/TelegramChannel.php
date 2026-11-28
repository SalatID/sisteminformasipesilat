<?php

namespace App\Services\Notification\Channels;

use App\Services\Notification\ChannelResult;
use App\Services\Notification\Contracts\NotificationChannel;
use App\Services\Notification\Media\MediaItem;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramChannel implements NotificationChannel
{
    public function name(): string
    {
        return 'telegram';
    }

    public function supportsMentions(): bool
    {
        return false;
    }

    public function supportsMediaGroup(): bool
    {
        return true;
    }

    public function send(string $text, array $mentions = []): ChannelResult
    {
        $token = (string) config('notifications.telegram.bot_token');
        $chatId = (string) config('notifications.telegram.chat_id');

        if ($token === '' || $chatId === '') {
            return ChannelResult::failure($this->name(), null, 'Telegram bot token atau chat id belum dikonfigurasi.');
        }

        try {
            $response = Http::timeout((int) config('notifications.telegram.timeout', 20))
                ->acceptJson()
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $this->toTelegramHtml($text),
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]);

            if ($response->successful() && ($response->json('ok') ?? false) === true) {
                return ChannelResult::success(
                    $this->name(),
                    $response->status(),
                    (string) ($response->json('result.message_id') ?? '')
                );
            }

            $error = (string) ($response->json('description') ?? 'Respons Telegram tidak sukses.');
            Log::channel('cron')->error('Telegram send failed', [
                'status' => $response->status(),
                'error' => $error,
            ]);

            return ChannelResult::failure($this->name(), $response->status(), $error);
        } catch (Throwable $e) {
            Log::channel('cron')->error('Telegram send exception', ['error' => $e->getMessage()]);

            return ChannelResult::failure($this->name(), null, $e->getMessage());
        }
    }

    /**
     * Kirim satu foto/video via multipart upload.
     *
     * @param  array<int, string>  $mentions  tidak dipakai (Telegram tidak mendukung mention)
     */
    public function sendMedia(
        string $path,
        string $kind,
        ?string $caption = null,
        array $mentions = [],
    ): ChannelResult {
        $token = (string) config('notifications.telegram.bot_token');
        $chatId = (string) config('notifications.telegram.chat_id');

        if ($token === '' || $chatId === '') {
            return ChannelResult::failure($this->name(), null, 'Telegram bot token atau chat id belum dikonfigurasi.');
        }

        if (! is_file($path)) {
            return ChannelResult::failure($this->name(), null, 'File media tidak ditemukan: '.basename($path));
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            return ChannelResult::failure($this->name(), null, 'Gagal membaca file media.');
        }

        $isVideo = $kind === 'video';
        $endpoint = $isVideo ? 'sendVideo' : 'sendPhoto';
        $field = $isVideo ? 'video' : 'photo';

        $payload = ['chat_id' => $chatId];

        if ($caption !== null && $caption !== '') {
            $payload['caption'] = $this->toTelegramHtml($caption);
            $payload['parse_mode'] = 'HTML';
        }

        if ($isVideo) {
            $payload['supports_streaming'] = true;
        }

        try {
            $response = Http::timeout((int) config('notifications.media.timeout', 120))
                ->acceptJson()
                ->attach($field, $contents, basename($path))
                ->post("https://api.telegram.org/bot{$token}/{$endpoint}", $payload);

            return $this->interpret($response, $endpoint);
        } catch (Throwable $e) {
            Log::channel('cron')->error('Telegram sendMedia exception', ['error' => $e->getMessage()]);

            return ChannelResult::failure($this->name(), null, $e->getMessage());
        }
    }

    /**
     * Kirim album (2-10 media). Bila API menolak, pemanggil akan fallback
     * mengirim satu per satu.
     *
     * @param  array<int, MediaItem>  $items
     * @return array<int, ChannelResult>
     */
    public function sendMediaGroup(array $items, ?string $caption = null, array $mentions = []): array
    {
        $token = (string) config('notifications.telegram.bot_token');
        $chatId = (string) config('notifications.telegram.chat_id');

        if ($token === '' || $chatId === '') {
            return [ChannelResult::failure($this->name(), null, 'Telegram bot token atau chat id belum dikonfigurasi.')];
        }

        $items = array_slice(array_values($items), 0, 10);

        if (count($items) < 2) {
            return [];
        }

        $media = [];
        $request = Http::timeout((int) config('notifications.media.timeout', 120))->acceptJson();

        foreach ($items as $index => $item) {
            if ($item->path === null || ! is_file($item->path)) {
                return [ChannelResult::failure($this->name(), null, 'File media tidak ditemukan.')];
            }

            $contents = @file_get_contents($item->path);

            if ($contents === false) {
                return [ChannelResult::failure($this->name(), null, 'Gagal membaca file media.')];
            }

            $entry = [
                'type' => $item->isVideo() ? 'video' : 'photo',
                'media' => 'attach://file'.$index,
            ];

            if ($index === 0 && $caption !== null && $caption !== '') {
                $entry['caption'] = $this->toTelegramHtml($caption);
                $entry['parse_mode'] = 'HTML';
            }

            if ($item->isVideo()) {
                $entry['supports_streaming'] = true;
            }

            $media[] = $entry;
            $request = $request->attach('file'.$index, $contents, basename($item->path));
        }

        try {
            $response = $request->post("https://api.telegram.org/bot{$token}/sendMediaGroup", [
                'chat_id' => $chatId,
                'media' => json_encode($media),
            ]);

            if ($response->successful() && ($response->json('ok') ?? false) === true) {
                // Satu hasil per item agar penghitungan sukses/gagal konsisten.
                return array_map(
                    fn () => ChannelResult::success($this->name(), $response->status()),
                    $items
                );
            }

            $error = (string) ($response->json('description') ?? 'Respons Telegram tidak sukses.');
            Log::channel('cron')->warning('Telegram sendMediaGroup failed', ['error' => $error]);

            return [ChannelResult::failure($this->name(), $response->status(), $error)];
        } catch (Throwable $e) {
            Log::channel('cron')->error('Telegram sendMediaGroup exception', ['error' => $e->getMessage()]);

            return [ChannelResult::failure($this->name(), null, $e->getMessage())];
        }
    }

    private function interpret(Response $response, string $endpoint): ChannelResult
    {
        if ($response->successful() && ($response->json('ok') ?? false) === true) {
            return ChannelResult::success(
                $this->name(),
                $response->status(),
                (string) ($response->json('result.message_id') ?? '')
            );
        }

        $error = (string) ($response->json('description') ?? 'Respons Telegram tidak sukses.');
        Log::channel('cron')->error('Telegram send failed', [
            'endpoint' => $endpoint,
            'status' => $response->status(),
            'error' => $error,
        ]);

        return ChannelResult::failure($this->name(), $response->status(), $error);
    }

    /**
     * Konversi format teks kanonik (*bold*, _italic_, [teks](url)) menjadi HTML Telegram.
     */
    private function toTelegramHtml(string $text): string
    {
        $escaped = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);

        // [label](url) -> <a href="url">label</a>
        $escaped = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s\)]+)\)/', '<a href="$2">$1</a>', $escaped);

        // *bold* -> <b>bold</b>
        $escaped = preg_replace('/\*([^*\n]+)\*/', '<b>$1</b>', $escaped);

        // _italic_ -> <i>italic</i>
        $escaped = preg_replace('/(?<![\w])_([^_\n]+)_(?![\w])/', '<i>$1</i>', $escaped);

        return $escaped;
    }
}
