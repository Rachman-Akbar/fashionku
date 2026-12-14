<?php

declare(strict_types=1);

namespace Tests\Feature\Seller;

use App\Domains\Identity\User\Domain\Entities\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Endpoint /api/v1/seller/customers — CRUD daftar pelanggan toko.
 * Pelanggan terdiri dari buyer yang pernah bertransaksi dan pelanggan manual.
 */
class SellerCustomerTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = $this->actingAsSeller();
        $this->grantSellerPermissions(['orders.view']);
    }

    private function grantSellerPermissions(array $names): void
    {
        $roleId = DB::table('roles')->where('name', 'admin')->whereNull('deleted_at')->value('id');
        $now = now();

        foreach ($names as $name) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => $name,
                'description' => $name,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('role_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function makeOrderForBuyer(string $userId, float $total = 100000, string $status = 'completed'): void
    {
        $orderId = (int) DB::table('orders')->insertGetId([
            'order_number' => 'CUS-'.Str::upper(Str::random(6)),
            'user_id' => $userId,
            'status' => $status,
            'payment_status' => 'paid',
            'payment_method' => 'midtrans',
            'shipping_address' => 'Penerima - 0812 - Alamat',
            'total_amount' => $total,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sub_orders')->insert([
            'order_id' => $orderId,
            'sub_order_number' => 'CUS-SUB-'.Str::upper(Str::random(6)),
            'total_items_price' => $total,
            'shipping_cost' => 0,
            'courier' => 'jne',
            'destination_id' => 'MANUAL-X',
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_seller_can_list_customers_from_transactions(): void
    {
        $buyer = $this->makeUser(['name' => 'Pembeli Aktif']);
        $this->makeOrderForBuyer($buyer->id, 250000, 'completed');

        $response = $this->getJson('/api/v1/seller/customers?per_page=20');

        $response->assertStatus(200)->assertJsonPath('success', true);
        // `id` adalah id baris pelanggan; user buyer tertaut ada di `user_id`.
        $row = collect($response->json('data'))->first(fn (array $row) => $row['user_id'] === $buyer->id);
        $this->assertNotNull($row);
        $this->assertSame('Pembeli Aktif', $row['name']);
        $this->assertSame(1, $row['orders_count']);
        $this->assertEqualsWithDelta(250000.0, (float) $row['total_spent'], 0.01);
        $this->assertFalse($row['is_manual']);
    }

    public function test_seller_can_create_manual_customer(): void
    {
        $response = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Pelanggan Manual',
            'email' => 'manual@example.test',
            'is_active' => true,
        ]);

        $response->assertStatus(201)->assertJsonPath('success', true);
        $customerId = $response->json('data.id');
        $userId = $response->json('data.user_id');

        $this->assertNotNull($userId);
        $this->assertDatabaseHas('users', ['id' => $userId, 'email' => 'manual@example.test', 'name' => 'Pelanggan Manual']);
        $this->assertDatabaseHas('seller_customers', ['id' => $customerId, 'user_id' => $userId]);

        $user = User::query()->find($userId);
        $this->assertTrue($user->hasRole('buyer'));

        $list = $this->getJson('/api/v1/seller/customers');
        $row = collect($list->json('data'))->first(fn (array $row) => $row['id'] === $customerId);
        $this->assertNotNull($row);
        $this->assertTrue($row['is_manual']);
        $this->assertSame(0, $row['orders_count']);
    }

    public function test_seller_can_update_customer_profile(): void
    {
        $created = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Awal',
            'email' => 'awal@example.test',
        ])->json('data.id');

        $response = $this->patchJson('/api/v1/seller/customers/'.$created, [
            'name' => 'Nama Baru',
            'email' => 'baru@example.test',
            'is_active' => false,
        ]);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $response->assertJsonPath('data.name', 'Nama Baru');
        $response->assertJsonPath('data.email', 'baru@example.test');
        $response->assertJsonPath('data.is_active', false);
    }

    public function test_seller_can_delete_customer(): void
    {
        $created = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Hapus Saya',
            'email' => 'hapus@example.test',
        ])->json('data');

        $response = $this->deleteJson('/api/v1/seller/customers/'.$created['id']);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSoftDeleted('users', ['id' => $created['user_id']]);
        $this->assertDatabaseMissing('seller_customers', ['id' => $created['id']]);

        $list = $this->getJson('/api/v1/seller/customers')->json('data');
        $this->assertEmpty(collect($list)->first(fn (array $row) => $row['id'] === $created['id']));
    }

    public function test_create_customer_links_existing_buyer_by_email(): void
    {
        // Skenario (d): pelanggan baru ditautkan ke user buyer yang sudah ada
        // berdasarkan kecocokan email (bukan membuat akun kedua).
        $existing = $this->makeUser(['email' => 'buyer.lama@example.test', 'name' => 'Buyer Lama']);

        $response = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Buyer Lama',
            'email' => $existing->email,
        ]);

        $response->assertStatus(201)->assertJsonPath('success', true);
        $this->assertSame($existing->id, $response->json('data.user_id'));
        $this->assertDatabaseHas('seller_customers', ['user_id' => $existing->id, 'email' => $existing->email]);
        $this->assertSame(1, User::query()->where('email', $existing->email)->count());
    }

    public function test_create_customer_rejects_non_buyer_email(): void
    {
        // User non-buyer tidak boleh memiliki data pelanggan.
        $admin = $this->makeUser(['email' => 'admin.toko@example.test'], ['admin']);

        $this->postJson('/api/v1/seller/customers', [
            'name' => 'Admin Toko',
            'email' => $admin->email,
        ])->assertStatus(422);

        $this->assertDatabaseMissing('seller_customers', ['user_id' => $admin->id]);
    }

    public function test_create_customer_without_account(): void
    {
        // Skenario (e): pelanggan berdiri sendiri tanpa akun user.
        $response = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Pelanggan Tanpa Akun',
            'email' => 'tanpa.akun@example.test',
            'account' => 'none',
        ]);

        $response->assertStatus(201)->assertJsonPath('success', true);
        $this->assertNull($response->json('data.user_id'));
        $this->assertDatabaseMissing('users', ['email' => 'tanpa.akun@example.test']);
        $this->assertDatabaseHas('seller_customers', [
            'id' => $response->json('data.id'),
            'email' => 'tanpa.akun@example.test',
            'user_id' => null,
        ]);
    }

    public function test_create_standalone_customer_without_email_for_finance_counterparty(): void
    {
        $response = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Toko Mitra',
            'phone_number' => '08123456789',
            'account' => 'none',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Toko Mitra')
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.user_id', null)
            ->assertJsonPath('data.phone_number', '08123456789');

        $this->assertDatabaseHas('seller_customers', [
            'id' => $response->json('data.id'),
            'name' => 'Toko Mitra',
            'email' => null,
            'user_id' => null,
        ]);

        $this->patchJson('/api/v1/seller/customers/'.$response->json('data.id'), [
            'name' => 'Toko Mitra Diperbarui',
            'email' => null,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Toko Mitra Diperbarui')
            ->assertJsonPath('data.email', null);
    }

    public function test_seller_can_update_standalone_customer_data(): void
    {
        $created = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Mandiri Awal',
            'email' => 'mandiri.awal@example.test',
            'account' => 'none',
        ])->json('data');

        $response = $this->patchJson('/api/v1/seller/customers/'.$created['id'], [
            'name' => 'Mandiri Baru',
            'email' => 'mandiri.baru@example.test',
            'note' => 'diperbarui',
            'is_active' => false,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Mandiri Baru')
            ->assertJsonPath('data.email', 'mandiri.baru@example.test')
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseMissing('users', ['email' => 'mandiri.baru@example.test']);
    }

    public function test_standalone_customer_is_linked_when_email_matches_buyer(): void
    {
        $buyer = $this->makeUser(['email' => 'calon.taut@example.test', 'name' => 'Calon Taut']);

        $created = $this->postJson('/api/v1/seller/customers', [
            'name' => 'Calon Taut',
            'email' => 'belum.taut@example.test',
            'account' => 'none',
        ])->json('data');

        $response = $this->patchJson('/api/v1/seller/customers/'.$created['id'], [
            'email' => 'calon.taut@example.test',
        ]);

        $response->assertOk();
        $this->assertSame($buyer->id, $response->json('data.user_id'));
        $this->assertDatabaseHas('seller_customers', ['id' => $created['id'], 'user_id' => $buyer->id]);
    }

    public function test_buyer_cannot_mutate_customers(): void
    {
        $this->actingAsRole('buyer');

        $this->postJson('/api/v1/seller/customers', [
            'name' => 'Admin Coba',
            'email' => 'admin@example.test',
        ])->assertStatus(403);

        $this->deleteJson('/api/v1/seller/customers/does-not-matter')->assertStatus(403);
    }

}