<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Application\Services;

/**
 * Hasil verifikasi token CAPTCHA Cloudflare Turnstile.
 *
 * Objek ini hanya dipakai di backend. `reason` dipakai untuk memilih pesan
 * ramah pengguna; kode error mentah Cloudflare tidak pernah dikirim ke client.
 */
final class CaptchaVerificationResult
{
    public const REASON_DISABLED = 'disabled';
    public const REASON_MISSING = 'missing_token';
    public const REASON_INVALID = 'invalid_token';
    public const REASON_EXPIRED = 'expired_token';
    public const REASON_DUPLICATE = 'duplicate_token';
    public const REASON_HOSTNAME = 'hostname_mismatch';
    public const REASON_ACTION = 'action_mismatch';
    public const REASON_ERROR = 'verification_error';
    public const REASON_RATE_LIMITED = 'rate_limited';

    /**
     * @param  array<int, string>  $errorCodes
     */
    private function __construct(
        public readonly bool $success,
        public readonly string $reason,
        public readonly array $errorCodes = [],
        public readonly ?string $hostname = null,
        public readonly ?string $action = null,
    ) {}

    /**
     * @param  array<int, string>  $errorCodes
     */
    public static function success(?string $hostname = null, ?string $action = null, array $errorCodes = []): self
    {
        return new self(true, 'success', $errorCodes, $hostname, $action);
    }

    /**
     * @param  array<int, string>  $errorCodes
     */
    public static function failure(string $reason, array $errorCodes = [], ?string $hostname = null, ?string $action = null): self
    {
        return new self(false, $reason, $errorCodes, $hostname, $action);
    }

    public function failed(): bool
    {
        return ! $this->success;
    }

    /**
     * Apakah token perlu diulang oleh pengguna (widget harus di-reset).
     */
    public function requiresNewChallenge(): bool
    {
        return in_array($this->reason, [
            self::REASON_EXPIRED,
            self::REASON_DUPLICATE,
            self::REASON_INVALID,
        ], true);
    }

    public function userMessage(): string
    {
        return match ($this->reason) {
            self::REASON_MISSING => 'Silakan selesaikan verifikasi keamanan terlebih dahulu.',
            self::REASON_EXPIRED, self::REASON_DUPLICATE => 'Verifikasi CAPTCHA telah kedaluwarsa. Silakan ulangi verifikasi.',
            self::REASON_HOSTNAME => 'Verifikasi keamanan tidak cocok dengan domain aplikasi. Muat ulang halaman lalu coba lagi.',
            self::REASON_ACTION => 'Verifikasi keamanan tidak sesuai halaman ini. Muat ulang halaman lalu coba lagi.',
            self::REASON_RATE_LIMITED => 'Terlalu banyak percobaan verifikasi keamanan. Silakan coba beberapa saat lagi.',
            self::REASON_ERROR => 'Terjadi kesalahan saat memverifikasi keamanan. Silakan coba kembali.',
            default => 'Verifikasi CAPTCHA gagal. Silakan coba kembali.',
        };
    }
}
