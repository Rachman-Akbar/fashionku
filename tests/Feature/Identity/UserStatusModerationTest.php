<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Perubahan status akun (aktif/nonaktif) dari panel admin.
 *
 * Sebelumnya endpoint update melempar 500 karena template chat moderasi
 * `user.deactivated` / `user.activated` tidak tersedia, sehingga tombol
 * Simpan di halaman Manajemen User terlihat tidak berfungsi walau datanya
 * sudah terlanjur tersimpan.
 */
final class UserStatusModerationTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_admin_can_deactivate_user_and_status_is_persisted(): void
    {
        $this->actingAsSeller();

        $buyer = $this->makeUser(['name' => 'Buyer Status', 'email' => 'buyer.status@example.test']);

        $response = $this->putJson('/api/v1/identity/users/'.$buyer->id, [
            'name' => 'Buyer Status',
            'email' => 'buyer.status@example.test',
            'is_active' => false,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('users', ['id' => $buyer->id, 'is_active' => false]);

        // Pesan moderasi terkirim dengan template yang benar (tanpa placeholder).
        $message = DB::table('chat_messages')->orderByDesc('id')->value('message');
        $this->assertIsString($message);
        $this->assertStringContainsString('dinonaktifkan', (string) $message);
        $this->assertStringNotContainsString('{reason}', (string) $message);
        $this->assertStringNotContainsString('{user_name}', (string) $message);
    }

    public function test_admin_can_reactivate_user(): void
    {
        $this->actingAsSeller();

        $buyer = $this->makeUser([
            'name' => 'Buyer Aktif Lagi',
            'email' => 'buyer.aktif@example.test',
            'is_active' => false,
        ]);

        $response = $this->putJson('/api/v1/identity/users/'.$buyer->id, [
            'name' => 'Buyer Aktif Lagi',
            'email' => 'buyer.aktif@example.test',
            'is_active' => true,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', ['id' => $buyer->id, 'is_active' => true]);
    }

    public function test_user_update_survives_moderation_chat_failure(): void
    {
        $this->actingAsSeller();

        // Template dimatikan: notifikasi chat gagal, tetapi penyimpanan data
        // user tidak boleh ikut gagal.
        config(['moderation_chat.user.deactivated' => null]);

        $buyer = $this->makeUser(['name' => 'Buyer No Chat', 'email' => 'buyer.nochat@example.test']);

        $response = $this->putJson('/api/v1/identity/users/'.$buyer->id, [
            'name' => 'Buyer No Chat',
            'email' => 'buyer.nochat@example.test',
            'is_active' => false,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', ['id' => $buyer->id, 'is_active' => false]);
    }
}
