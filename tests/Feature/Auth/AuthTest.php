<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domains\Identity\Auth\Infrastructure\Mail\EmailVerificationMail;
use App\Domains\Identity\User\Domain\Entities\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_user_can_register(): void
    {
        $this->makeRole('buyer');

        $response = $this->postJson('/api/v1/identity/auth/password-register', [
            'name' => 'Reg User',
            'email' => 'reg@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure(['access_token', 'api_token', 'token_type']);
        $this->assertDatabaseHas('users', ['email' => 'reg@example.com']);

        $user = User::query()->where('email', 'reg@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('buyer'));
        $this->assertDatabaseHas('seller_customers', ['user_id' => $user->id]);
        $this->assertSame(1, DB::table('seller_customers')->where('user_id', $user->id)->count());
    }

    public function test_admin_created_buyer_gets_exactly_one_customer_record(): void
    {
        $this->actingAsRole('admin');

        $this->postJson('/api/v1/identity/users', [
            'name' => 'Admin Added Buyer',
            'email' => 'admin-added-buyer@example.com',
            'role' => 'buyer',
        ])->assertCreated();

        $user = User::query()->where('email', 'admin-added-buyer@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole('buyer'));
        $this->assertDatabaseHas('seller_customers', ['user_id' => $user->id]);
        $this->assertSame(1, DB::table('seller_customers')->where('user_id', $user->id)->count());
    }

    public function test_register_requires_unique_email(): void
    {
        $this->makeRole('buyer');
        $this->makeUser(['email' => 'dup@example.com']);

        $this->postJson('/api/v1/identity/auth/password-register', [
            'name' => 'Dup',
            'email' => 'dup@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ])->assertStatus(422);
    }

    public function test_user_can_login_and_fetch_me(): void
    {
        Mail::fake();

        $user = $this->makeUser([
            'email' => 'login@example.com',
            'password' => 'Secret123!',
            'is_email_verified' => true,
        ]);

        // Step 1: credentials -> OTP challenge.
        $initiate = $this->postJson('/api/v1/identity/auth/password-login', [
            'email' => 'login@example.com',
            'password' => 'Secret123!',
            'role' => 'buyer',
        ]);

        $initiate->assertStatus(202);
        $challengeId = $initiate->json('challenge_id');
        $this->assertNotEmpty($challengeId);

        $queued = Mail::sent(EmailVerificationMail::class, fn ($mail): bool => $mail->hasTo('login@example.com'));
        $this->assertCount(1, $queued);
        $code = (string) $queued->last()->code;

        // Step 2: OTP -> session token.
        $login = $this->postJson('/api/v1/identity/auth/password-login/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ]);

        $login->assertOk();
        $token = $login->json('api_token') ?? $login->json('access_token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/v1/identity/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'login@example.com');
    }

    public function test_login_rejects_wrong_password(): void
    {
        $this->makeUser(['email' => 'bad@example.com', 'password' => 'Secret123!']);

        $this->postJson('/api/v1/identity/auth/password-login', [
            'email' => 'bad@example.com',
            'password' => 'WrongPass123!',
        ])->assertStatus(422);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/identity/auth/me')->assertStatus(401);
    }
}
