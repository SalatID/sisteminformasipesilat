<?php

namespace Tests\Unit\Notification\Media;

use App\Services\Notification\Media\DriveLinkResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DriveLinkResolverTest extends TestCase
{
    private function resolver(): DriveLinkResolver
    {
        return new DriveLinkResolver;
    }

    public static function validLinks(): array
    {
        $id = '1rC2fdVQcS9SdEHWo8KQSCJdW6u_JTN5E';

        return [
            'open?id=' => ["https://drive.google.com/open?id={$id}", $id],
            'file/d/view' => ["https://drive.google.com/file/d/{$id}/view?usp=sharing", $id],
            'uc?id=' => ["https://drive.google.com/uc?id={$id}&export=download", $id],
            'docs uc?id=' => ["https://docs.google.com/uc?id={$id}", $id],
            'usercontent' => ["https://drive.usercontent.google.com/download?id={$id}&export=download", $id],
            'lh3 /d/' => ["https://lh3.googleusercontent.com/d/{$id}", $id],
            'spasi di tepi' => ["  https://drive.google.com/open?id={$id}  ", $id],
        ];
    }

    #[DataProvider('validLinks')]
    public function test_extracts_file_id(string $url, string $expected): void
    {
        $this->assertSame($expected, $this->resolver()->resolveFileId($url));
    }

    public static function invalidLinks(): array
    {
        $id = '1rC2fdVQcS9SdEHWo8KQSCJdW6u_JTN5E';

        return [
            'kosong' => [''],
            'null' => [null],
            'http bukan https' => ["http://drive.google.com/open?id={$id}"],
            'host asing' => ["https://evil.example.com/open?id={$id}"],
            'host mirip' => ["https://drive.google.com.evil.com/open?id={$id}"],
            'ip literal' => ['https://127.0.0.1/open?id=abcdefghijklm'],
            'tanpa id' => ['https://drive.google.com/file/d/'],
            'id terlalu pendek' => ['https://drive.google.com/open?id=abc'],
            'bukan url' => ['bukan-url-sama-sekali'],
            'javascript' => ['javascript:alert(1)'],
        ];
    }

    #[DataProvider('invalidLinks')]
    public function test_rejects_invalid_links(?string $url): void
    {
        $this->assertNull($this->resolver()->resolveFileId($url));
    }

    public function test_download_url_is_https_uc_endpoint(): void
    {
        $this->assertSame(
            'https://drive.google.com/uc?export=download&id=ABC123',
            $this->resolver()->downloadUrl('ABC123')
        );
    }

    public function test_split_links_trims_dedupes_and_drops_empty(): void
    {
        $links = $this->resolver()->splitLinks(
            ' https://a.test/1.jpg , https://a.test/2.jpg,,https://a.test/1.jpg '
        );

        $this->assertSame(['https://a.test/1.jpg', 'https://a.test/2.jpg'], $links);
    }

    public function test_split_links_handles_null_and_blank(): void
    {
        $this->assertSame([], $this->resolver()->splitLinks(null));
        $this->assertSame([], $this->resolver()->splitLinks('   '));
    }
}
