<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Application\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifikasi token Cloudflare Turnstile lewat Siteverify API.
 *
 * Aturan penting:
 * - secret key hanya dibaca dari config (env backend), tidak pernah keluar.
 * - token, code OTP, dan secret tidak pernah ditulis ke log.
 * - token yang sudah lolos verifikasi ditandai di cache agar tidak bisa
 *   dipakai ulang (anti replay), selain proteksi bawaan Cloudflare.
 */
final class CaptchaService
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const REPLAY_CACHE_PREFIX = 'auth.captcha.used.';

    private const MAX_TOKEN_LENGTH = 4096;

    public function isEnabled(): bool
    {
        return (bool) config('services.turnstile.enabled', false);
    }

    /**
     * Mode uji resmi Cloudflare (selalu lolos). Hanya untuk non-production;
     * bila diaktifkan di production, nilainya diabaikan dan dilaporkan.
     */
    public function isTestMode(): bool
    {
        if (! (bool) config('services.turnstile.test_mode', false)) {
            return false;
        }

        if (app()->environment('production')) {
            Log::error('TURNSTILE_TEST_MODE diabaikan karena APP_ENV=production. Kunci uji tidak boleh dipakai di production.');

            return false;
        }

        return true;
    }

    public function siteKey(): string
    {
        if ($this->isTestMode()) {
            return (string) config('services.turnstile.test_sitekey', '');
        }

        return (string) config('services.turnstile.sitekey', '');
    }

    private function secretKey(): string
    {
        if ($this->isTestMode()) {
            return (string) config('services.turnstile.test_secret', '');
        }

        return (string) config('services.turnstile.secret', '');
    }

    /**
     * Action yang dikirim widget untuk konteks tertentu, mis. login OTP.
     */
    public function action(string $key): string
    {
        $actions = (array) config('services.turnstile.actions', []);

        return (string) ($actions[$key] ?? $key);
    }

    public function verify(
        string $token,
        ?string $ipAddress = null,
        ?string $expectedAction = null,
        string|array|null $requestHostnames = null,
    ): CaptchaVerificationResult {
        if (! $this->isEnabled()) {
            return CaptchaVerificationResult::success();
        }

        $token = trim($token);

        if ($token === '') {
            return CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_MISSING);
        }

        if (strlen($token) > self::MAX_TOKEN_LENGTH) {
            return CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_INVALID);
        }

        // Token sekali pakai: tolak percobaan pemakaian ulang yang sudah
        // pernah kita verifikasi (proteksi replay di sisi aplikasi).
        if (Cache::has($this->replayKey($token))) {
            return CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_DUPLICATE);
        }

        $secret = $this->secretKey();

        if ($secret === '') {
            Log::error('CAPTCHA verification skipped: TURNSTILE_SECRET_KEY belum dikonfigurasi.');

            return CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_ERROR);
        }

        try {
            $payload = [
                'secret' => $secret,
                'response' => $token,
            ];

            if ($ipAddress !== null && $ipAddress !== '') {
                $payload['remoteip'] = $ipAddress;
            }

            $response = Http::asForm()
                ->timeout(max(1, (int) config('services.turnstile.timeout', 5)))
                ->retry(1, 100, throw: false)
                ->post(self::VERIFY_URL, $payload);
        } catch (\Throwable $exception) {
            // Exception message tidak memuat token, tetapi tetap kita batasi.
            Log::error('CAPTCHA verification request failed', [
                'exception' => $exception::class,
            ]);

            return CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_ERROR);
        }

        return $this->interpret($response, $token, $expectedAction, $requestHostnames);
    }

    /**
     * @param  string|array<int, string>|null  $requestHostnames
     */
    private function interpret(
        Response $response,
        string $token,
        ?string $expectedAction,
        string|array|null $requestHostnames,
    ): CaptchaVerificationResult {
        if (! $response->successful()) {
            Log::warning('CAPTCHA verification returned non-2xx response', [
                'status' => $response->status(),
            ]);

            return CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_ERROR);
        }

        $data = $response->json();

        if (! is_array($data)) {
            Log::warning('CAPTCHA verification returned malformed payload');

            return CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_ERROR);
        }

        $errorCodes = array_values(array_filter(
            array_map(static fn ($code): string => (string) $code, (array) ($data['error-codes'] ?? []))
        ));

        $hostname = isset($data['hostname']) ? (string) $data['hostname'] : null;
        $action = isset($data['action']) ? (string) $data['action'] : null;

        if (($data['success'] ?? false) !== true) {
            $reason = in_array('timeout-or-duplicate', $errorCodes, true)
                ? CaptchaVerificationResult::REASON_EXPIRED
                : CaptchaVerificationResult::REASON_INVALID;

            if (! empty($errorCodes)) {
                Log::warning('CAPTCHA verification rejected', ['error_codes' => $errorCodes]);
            }

            return CaptchaVerificationResult::failure($reason, $errorCodes, $hostname, $action);
        }

        // Token valid: langsung tandai terpakai agar tidak bisa diulang.
        $this->markConsumed($token);

        $allowedHostnames = $this->isTestMode() ? [] : $this->allowedHostnames($requestHostnames);

        if (! $this->hostnameAllowed($hostname, $allowedHostnames)) {
            Log::warning('CAPTCHA hostname mismatch', [
                'hostname' => $hostname,
                'allowed' => $allowedHostnames,
            ]);

            return CaptchaVerificationResult::failure(
                CaptchaVerificationResult::REASON_HOSTNAME,
                $errorCodes,
                $hostname,
                $action,
            );
        }

        // Cloudflare mengembalikan hostname "example.com" pada kunci uji,
        // sehingga cek hostname & action dilewati saat test mode.
        if (! $this->isTestMode()
            && $expectedAction !== null
            && $action !== null
            && ! hash_equals($expectedAction, $action)) {
            Log::warning('CAPTCHA action mismatch', ['action' => $action]);

            return CaptchaVerificationResult::failure(
                CaptchaVerificationResult::REASON_ACTION,
                $errorCodes,
                $hostname,
                $action,
            );
        }

        return CaptchaVerificationResult::success($hostname, $action, $errorCodes);
    }

    /**
     * Daftar hostname yang boleh muncul pada respons Cloudflare.
     *
     * Bila TURNSTILE_HOSTNAMES diisi, daftar itulah yang dipakai (mendukung
     * wildcard). Bila kosong, dipakai gabungan APP_URL, APP_FRONTEND_URL, host
     * request, dan host Origin/Referer halaman — penting karena di balik proxy
     * atau dev server host request bisa berbeda dengan host halaman
     * (mis. 127.0.0.1 vs localhost).
     *
     * @param  string|array<int, string>|null  $requestHostnames
     * @return array<int, string>
     */
    private function allowedHostnames(string|array|null $requestHostnames): array
    {
        $configured = array_values(array_filter(array_map(
            static fn ($host): string => mb_strtolower(trim((string) $host)),
            (array) config('services.turnstile.hostnames', [])
        )));

        if (! empty($configured)) {
            return array_values(array_unique($configured));
        }

        $hosts = [];

        foreach ([
            config('app.url'),
            config('app.frontend_url'),
            config('services.turnstile.frontend_url'),
        ] as $url) {
            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            $host = parse_url($url, PHP_URL_HOST);

            if (is_string($host) && $host !== '') {
                $hosts[] = mb_strtolower($host);
            }
        }

        // Local development: browser bisa memakai localhost maupun 127.0.0.1.
        if (! app()->environment('production')) {
            $hosts[] = 'localhost';
            $hosts[] = '127.0.0.1';
            $hosts[] = '::1';
        }

        foreach ((array) $requestHostnames as $candidate) {
            $candidate = mb_strtolower(trim((string) $candidate));

            if ($candidate !== '') {
                $hosts[] = $candidate;
            }
        }

        return array_values(array_unique($hosts));
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function hostnameAllowed(?string $hostname, array $allowed): bool
    {
        if (empty($allowed)) {
            // Tidak ada acuan hostname: biarkan validasi ke Cloudflare.
            return true;
        }

        if ($hostname === null || $hostname === '') {
            return true;
        }

        $hostname = mb_strtolower($hostname);

        foreach ($allowed as $candidate) {
            if ($candidate === $hostname) {
                return true;
            }

            if (str_starts_with($candidate, '*.') && str_ends_with($hostname, substr($candidate, 1))) {
                return true;
            }
        }

        return false;
    }

    private function markConsumed(string $token): void
    {
        $ttl = max(60, (int) config('services.turnstile.replay_ttl', 600));

        Cache::put($this->replayKey($token), true, now()->addSeconds($ttl));
    }

    private function replayKey(string $token): string
    {
        return self::REPLAY_CACHE_PREFIX.hash('sha256', $token);
    }
}
