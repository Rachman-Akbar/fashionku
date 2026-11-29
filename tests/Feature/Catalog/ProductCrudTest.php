<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class ProductCrudTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_seller_can_create_update_and_delete_product(): void
    {
        $seller = $this->actingAsSeller();

        $create = $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Kulkas 2 Pintu',
            'brand' => 'Sharp',
            'description' => 'Kulkas hemat energi',
            'price' => 2500000,
            'stock' => 10,
        ]);

        $create->assertOk();
        $id = $create->json('data.id') ?? $create->json('id');
        $this->assertNotNull($id, 'Product id must be returned on create');
        $this->assertSame(1, ProductModel::query()->where('id', $id)->count());

        // Stok awal yang diisi saat membuat produk tercatat sebagai pergerakan
        // stok `opening` agar riwayat stok lengkap sejak saldo pertama.
        $opening = \Illuminate\Support\Facades\DB::table('stock_movements')->where('product_id', $id)->get();
        $this->assertSame(1, $opening->count());
        $this->assertSame(10, (int) $opening->first()->quantity_delta);
        $this->assertSame('opening', (string) $opening->first()->reference_type);

        $update = $this->putJson("/api/v1/catalog/seller/products/{$id}", [
            'name' => 'Kulkas 2 Pintu Updated',
        ]);
        $update->assertOk();
        $this->assertSame('Kulkas 2 Pintu Updated', ProductModel::query()->find($id)->name);

        $this->deleteJson("/api/v1/catalog/seller/products/{$id}")->assertOk();
        $this->assertSoftDeleted('products', ['id' => $id]);
    }

    public function test_public_catalog_lists_published_product(): void
    {
        $seller = $this->actingAsSeller();

        $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Tas Ransel',
            'price' => 150000,
        ])->assertOk();

        $catalog = $this->getJson('/api/v1/catalog/products')
            ->assertOk();

        $names = collect($catalog->json('data.data') ?? $catalog->json('data'))
            ->pluck('name')
            ->all();

        $this->assertContains('Tas Ransel', $names);
    }

    public function test_admin_product_list_loads_variant_stock_fields(): void
    {
        $this->actingAsSeller();

        $this->postJson('/api/v1/catalog/admin/products', [
            'name' => 'Stok Dashboard',
            'price' => 100000,
            'stock' => 3,
        ])->assertOk();

        $this->getJson('/api/v1/catalog/admin/products')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Stok Dashboard']);
    }

    public function test_product_search_finds_imported_product_code(): void
    {
        $this->actingAsSeller();

        $productId = $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Produk Kode Import',
            'price' => 100000,
        ])->assertOk()->json('data.id');

        DB::table('products')->where('id', $productId)->update(['code' => 'PRD-CASE-01']);

        $response = $this->getJson('/api/v1/catalog/seller/products?search=PRD-CASE-01');

        $response->assertOk()->assertJsonFragment([
            'code' => 'PRD-CASE-01',
            'name' => 'Produk Kode Import',
        ]);
    }

    public function test_buyer_cannot_create_product(): void
    {
        $this->actingAsRole('buyer');

        $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Nope',
        ])->assertForbidden();
    }

    public function test_public_catalog_sets_cache_headers(): void
    {
        $seller = $this->actingAsSeller();

        $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Produk Cache',
            'price' => 100000,
        ])->assertOk();

        $this->get('/api/v1/catalog/products')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=60, public')
            ->assertHeader('ETag');

        $this->get('/api/v1/catalog/categories')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=60, public');
    }
}