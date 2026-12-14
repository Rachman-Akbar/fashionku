<?php

declare(strict_types=1);

namespace App\Domains\Shared\Media\Application\Services;

/**
 * Normalisasi nilai gambar yang datang dari UI/Excel menjadi path relatif
 * disk `public`, dan sebaliknya menjadi URL yang bisa dibuka browser.
 *
 * UI mengirim URL hasil unggahan (mis. http://host/storage/marketplace/x.png),
 * sedangkan export Excel butuh path file nyata. Menyimpan path relatif juga
 * membuat data tidak membawa host/port yang bisa berubah antar environment.
 */
final class StoredImagePath
{
    /** Awalan URL publik aplikasi (mis. "/storage/"). */
    private const PUBLIC_PREFIX = 'storage/';

    /**
     * Ubah URL/path gambar menjadi path relatif disk `public`.
     * Mengembalikan null bila nilainya kosong atau bukan gambar tersimpan.
     */
    public static function toStoragePath(mixed $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $raw = rawurldecode($raw);

        if (preg_match('#^https?://#i', $raw) === 1) {
            $path = (string) parse_url($raw, PHP_URL_PATH);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $valueHost = parse_url($raw, PHP_URL_HOST);

            // URL milik host lain yang bukan /storage (mis. CDN) dibiarkan apa
            // adanya supaya gambarnya tidak hilang dari data.
            if ($path === '' || ($valueHost !== $appHost && ! str_contains($path, '/'.self::PUBLIC_PREFIX))) {
                return $raw;
            }
            $raw = $path;
        }

        $raw = ltrim($raw, '/');
        if (str_starts_with($raw, self::PUBLIC_PREFIX)) {
            $raw = substr($raw, strlen(self::PUBLIC_PREFIX));
        }

        return $raw !== '' ? $raw : null;
    }

    /**
     * Daftar path tersimpan dari nilai array gambar (mis. `proof_images`).
     *
     * @return array<int, string>
     */
    public static function toStoragePaths(mixed $values): array
    {
        $values = self::normalizeList($values);

        $paths = [];
        foreach ($values as $value) {
            $path = self::toStoragePath($value);
            if ($path !== null && ! in_array($path, $paths, true)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /** URL publik untuk sebuah path/URL gambar; string kosong bila tak ada. */
    public static function toPublicUrl(mixed $value): string
    {
        $path = trim((string) $value);
        if ($path === '') {
            return '';
        }

        if (preg_match('#^(https?:|data:|blob:)#i', $path) === 1) {
            return $path;
        }

        $path = ltrim($path, '/');
        if (str_starts_with($path, self::PUBLIC_PREFIX)) {
            $path = substr($path, strlen(self::PUBLIC_PREFIX));
        }

        return '/'.self::PUBLIC_PREFIX.$path;
    }

    /**
     * Daftar URL publik dari array gambar tersimpan.
     *
     * @return array<int, string>
     */    public static function toPublicUrls(mixed $values): array
    {
        $values = self::normalizeList($values);

        $urls = [];
        foreach ($values as $value) {
            $url = self::toPublicUrl($value);
            if ($url !== '') {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    /**
     * Nilai gambar bisa berupa array, JSON array (mis. hasil DB::table),
     * string tunggal, atau kosong.
     *
     * @return array<int, mixed>
     */
    private static function normalizeList(mixed $values): array
    {
        if (is_array($values)) {
            return $values;
        }

        if (is_string($values)) {
            $trimmed = trim($values);
            if ($trimmed === '') {
                return [];
            }

            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);

                return is_array($decoded) ? $decoded : [];
            }

            return [$trimmed];
        }

        return $values === null ? [] : [$values];
    }
}
