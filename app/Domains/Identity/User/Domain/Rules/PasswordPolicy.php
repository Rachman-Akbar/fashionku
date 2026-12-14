<?php

declare(strict_types=1);

namespace App\Domains\Identity\User\Domain\Rules;

use Illuminate\Validation\Rules\Password;

/**
 * Satu-satunya sumber aturan password aplikasi.
 *
 * Password wajib: minimal 8 karakter, kombinasi huruf besar, huruf kecil,
 * angka, dan simbol. Semua alur (registrasi, reset, ganti password, admin
 * membuat user) memakai kelas ini agar tidak ada yang lolos dengan aturan
 * lebih longgar.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;

    public const HINT = 'Minimal 8 karakter, wajib kombinasi huruf besar, huruf kecil, angka, dan simbol.';

    public static function rule(): Password
    {
        return Password::min(self::MIN_LENGTH)
            ->mixedCase()
            ->numbers()
            ->symbols();
    }

    /**
     * Pesan validasi berbahasa Indonesia untuk aturan di atas.
     *
     * @return array<string, string>
     */
    public static function messages(string $attribute = 'password'): array
    {
        return [
            $attribute.'.required' => 'Password wajib diisi.',
            $attribute.'.string' => 'Format password tidak valid.',
            $attribute.'.confirmed' => 'Konfirmasi password tidak cocok.',
            $attribute.'.min' => 'Password minimal '.self::MIN_LENGTH.' karakter.',
            $attribute.'.mixed' => 'Password wajib mengandung huruf besar dan huruf kecil.',
            $attribute.'.numbers' => 'Password wajib mengandung angka.',
            $attribute.'.symbols' => 'Password wajib mengandung simbol (mis. ! @ # $ %).',
        ];
    }
}
