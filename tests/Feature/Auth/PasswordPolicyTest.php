<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Kebijakan password: minimal 8 karakter dan wajib kombinasi huruf besar,
 * huruf kecil, angka, serta simbol.
 */
class PasswordPolicyTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function weakPasswords(): array
    {
        return [
            'terlalu pendek' => ['Ab1!', 'minimal 8 karakter'],
            'tanpa huruf besar' => ['secret123!', 'huruf besar'],
            'tanpa huruf kecil' => ['SECRET123!', 'huruf kecil'],
            'tanpa angka' => ['SecretPass!', 'angka'],
            'tanpa simbol' => ['Secret123', 'simbol'],
            'huruf saja' => ['SecretPass', 'angka'],
            'angka saja' => ['12345678', 'huruf besar'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_registration_rejects_weak_password(string $password, string $expectedMessage): void
    {
        $this->makeRole('buyer');

        $response = $this->postJson('/api/v1/identity/auth/password-register', [
            'name' => 'Weak Password',
            'email' => 'weak@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertStringContainsStringIgnoringCase($expectedMessage, (string) $response->getContent());
        $this->assertDatabaseMissing('users', ['email' => 'weak@example.com']);
    }

    public function test_registration_accepts_strong_password(): void
    {
        $this->makeRole('buyer');

        $this->postJson('/api/v1/identity/auth/password-register', [
            'name' => 'Strong Password',
            'email' => 'strong@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ])->assertStatus(201);
    }

    public function test_registration_with_otp_rejects_weak_password(): void
    {
        $this->makeRole('buyer');

        $this->postJson('/api/v1/identity/auth/register-with-otp', [
            'name' => 'Weak OTP',
            'email' => 'weak-otp@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_admin_cannot_create_user_with_weak_password(): void
    {
        $this->actingAsRole('admin');

        $this->postJson('/api/v1/identity/users', [
            'name' => 'Admin Added',
            'email' => 'admin-added-weak@example.com',
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
            'role' => 'buyer',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_password_policy_messages_are_human_readable(): void
    {
        $this->makeRole('buyer');

        $response = $this->postJson('/api/v1/identity/auth/password-register', [
            'name' => 'Messages',
            'email' => 'messages@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ]);

        $response->assertStatus(422);
        $this->assertStringNotContainsString('validation.password', (string) $response->getContent());
    }
}
