<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Domains\Order\Voucher\Domain\Entities\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class VoucherGameTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_buyer_mendapat_satu_voucher_hadiah_per_hari(): void
    {
        $user = $this->makeUser([], ['buyer']);
        Sanctum::actingAs($user, ['access-api', 'active-role:buyer']);

        Voucher::query()->create([
            'code' => 'GAME10',
            'name' => 'Hadiah Game',
            'discount_target' => 'product',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'min_spend' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'usage_limit' => 0,
            'is_active' => true,
        ]);

        $first = $this->postJson('/api/v1/order/vouchers/game/reward');
        $first->assertOk();
        $first->assertJsonPath('data.voucher.code', 'game10');
        $first->assertJsonPath('data.status', 'claimed');

        $this->assertSame(
            1,
            DB::table('user_vouchers')->where('user_id', $user->id)->where('source_type', 'game_match')->count()
        );

        $this->postJson('/api/v1/order/vouchers/game/reward')->assertStatus(422);
    }

    public function test_hadiah_gagal_bila_tidak_ada_voucher_aktif(): void
    {
        $user = $this->makeUser([], ['buyer']);
        Sanctum::actingAs($user, ['access-api', 'active-role:buyer']);

        $this->postJson('/api/v1/order/vouchers/game/reward')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
