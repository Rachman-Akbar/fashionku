<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Domains\Catalog\Product\Application\UseCases\Product\CreateProductUseCase;
use App\Domains\Catalog\Product\Application\UseCases\Product\UpdateProductUseCase;
use App\Domains\Order\Cart\Infrastructure\Persistence\Models\CartModel;
use App\Domains\Order\Ordering\Application\UseCases\CancelOrderUseCase;
use App\Domains\Order\Ordering\Application\UseCases\CreateOrderUseCase;
use App\Domains\Order\Ordering\Application\UseCases\UpdateOrderStatusUseCase;
use App\Domains\Seller\Stock\Application\Services\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Stok-ledger modern: pesanan men-sewa stok (stock_reserved / stock_preorder)
 * saat checkout, dikomit saat order diproses (stock berkurang), dan dilepas
 * kembali saat order dibatalkan. Kapasitas preorder dibatasi per varian.
 */
class PoStockSplitTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private int $variantId;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $seller = $this->actingAsSeller();

        $product = $this->app->make(CreateProductUseCase::class)->execute([
            'name' => 'Produk Stok PO',
            'price' => 100000,
            'variants' => [
                ['name' => 'Standar', 'price' => 100000, 'po_stock' => 30],
            ],
        ]);

        $variantId = (int) $product->variants()[0]->id();
        $this->variantId = $variantId;
        $this->productId = (int) $product->id();

        $this->app->make(StockMovementService::class)->adjust([
            'variant_id' => $variantId,
            'quantity_delta' => 20,
            'movement_type' => 'inbound',
            'notes' => 'Stok awal untuk tes',
        ]);
    }

    private function buyerWithCartItem(int $quantity, int $userIdPrefix): string
    {
        $buyer = $this->makeUser(['name' => 'Buyer PO '.random_int(1, 99999)]);
        CartModel::query()->create(['user_id' => $buyer->id]);
        $cart = CartModel::query()->where('user_id', $buyer->id)->firstOrFail();
        $cart->items()->create([
            'product_variant_id' => $this->variantId,
            'quantity' => $quantity,
        ]);

        return (string) $buyer->id;
    }

    private function placeOrder(string $userId, int $quantity, string $orderType): int
    {
        $cart = CartModel::query()->where('user_id', $userId)->firstOrFail();
        $cartItemId = (int) $cart->items()->firstOrFail()->id;

        $order = $this->app->make(CreateOrderUseCase::class)->execute(
            userId: $userId,
            addressId: null,
            cartItemIds: [$cartItemId],
            courier: 'ambil_sendiri',
            service: null,
            paymentMethod: 'tunai_toko',
            voucherCode: null,
            orderType: $orderType,
            preorderReleaseAt: $orderType === 'preorder' ? now()->addDays(7)->toDateTimeString() : null,
            scheduledAt: null,
            pickupAt: now()->addDays(2)->toDateTimeString(),
            pickupNote: null,
        );

        return (int) $order->id;
    }

    private function variantRow(): object
    {
        return DB::table('product_variants')->where('id', $this->variantId)->first();
    }

    private function process(int $orderId): void
    {
        $this->app->make(UpdateOrderStatusUseCase::class)->execute($orderId, 'processing');
    }

    private function cancel(int $orderId): void
    {
        $this->app->make(UpdateOrderStatusUseCase::class)->execute($orderId, 'cancelled');
    }

    public function test_placing_normal_order_reserves_regular_stock_without_touching_po_stock(): void
    {
        $buyerId = $this->buyerWithCartItem(5, 1);
        $orderId = $this->placeOrder($buyerId, 5, 'normal');

        $row = $this->variantRow();
        $this->assertSame(20, (int) $row->stock);
        $this->assertSame(5, (int) $row->stock_reserved);
        $this->assertSame(30, (int) $row->po_stock);
        $this->assertGreaterThan(0, $orderId);

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame('reguler', (string) $order->order_type);
        $this->assertFalse((bool) $order->is_preorder);
    }

    public function test_processing_order_commits_regular_stock(): void
    {
        $buyerId = $this->buyerWithCartItem(5, 2);
        $orderId = $this->placeOrder($buyerId, 5, 'normal');

        $this->process($orderId);

        $row = $this->variantRow();
        $this->assertSame(15, (int) $row->stock);
        $this->assertSame(0, (int) $row->stock_reserved);
        $this->assertSame(30, (int) $row->po_stock);
        $this->assertSame(45, (int) $row->stock + (int) $row->po_stock);
    }

    public function test_preorder_order_reserves_regular_stock_when_available(): void
    {
        $buyerId = $this->buyerWithCartItem(10, 3);
        $orderId = $this->placeOrder($buyerId, 10, 'preorder');

        $row = $this->variantRow();
        $this->assertSame(20, (int) $row->stock);
        $this->assertSame(10, (int) $row->stock_reserved);
        $this->assertSame(30, (int) $row->po_stock);
        $this->assertSame(0, (int) $row->stock_preorder);
        $this->assertGreaterThan(0, $orderId);
    }

    public function test_preorder_exceeding_available_stock_is_rejected(): void
    {
        $buyerId = $this->buyerWithCartItem(999, 4);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stok Produk Stok PO tidak mencukupi. Tersedia 20 unit. Kurangi jumlah pesanan.');

        $this->placeOrder($buyerId, 999, 'preorder');
    }

    public function test_auto_preorder_when_stock_empty_uses_preorder_dimension(): void
    {
        $this->app->make(StockMovementService::class)->adjust([
            'variant_id' => $this->variantId,
            'quantity_delta' => -20,
            'movement_type' => 'adjustment',
            'notes' => 'Stok dikosongkan untuk tes preorder otomatis',
        ]);

        DB::table('product_variants')->where('id', $this->variantId)->update(['preorder_limit' => 20]);

        $buyerId = $this->buyerWithCartItem(5, 5);
        $orderId = $this->placeOrder($buyerId, 5, 'normal');

        $row = $this->variantRow();
        $this->assertSame(0, (int) $row->stock);
        $this->assertSame(0, (int) $row->stock_reserved);
        $this->assertSame(5, (int) $row->stock_preorder);
        $this->assertSame(30, (int) $row->po_stock);

        $orderType = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame('reguler', (string) $orderType->order_type);
        $this->assertTrue((bool) $orderType->is_preorder);
    }

    public function test_cancelling_pending_order_releases_the_reservation(): void
    {
        $buyerId = $this->buyerWithCartItem(5, 6);
        $orderId = $this->placeOrder($buyerId, 5, 'normal');

        $this->cancel($orderId);

        $row = $this->variantRow();
        $this->assertSame(20, (int) $row->stock);
        $this->assertSame(0, (int) $row->stock_reserved);
        $this->assertSame(30, (int) $row->po_stock);
    }

    public function test_cancelling_committed_order_restores_regular_stock(): void
    {
        $buyerId = $this->buyerWithCartItem(5, 7);
        $orderId = $this->placeOrder($buyerId, 5, 'normal');

        $this->process($orderId);
        $this->cancel($orderId);

        $row = $this->variantRow();
        $this->assertSame(20, (int) $row->stock);
        $this->assertSame(0, (int) $row->stock_reserved);
        $this->assertSame(30, (int) $row->po_stock);
    }

    public function test_cancelling_preorder_releases_auto_preorder_commitment(): void
    {
        $this->app->make(StockMovementService::class)->adjust([
            'variant_id' => $this->variantId,
            'quantity_delta' => -20,
            'movement_type' => 'adjustment',
            'notes' => 'Stok dikosongkan untuk tes pembatalan preorder',
        ]);

        DB::table('product_variants')->where('id', $this->variantId)->update(['preorder_limit' => 20]);

        $buyerId = $this->buyerWithCartItem(5, 8);
        $orderId = $this->placeOrder($buyerId, 5, 'normal');
        $this->assertSame(5, (int) $this->variantRow()->stock_preorder);

        $this->cancel($orderId);

        $row = $this->variantRow();
        $this->assertSame(0, (int) $row->stock_preorder);
        $this->assertSame(0, (int) $row->stock);
    }

    public function test_preorder_limit_applies_to_active_reservations_across_orders(): void
    {
        $this->app->make(StockMovementService::class)->adjust([
            'variant_id' => $this->variantId,
            'quantity_delta' => -20,
            'movement_type' => 'adjustment',
            'notes' => 'Stok dikosongkan untuk tes batas preorder',
        ]);
        DB::table('product_variants')->where('id', $this->variantId)->update(['preorder_limit' => 5]);

        $firstBuyerId = $this->buyerWithCartItem(3, 10);
        $this->placeOrder($firstBuyerId, 3, 'normal');
        $this->assertSame(3, (int) $this->variantRow()->stock_preorder);

        $secondBuyerId = $this->buyerWithCartItem(3, 11);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Kapasitas preorder Produk Stok PO tersisa 2 unit.');
        $this->placeOrder($secondBuyerId, 3, 'normal');
    }

    public function test_editing_product_stock_settings_preserves_existing_reservations(): void
    {
        $buyerId = $this->buyerWithCartItem(5, 12);
        $this->placeOrder($buyerId, 5, 'normal');

        $this->app->make(UpdateProductUseCase::class)->execute($this->productId, [
            'name' => 'Produk Stok PO',
            'variants' => [[
                'id' => $this->variantId,
                'sku' => (string) $this->variantRow()->sku,
                'name' => 'Standar',
                'price' => 100000,
                'preorder_limit' => 10,
                'max_order_qty' => 999999,
                'min_stock' => 0,
            ]],
        ]);

        $row = $this->variantRow();
        $this->assertSame(5, (int) $row->stock_reserved);
        $this->assertSame(10, (int) $row->preorder_limit);
    }

    public function test_legacy_cancel_order_use_case_is_consistent(): void
    {
        $buyerId = $this->buyerWithCartItem(5, 9);
        $orderId = $this->placeOrder($buyerId, 5, 'normal');

        $this->app->make(CancelOrderUseCase::class)->execute($orderId);

        $row = $this->variantRow();
        $this->assertSame(20, (int) $row->stock);
        $this->assertSame(0, (int) $row->stock_reserved);
        $this->assertSame(30, (int) $row->po_stock);
    }
}