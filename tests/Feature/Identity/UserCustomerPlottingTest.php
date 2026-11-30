<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Domains\Identity\User\Domain\Entities\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Plotting pelanggan ↔ user lewat halaman Manajemen User.
 *
 * Admin memilih pelanggan dari dropdown (customer_id), bukan mengetik kode
 * manual. Baris pelanggan pilihan menjadi identitas pelanggan user tersebut
 * dan baris auto-provision lama dilepas agar tetap satu baris per akun.
 */
final class UserCustomerPlottingTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private function makeStandaloneCustomer(string $name, string $email, string $code): int
    {
        return (int) DB::table('seller_customers')->insertGetId([
            'user_id' => null,
            'email' => $email,
            'name' => $name,
            'code' => $code,
            'is_active' => true,
            'note' => 'Pelanggan lama',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_admin_can_plot_customer_to_existing_buyer(): void
    {
        $this->actingAsSeller();

        $buyer = $this->makeUser(['name' => 'Buyer Plot', 'email' => 'buyer.plot@example.test']);
        $lockedCode = 'PLG-'.random_int(1000, 9999);

        DB::table('seller_customers')->insert([
            'user_id' => $buyer->id,
            'email' => 'buyer.plot@example.test',
            'name' => 'Buyer Plot',
            'code' => $lockedCode,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customerId = $this->makeStandaloneCustomer('Pelanggan Manual', 'manual.plot@example.test', 'PLG-MANUAL-1');

        $response = $this->putJson('/api/v1/identity/users/'.$buyer->id, [
            'name' => 'Buyer Plot',
            'email' => 'manual.plot@example.test',
            'role' => 'buyer',
            'customer_id' => $customerId,
        ]);

        $response->assertStatus(200);

        // Baris pelanggan pilihan kini tertaut ke akun buyer.
        $this->assertDatabaseHas('seller_customers', [
            'id' => $customerId,
            'user_id' => $buyer->id,
            'email' => 'manual.plot@example.test',
        ]);

        // Tidak ada baris pelanggan ganda untuk akun yang sama.
        $this->assertSame(1, DB::table('seller_customers')->where('user_id', $buyer->id)->count());

        // Kode pelanggan pilihan tidak berubah (tidak bentrok unique index).
        $this->assertDatabaseHas('seller_customers', ['id' => $customerId, 'code' => 'PLG-MANUAL-1']);

        // Resource pengguna mengekspos id pelanggan agar dropdown terpilih kembali.
        $this->getJson('/api/v1/identity/users/'.$buyer->id)
            ->assertStatus(200)
            ->assertJsonPath('data.customer_id', $customerId)
            ->assertJsonPath('data.kode_pelanggan', 'PLG-MANUAL-1');
    }

    public function test_plotting_requires_admin(): void
    {
        $admin = $this->actingAsSeller();
        $this->makeUser(['name' => 'Admin Lain']);

        $buyer = $this->makeUser(['email' => 'buyer.self@example.test']);
        $customerId = $this->makeStandaloneCustomer('Pelanggan Lain', 'lain@example.test', 'PLG-LAIN-1');

        // Buyer mengubah profilnya sendiri: customer_id harus diabaikan.
        $token = $this->tokenFor($buyer, 'buyer');
        $this->withToken($token);
        $this->app['auth']->forgetGuards();

        $response = $this->putJson('/api/v1/identity/users/'.$buyer->id, [
            'name' => 'Buyer Self',
            'customer_id' => $customerId,
        ]);

        // Bisa 200 (dengan verifikasi) atau 422; yang penting pelanggan tidak
        // ikut tertaut ke akun buyer.
        $this->assertContains($response->status(), [200, 422]);
        $this->assertDatabaseHas('seller_customers', ['id' => $customerId, 'user_id' => null]);
        $this->assertNotNull($admin->id);
    }
}
