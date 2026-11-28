<?php

namespace App\Services\Notification\Media;

/**
 * Menerjemahkan link Google Drive (yang diisi pelatih di Google Form) menjadi
 * `drive_file_id`, lalu menyusun URL unduhan langsung.
 *
 * Bentuk link yang ditangani:
 *   https://drive.google.com/open?id=FILE_ID
 *   https://drive.google.com/file/d/FILE_ID/view?usp=sharing
 *   https://drive.google.com/uc?id=FILE_ID&export=download
 *   https://docs.google.com/uc?id=FILE_ID
 *   https://drive.usercontent.google.com/download?id=FILE_ID
 *   https://lh3.googleusercontent.com/d/FILE_ID
 *
 * Keamanan: hanya host di whitelist yang diterima, hanya skema https, dan
 * host berupa IP literal selalu ditolak (mitigasi SSRF).
 */
class DriveLinkResolver
{
    /** Host yang boleh dihubungi untuk mengunduh media. */
    private const ALLOWED_HOSTS = [
        'drive.google.com',
        'docs.google.com',
        'drive.usercontent.google.com',
        'lh3.googleusercontent.com',
    ];

    /** ID Drive: huruf, angka, minus, garis bawah. Panjang wajar 10-100. */
    private const ID_PATTERN = '/^[A-Za-z0-9_-]{10,100}$/';

    /**
     * Ambil `drive_file_id` dari sebuah link. Null bila link tidak sah.
     */
    public function resolveFileId(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'], $parts['scheme'])) {
            return null;
        }

        if (strtolower($parts['scheme']) !== 'https') {
            return null;
        }

        $host = strtolower($parts['host']);

        // Tolak IP literal (IPv4/IPv6) meski seandainya lolos whitelist.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        if (! in_array($host, self::ALLOWED_HOSTS, true)) {
            return null;
        }

        $id = $this->extractFromPath($parts['path'] ?? '')
            ?? $this->extractFromQuery($parts['query'] ?? '');

        return ($id !== null && preg_match(self::ID_PATTERN, $id) === 1) ? $id : null;
    }

    /**
     * URL unduhan langsung untuk sebuah file ID.
     */
    public function downloadUrl(string $fileId): string
    {
        return 'https://drive.google.com/uc?export=download&id='.rawurlencode($fileId);
    }

    /**
     * Pecah string `attendance_image` (dipisah koma) menjadi daftar link unik.
     *
     * @return array<int, string>
     */
    public function splitLinks(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $links = array_map('trim', explode(',', $raw));
        $links = array_values(array_filter($links, fn (string $link) => $link !== ''));

        return array_values(array_unique($links));
    }

    private function extractFromPath(string $path): ?string
    {
        // /file/d/FILE_ID/view
        if (preg_match('#/file/d/([A-Za-z0-9_-]+)#', $path, $m) === 1) {
            return $m[1];
        }

        // /d/FILE_ID (lh3.googleusercontent.com)
        if (preg_match('#/d/([A-Za-z0-9_-]+)#', $path, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    private function extractFromQuery(string $query): ?string
    {
        if ($query === '') {
            return null;
        }

        parse_str($query, $params);

        foreach (['id', 'file_id', 'docid'] as $key) {
            if (isset($params[$key]) && is_string($params[$key]) && $params[$key] !== '') {
                return $params[$key];
            }
        }

        return null;
    }
}
