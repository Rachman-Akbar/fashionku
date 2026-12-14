<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Presentation\Http\Rules;

use App\Domains\Identity\Auth\Application\Services\CaptchaService;
use App\Domains\Identity\Auth\Application\Services\CaptchaVerificationResult;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Validasi token Cloudflare Turnstile di sisi server.
 *
 * Aturan ini TIDAK pernah mempercayai status CAPTCHA dari frontend: token
 * selalu dikirim ulang ke Cloudflare Siteverify oleh CaptchaService.
 */
final class CaptchaRule implements ValidationRule
{
    public const MAX_FAILURES_PER_MINUTE = 10;

    /**
     * @param  array<int, string>|null  $requestHostnames  override hostname
     *         halaman (dipakai di test); null = ambil dari request aktif.
     */
    public function __construct(
        private readonly CaptchaService $captchaService,
        private readonly ?string $ipAddress = null,
        private readonly ?string $action = null,
        private readonly ?array $requestHostnames = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->captchaService->isEnabled()) {
            return;
        }

        $throttleKey = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILURES_PER_MINUTE)) {
            $fail(
                CaptchaVerificationResult::failure(CaptchaVerificationResult::REASON_RATE_LIMITED)->userMessage()
            );

            return;
        }

        $token = is_string($value) ? trim($value) : '';

        $result = $this->captchaService->verify(
            token: $token,
            ipAddress: $this->ipAddress,
            expectedAction: $this->action,
            requestHostnames: $this->requestHostnames ?? $this->hostnamesFromRequest(),
        );

        if ($result->success) {
            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $fail($result->userMessage());
    }

    /**
     * Host halaman yang memuat widget: host request plus Origin/Referer.
     * Di balik proxy atau dev server nilainya bisa berbeda (127.0.0.1 vs
     * localhost), dan Cloudflare melaporkan host halaman aslinya.
     *
     * @return array<int, string>
     */
    private function hostnamesFromRequest(): array
    {
        $request = request();

        if ($request === null) {
            return [];
        }

        $hosts = [(string) $request->getHost()];

        foreach (['origin', 'referer'] as $header) {
            $value = (string) $request->headers->get($header, '');

            if ($value === '') {
                continue;
            }

            $host = parse_url($value, PHP_URL_HOST);

            if (is_string($host) && $host !== '') {
                $hosts[] = $host;
            }
        }

        return array_values(array_filter($hosts));
    }

    private function throttleKey(): string
    {
        return 'auth:captcha-failure:'.sha1((string) ($this->ipAddress ?? 'unknown'));
    }
}
