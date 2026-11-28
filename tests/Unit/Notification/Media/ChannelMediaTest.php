<?php

namespace Tests\Unit\Notification\Media;

use App\Services\Notification\Channels\TelegramChannel;
use App\Services\Notification\Channels\WhatsAppChannel;
use App\Services\Notification\Media\MediaItem;
use App\Services\Notification\NotificationManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChannelMediaTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('app/attendance_media_test_channel');
        File::ensureDirectoryExists($this->dir);

        config([
            'notifications.providers' => ['telegram', 'whatsapp'],
            'notifications.test_mode' => false,
            'notifications.test_chat_id' => '6289654157132@c.us',
            'notifications.telegram.bot_token' => 'test-token',
            'notifications.telegram.chat_id' => '-100123',
            'notifications.telegram.timeout' => 5,
            'notifications.whatsapp.url' => 'https://waha.test',
            'notifications.whatsapp.api_key' => 'test-api-key',
            'notifications.whatsapp.session' => 'sessionsmi',
            'notifications.whatsapp.chat_id' => '120363@g.us',
            'notifications.whatsapp.timeout' => 5,
            'notifications.media.timeout' => 5,
            'notifications.media.send_delay_ms' => 0,
            'notifications.send_delay_seconds' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function imageFile(string $name = 'foto.jpg'): string
    {
        $path = $this->dir.'/'.$name;
        file_put_contents($path, base64_decode(self::PNG));

        return $path;
    }

    private function item(string $name, string $kind = 'image'): MediaItem
    {
        return MediaItem::downloaded(
            'https://drive.google.com/open?id=abcdefghijklmn',
            'abcdefghijklmn',
            $kind,
            $kind === 'video' ? 'video/mp4' : 'image/png',
            100,
            $this->imageFile($name),
        );
    }

    /**
     * Laravel mencatat multipart sebagai daftar bagian; ubah ke map nama → isi.
     *
     * @return array<string, string>
     */
    private function multipart(Request $request): array
    {
        $map = [];

        foreach ((array) $request->data() as $part) {
            if (is_array($part) && isset($part['name'])) {
                $map[$part['name']] = (string) ($part['contents'] ?? '');
            }
        }

        return $map;
    }

    public function test_whatsapp_sends_image_as_base64(): void
    {
        Http::fake(['waha.test/*' => Http::response(['id' => 'x'], 200)]);

        $path = $this->imageFile();
        $result = (new WhatsAppChannel)->sendMedia($path, 'image', 'Halo *dunia*', ['628111@c.us']);

        $this->assertTrue($result->success);

        Http::assertSent(function ($request) use ($path) {
            return $request->url() === 'https://waha.test/api/sendImage'
                && $request['session'] === 'sessionsmi'
                && $request['chatId'] === '120363@g.us'
                && $request['file']['mimetype'] === 'image/png'
                && $request['file']['data'] === base64_encode(file_get_contents($path))
                && $request['caption'] === 'Halo *dunia*'
                && $request['mentions'] === ['628111@c.us']
                && ! isset($request['file']['url']);
        });
    }

    public function test_whatsapp_sends_video_with_convert_false(): void
    {
        Http::fake(['waha.test/*' => Http::response(['id' => 'x'], 200)]);

        $path = $this->imageFile('klip.mp4');
        $result = (new WhatsAppChannel)->sendMedia($path, 'video', null);

        $this->assertTrue($result->success);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://waha.test/api/sendVideo'
                && $request['convert'] === false
                && ! isset($request['caption']);
        });
    }

    public function test_whatsapp_media_respects_test_mode(): void
    {
        config(['notifications.test_mode' => true]);
        Http::fake(['waha.test/*' => Http::response(['id' => 'x'], 200)]);

        (new WhatsAppChannel)->sendMedia($this->imageFile(), 'image', 'Laporan');

        Http::assertSent(function ($request) {
            return $request['chatId'] === '6289654157132@c.us'
                && str_starts_with($request['caption'], '[TEST] Laporan');
        });
    }

    public function test_whatsapp_missing_file_fails(): void
    {
        Http::fake(['waha.test/*' => Http::response(['id' => 'x'], 200)]);

        $result = (new WhatsAppChannel)->sendMedia($this->dir.'/tidak-ada.jpg', 'image');

        $this->assertFalse($result->success);
        Http::assertNothingSent();
    }

    public function test_whatsapp_does_not_support_media_group(): void
    {
        $this->assertFalse((new WhatsAppChannel)->supportsMediaGroup());
        $this->assertSame([], (new WhatsAppChannel)->sendMediaGroup([$this->item('a.jpg')]));
    }

    public function test_telegram_sends_photo_multipart(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]], 200)]);

        $result = (new TelegramChannel)->sendMedia($this->imageFile(), 'image', '*Halo*');

        $this->assertTrue($result->success);
        $this->assertSame('9', $result->externalId);

        Http::assertSent(function ($request) {
            $fields = $this->multipart($request);

            return str_contains($request->url(), 'sendPhoto')
                && ($fields['chat_id'] ?? null) === '-100123'
                && ($fields['caption'] ?? null) === '<b>Halo</b>'
                && ($fields['parse_mode'] ?? null) === 'HTML'
                && ($fields['photo'] ?? null) !== '';
        });
    }

    public function test_telegram_media_group_posts_album(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []], 200)]);

        $items = [$this->item('a.jpg'), $this->item('b.jpg')];
        $results = (new TelegramChannel)->sendMediaGroup($items, 'Laporan');

        $this->assertCount(2, $results);
        $this->assertTrue($results[0]->success);

        Http::assertSent(function ($request) {
            $fields = $this->multipart($request);
            $media = json_decode((string) ($fields['media'] ?? '[]'), true);

            return str_contains($request->url(), 'sendMediaGroup')
                && is_array($media)
                && count($media) === 2
                && $media[0]['type'] === 'photo'
                && $media[0]['caption'] === 'Laporan'
                && ! isset($media[1]['caption']);
        });
    }

    public function test_telegram_group_failure_falls_back_to_individual(): void
    {
        Http::fake([
            'api.telegram.org/*/sendMediaGroup' => Http::response(['ok' => false, 'description' => 'nope'], 400),
            'api.telegram.org/*/sendPhoto' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $manager = app(NotificationManager::class);
        $results = $manager->sendMedia('telegram', [$this->item('a.jpg'), $this->item('b.jpg')], 'Laporan');

        $this->assertCount(2, $results);
        $this->assertTrue($manager->allSucceeded($results));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMediaGroup'));
        Http::assertSentCount(3);
    }

    public function test_manager_attaches_caption_only_to_first_success(): void
    {
        Http::fake(['waha.test/*' => Http::response(['id' => 'x'], 200)]);

        $manager = app(NotificationManager::class);
        $results = $manager->sendMedia('whatsapp', [$this->item('a.jpg'), $this->item('b.jpg')], 'Laporan');

        $this->assertCount(2, $results);
        $this->assertTrue($manager->allSucceeded($results));

        $captions = [];
        Http::assertSent(function ($request) use (&$captions) {
            $captions[] = $request['caption'] ?? null;

            return true;
        });

        $this->assertSame(['Laporan', null], $captions);
    }

    public function test_manager_skips_group_for_single_item(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200)]);

        app(NotificationManager::class)->sendMedia('telegram', [$this->item('a.jpg')], 'Laporan');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sendMediaGroup'));
        Http::assertSentCount(1);
    }
}
