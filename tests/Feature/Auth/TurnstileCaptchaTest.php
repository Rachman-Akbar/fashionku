<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domains\Identity\Auth\Infrastructure\Mail\EmailVerificationMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Verifikasi integrasi Cloudflare Turnstile sebelum OTP dikirim.
 *
 * Semua request ke Cloudflare di-fake; tidak ada network call nyata.
 */
class TurnstileCaptchaTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const SECRET = 'turnstile-test-secret';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.secret' => self::SECRET,
            'services.turnstile.sitekey' => 'turnstile-test-sitekey',
            'services.turnstile.hostnames' => ['localhost'],
            'services.turnstile.timeout' => 2,
            'services.turnstile.test_mode' => false,
            'services.turnstile.replay_ttl' => 600,
        ]);
    }

    private function fakeSiteverify(array $payload, int $status = 200): void
    {
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response($payload, $status),
        ]);
    }

    private function validSiteverifyPayload(array $overrides = []): array
    {
        return array_merge([
            'success' => true,
            'challenge_ts' => now()->toIso8601String(),
            'hostname' => 'localhost',
            'action' => 'otp_request',
            'error-codes' => [],
        ], $overrides);
    }

    private function loginPayload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'captcha-buyer@example.com',
            'password' => 'Secret123!',
            'role' => 'buyer',
        ], $overrides);
    }

    private function makeLoginUser(): void
    {
        $this->makeUser([
            'email' => 'captcha-buyer@example.com',
            'password' => 'Secret123!',
            'is_email_verified' => true,
        ]);
    }

    private function assertNoOtpMailSent(string $email): void
    {
        Mail::assertNotSent(EmailVerificationMail::class, fn ($mail): bool => $mail->hasTo($email));
    }

    public function test_captcha_config_endpoint_only_exposes_public_site_key(): void
    {
        $response = $this->getJson('/api/v1/identity/auth/captcha-config')->assertOk();

        $response->assertJsonPath('enabled', true);
        $response->assertJsonPath('site_key', 'turnstile-test-sitekey');
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
    }

    public function test_otp_request_without_captcha_token_is_rejected(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify($this->validSiteverifyPayload());

        $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('captcha_token');

        $this->assertNoOtpMailSent('captcha-buyer@example.com');
        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'siteverify'));
    }

    public function test_otp_request_with_invalid_captcha_token_is_rejected(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        $response = $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'invalid-token-value',
        ]));

        $response->assertStatus(422)->assertJsonValidationErrors('captcha_token');
        $this->assertStringContainsString('Verifikasi CAPTCHA gagal', $response->getContent());
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        $this->assertNoOtpMailSent('captcha-buyer@example.com');
    }

    public function test_otp_request_with_expired_captcha_token_is_rejected(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['timeout-or-duplicate'],
        ]);

        $response = $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'expired-token-value',
        ]));

        $response->assertStatus(422)->assertJsonValidationErrors('captcha_token');
        $this->assertStringContainsString('kedaluwarsa', $response->getContent());
        $this->assertNoOtpMailSent('captcha-buyer@example.com');
    }

    public function test_captcha_token_cannot_be_reused(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify($this->validSiteverifyPayload());

        $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'one-shot-token',
        ]))->assertStatus(202);

        $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'one-shot-token',
        ]))->assertStatus(422)->assertJsonValidationErrors('captcha_token');
    }

    public function test_valid_captcha_allows_otp_delivery(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify($this->validSiteverifyPayload());

        $response = $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'fresh-valid-token',
        ]));

        $response->assertStatus(202)->assertJsonStructure(['challenge_id', 'email']);
        Mail::assertSent(EmailVerificationMail::class, fn ($mail): bool => $mail->hasTo('captcha-buyer@example.com'));

        Http::assertSent(function (ClientRequest $request): bool {
            if (! str_contains($request->url(), 'siteverify')) {
                return false;
            }

            return $request->method() === 'POST'
                && $request['secret'] === self::SECRET
                && $request['response'] === 'fresh-valid-token';
        });
    }

    public function test_captcha_hostname_mismatch_is_rejected(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify($this->validSiteverifyPayload(['hostname' => 'evil.example.com']));

        $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'wrong-hostname-token',
        ]))->assertStatus(422)->assertJsonValidationErrors('captcha_token');

        $this->assertNoOtpMailSent('captcha-buyer@example.com');
    }

    public function test_captcha_action_mismatch_is_rejected(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify($this->validSiteverifyPayload(['action' => 'unrelated_action']));

        $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'wrong-action-token',
        ]))->assertStatus(422)->assertJsonValidationErrors('captcha_token');

        $this->assertNoOtpMailSent('captcha-buyer@example.com');
    }

    public function test_captcha_accepts_page_hostname_behind_proxy(): void
    {
        // Proxy/dev server bisa mengubah Host request (127.0.0.1) sementara
        // Cloudflare melaporkan host halaman aslinya (localhost).
        config(['services.turnstile.hostnames' => []]);

        $this->makeLoginUser();
        $this->fakeSiteverify($this->validSiteverifyPayload(['hostname' => 'localhost']));

        $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
                'captcha_token' => 'proxied-token',
            ]))
            ->assertStatus(202);
    }

    public function test_captcha_accepts_localhost_when_not_in_production(): void
    {
        config(['services.turnstile.hostnames' => []]);

        $this->makeLoginUser();
        $this->fakeSiteverify($this->validSiteverifyPayload(['hostname' => '127.0.0.1']));

        $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'localhost-token',
        ]))->assertStatus(202);
    }

    public function test_cloudflare_outage_returns_friendly_error(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify(['message' => 'internal cloudflare detail'], 500);

        $response = $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
            'captcha_token' => 'outage-token',
        ]));

        $response->assertStatus(422)->assertJsonValidationErrors('captcha_token');
        $this->assertStringContainsString('Terjadi kesalahan saat memverifikasi keamanan', $response->getContent());
        $this->assertStringNotContainsString('internal cloudflare detail', $response->getContent());
        $this->assertNoOtpMailSent('captcha-buyer@example.com');
    }

    public function test_registration_otp_requires_captcha(): void
    {
        $this->makeRole('buyer');
        $this->fakeSiteverify($this->validSiteverifyPayload());

        $payload = [
            'name' => 'Captcha Reg',
            'email' => 'captcha-reg@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ];

        $this->postJson('/api/v1/identity/auth/register-with-otp', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('captcha_token');

        $this->assertNoOtpMailSent('captcha-reg@example.com');

        $this->postJson('/api/v1/identity/auth/register-with-otp', $payload + [
            'captcha_token' => 'registration-token',
        ])->assertStatus(202);

        Mail::assertSent(EmailVerificationMail::class, fn ($mail): bool => $mail->hasTo('captcha-reg@example.com'));
    }

    public function test_otp_resend_requires_captcha(): void
    {
        $this->fakeSiteverify($this->validSiteverifyPayload());

        $this->postJson('/api/v1/identity/auth/resend-registration-otp', [
            'challenge_id' => '6f1c1f9a-1111-4a11-9d11-111111111111',
        ])->assertStatus(422)->assertJsonValidationErrors('captcha_token');
    }

    public function test_send_verification_code_requires_captcha(): void
    {
        $user = $this->actingAsRole('buyer', ['email' => 'verify-code@example.com']);
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        $this->postJson('/api/v1/identity/auth/send-verification-code', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('captcha_token');

        Mail::assertNotSent(EmailVerificationMail::class, fn ($mail): bool => $mail->hasTo($user->email));
    }

    public function test_password_reset_code_requires_captcha(): void
    {
        $this->makeUser(['email' => 'reset-captcha@example.com']);
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        $this->postJson('/api/v1/identity/auth/send-password-reset-code', [
            'email' => 'reset-captcha@example.com',
            'captcha_token' => 'nope',
        ])->assertStatus(422)->assertJsonValidationErrors('captcha_token');

        $this->assertNoOtpMailSent('reset-captcha@example.com');
    }

    public function test_captcha_is_skipped_when_disabled(): void
    {
        config(['services.turnstile.enabled' => false]);

        $this->makeLoginUser();
        Http::fake();

        $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload())
            ->assertStatus(202);

        Http::assertNothingSent();
    }

    public function test_admin_login_skips_captcha_and_otp(): void
    {
        config(['services.turnstile.skip_for_admin' => true]);

        $this->makeUser([
            'email' => 'admin-login@example.com',
            'password' => 'Secret123!',
            'is_email_verified' => true,
        ], ['admin']);

        Http::fake();

        $response = $this->postJson('/api/v1/identity/auth/password-login', [
            'email' => 'admin-login@example.com',
            'password' => 'Secret123!',
            'role' => 'admin',
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('otp_required', false)
            ->assertJsonPath('active_role', 'admin');

        $this->assertNotEmpty($response->json('access_token'));
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_admin_login_requires_captcha_when_skip_is_disabled(): void
    {
        config(['services.turnstile.skip_for_admin' => false]);

        $this->makeUser([
            'email' => 'admin-strict@example.com',
            'password' => 'Secret123!',
        ], ['admin']);

        $this->postJson('/api/v1/identity/auth/password-login', [
            'email' => 'admin-strict@example.com',
            'password' => 'Secret123!',
            'role' => 'admin',
        ])->assertStatus(422)->assertJsonValidationErrors('captcha_token');
    }

    public function test_buyer_account_cannot_bypass_otp_by_claiming_admin_role(): void
    {
        config(['services.turnstile.skip_for_admin' => true]);

        $this->makeUser([
            'email' => 'buyer-claim@example.com',
            'password' => 'Secret123!',
        ]);

        $this->postJson('/api/v1/identity/auth/password-login', [
            'email' => 'buyer-claim@example.com',
            'password' => 'Secret123!',
            'role' => 'admin',
        ])->assertStatus(422);

        Mail::assertNothingSent();
    }

    public function test_test_mode_uses_official_cloudflare_test_keys(): void
    {
        config(['services.turnstile.test_mode' => true]);

        $this->getJson('/api/v1/identity/auth/captcha-config')
            ->assertOk()
            ->assertJsonPath('site_key', '1x00000000000000000000AA')
            ->assertJsonPath('test_mode', true);

        $this->makeLoginUser();
        $this->fakeSiteverify([
            'success' => true,
            'hostname' => 'example.com',
            'error-codes' => [],
        ]);

        $this->postJson('/api/v1/identity/auth/password-login', [
            'email' => 'captcha-buyer@example.com',
            'password' => 'Secret123!',
            'role' => 'buyer',
            'captcha_token' => 'test-mode-token',
        ])->assertStatus(202);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'siteverify')
            && $request['secret'] === '1x0000000000000000000000000000000AA');
    }

    public function test_test_mode_is_ignored_in_production(): void
    {
        config(['services.turnstile.test_mode' => true]);
        $this->app['env'] = 'production';

        $captcha = app(\App\Domains\Identity\Auth\Application\Services\CaptchaService::class);

        $this->assertFalse($captcha->isTestMode());
        $this->assertSame('turnstile-test-sitekey', $captcha->siteKey());
    }

    public function test_captcha_failures_are_rate_limited_per_ip(): void
    {
        $this->makeLoginUser();
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        $blocked = false;

        for ($i = 0; $i < 12; $i++) {
            $response = $this->postJson('/api/v1/identity/auth/password-login', $this->loginPayload([
                'captcha_token' => 'bad-token-'.$i,
            ]));

            if ($response->status() === 429) {
                $blocked = true;
                break;
            }
        }

        $this->assertTrue($blocked, 'Percobaan OTP/CAPTCHA berulang harus dibatasi per IP.');
        $this->assertNoOtpMailSent('captcha-buyer@example.com');
    }

    public function test_captcha_rule_stops_after_too_many_failures(): void
    {
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        $service = app(\App\Domains\Identity\Auth\Application\Services\CaptchaService::class);
        $failures = [];

        for ($i = 0; $i <= \App\Domains\Identity\Auth\Presentation\Http\Rules\CaptchaRule::MAX_FAILURES_PER_MINUTE; $i++) {
            $rule = new \App\Domains\Identity\Auth\Presentation\Http\Rules\CaptchaRule(
                $service,
                '203.0.113.9',
                'otp_request',
            );

            $rule->validate('captcha_token', 'bad-token-'.$i, function (string $message) use (&$failures): void {
                $failures[] = $message;
            });
        }

        $this->assertTrue(
            collect($failures)->contains(fn (string $message): bool => str_contains($message, 'Terlalu banyak percobaan verifikasi')),
            'Rule CAPTCHA harus menolak setelah batas kegagalan per IP tercapai.',
        );
    }
}
