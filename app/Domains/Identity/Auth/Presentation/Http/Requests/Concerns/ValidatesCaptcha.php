<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Presentation\Http\Requests\Concerns;

use App\Domains\Identity\Auth\Application\Services\CaptchaService;
use App\Domains\Identity\Auth\Presentation\Http\Rules\CaptchaRule;
use Illuminate\Http\Request;

/**
 * Menyediakan aturan CAPTCHA yang konsisten untuk FormRequest maupun
 * controller yang memakai inline validation.
 *
 * Saat TURNSTILE_ENABLED=false (mis. local/CI) aturan tidak ditambahkan
 * sehingga alur lama tetap berjalan.
 */
trait ValidatesCaptcha
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function captchaRules(Request $request, ?string $action = 'otp_request'): array
    {
        $service = app(CaptchaService::class);

        if (! $service->isEnabled()) {
            return [];
        }

        return [
            'captcha_token' => [
                'required',
                'string',
                'max:4096',
                new CaptchaRule(
                    $service,
                    $request->ip(),
                    $action === null ? null : $service->action($action),
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function captchaMessages(): array
    {
        return [
            'captcha_token.required' => 'Silakan selesaikan verifikasi keamanan terlebih dahulu.',
            'captcha_token.string' => 'Verifikasi CAPTCHA gagal. Silakan coba kembali.',
            'captcha_token.max' => 'Verifikasi CAPTCHA gagal. Silakan coba kembali.',
        ];
    }
}
