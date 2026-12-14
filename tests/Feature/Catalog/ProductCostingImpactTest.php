<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Domains\Catalog\Product\Costing\Application\Services\ProductCostingService;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class ProductCostingImpactTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_product_costing_and_variant_price_changes_are_reported(): void
    {
        $this->actingAsSeller();

        $productResponse = $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Produk Laporan HPP',
            'price' => 1000,
        ])->assertOk();
        $productId = (int) ($productResponse->json('data.id') ?? $productResponse->json('id'));
        $variantId = (int) DB::table('product_variants')->where('product_id', $productId)->value('id');

        $materialId = DB::table('raw_materials')->insertGetId([
            'code' => 'RM-HPP-1',
            'name' => 'Bahan Laporan',
            'average_cost' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $costingPath = "/api/v1/catalog/seller/products/{$productId}/costing";
        $this->putJson($costingPath, [
            'materials' => [['raw_material_id' => $materialId, 'quantity' => 2]],
            'labor_cost' => 200,
            'yield_quantity' => 2,
            'margin_percent' => 50,
            'selling_price' => 1200,
        ])->assertOk();

        $this->assertDatabaseHas('product_costing_impacts', [
            'product_id' => $productId,
            'trigger_type' => 'product_costing_change',
            'old_hpp' => 0,
            'new_hpp' => 600,
            'old_selling_price' => 1000,
            'new_selling_price' => 1200,
        ]);

        $this->putJson("/api/v1/catalog/seller/products/{$productId}/costing", [
            'materials' => [['raw_material_id' => $materialId, 'quantity' => 3]],
            'labor_cost' => 200,
            'yield_quantity' => 2,
            'margin_percent' => 50,
            'selling_price' => 1500,
        ])->assertOk();

        $this->assertDatabaseHas('product_costing_impacts', [
            'product_id' => $productId,
            'trigger_type' => 'product_costing_change',
            'old_hpp' => 600,
            'new_hpp' => 850,
            'old_selling_price' => 1200,
            'new_selling_price' => 1500,
        ]);

        $this->putJson("/api/v1/catalog/seller/products/{$productId}", [
            'variants' => [[
                'id' => $variantId,
                'name' => 'Produk Laporan HPP',
                'price' => 1800,
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('product_costing_impacts', [
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'trigger_type' => 'product_price_change',
            'old_selling_price' => 1000,
            'new_selling_price' => 1800,
            'hpp_change_amount' => 0,
        ]);
    }

    public function test_variant_costing_saves_recipe_and_calculates_unit_hpp(): void
    {
        $this->actingAsSeller();

        $productResponse = $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Produk HPP Varian',
            'price' => 1000,
            'variants' => [
                ['name' => 'Small', 'sku' => 'HPP-S', 'price' => 1000],
                ['name' => 'Large', 'sku' => 'HPP-L', 'price' => 1200],
            ],
        ])->assertOk();
        $productId = (int) ($productResponse->json('data.id') ?? $productResponse->json('id'));
        $variantId = (int) DB::table('product_variants')
            ->where('product_id', $productId)
            ->where('sku', 'HPP-S')
            ->value('id');
        $materialId = DB::table('raw_materials')->insertGetId([
            'code' => 'RM-VARIANT-HPP',
            'name' => 'Kain Varian',
            'average_cost' => 250,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $costingPath = "/api/v1/catalog/admin/products/{$productId}/costing/variants";
        $this->putJson($costingPath, [
            'variant_costings' => [[
                'variant_id' => $variantId,
                'materials' => [['raw_material_id' => $materialId, 'quantity' => 1.5]],
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $variantId,
            'raw_material_id' => $materialId,
            'quantity' => 1.5,
            'unit_cost' => 250,
            'total_cost' => 375,
        ]);
        $this->assertEquals(375, (float) DB::table('product_variants')->where('id', $variantId)->value('hpp'));

        $costingResponse = $this->getJson("/api/v1/catalog/admin/products/{$productId}/costing")->assertOk();
        $this->assertEquals(375, (float) $costingResponse->json('data.variant_costings.0.hpp'));
        $this->assertSame($materialId, (int) $costingResponse->json('data.variant_costings.0.materials.0.raw_material_id'));
    }

    public function test_variant_hpp_and_suggested_prices_include_general_costs_and_refresh_with_material_costs(): void
    {
        $this->actingAsSeller();

        $productResponse = $this->postJson('/api/v1/catalog/seller/products', [
            'name' => 'Produk HPP Gabungan',
            'price' => 1000,
            'variants' => [
                ['name' => 'Small', 'sku' => 'HPP-GAB-S', 'price' => 1000],
                ['name' => 'Large', 'sku' => 'HPP-GAB-L', 'price' => 1200],
            ],
        ])->assertOk();
        $productId = (int) ($productResponse->json('data.id') ?? $productResponse->json('id'));
        $variants = DB::table('product_variants')
            ->where('product_id', $productId)
            ->orderBy('id')
            ->get(['id', 'sku']);
        $smallVariantId = (int) $variants->firstWhere('sku', 'HPP-GAB-S')->id;
        $largeVariantId = (int) $variants->firstWhere('sku', 'HPP-GAB-L')->id;
        $generalMaterialId = DB::table('raw_materials')->insertGetId([
            'code' => 'RM-HPP-GENERAL',
            'name' => 'Bahan Umum',
            'average_cost' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantMaterialId = DB::table('raw_materials')->insertGetId([
            'code' => 'RM-HPP-SPECIAL',
            'name' => 'Bahan Khusus',
            'average_cost' => 250,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $costingPath = "/api/v1/catalog/seller/products/{$productId}/costing";
        $generalCosting = [
            'materials' => [['raw_material_id' => $generalMaterialId, 'quantity' => 1]],
            'labor_cost' => 100,
            'yield_quantity' => 2,
            'margin_percent' => 50,
        ];
        $this->putJson($costingPath, $generalCosting)->assertOk();

        $this->putJson("/api/v1/catalog/admin/products/{$productId}/costing/variants", [
            'variant_costings' => [[
                'variant_id' => $smallVariantId,
                'materials' => [['raw_material_id' => $variantMaterialId, 'quantity' => 1.5]],
            ]],
        ])->assertOk();
        $this->assertEquals(475, (float) DB::table('product_variants')->where('id', $smallVariantId)->value('hpp'));
        $this->assertEquals(100, (float) DB::table('product_variants')->where('id', $largeVariantId)->value('hpp'));

        DB::table('product_variants')->whereIn('id', [$smallVariantId, $largeVariantId])->update([
            'price_original' => 1000,
            'price_sale' => 900,
        ]);
        $this->putJson($costingPath, [
            ...$generalCosting,
            'apply_to_variants' => true,
            'variant_selling_prices' => [
                ['variant_id' => $smallVariantId, 'selling_price' => 713],
                ['variant_id' => $largeVariantId, 'selling_price' => 150],
            ],
        ])->assertOk();
        $this->assertDatabaseHas('product_variants', ['id' => $smallVariantId, 'price' => 713]);
        $this->assertDatabaseHas('product_variants', ['id' => $largeVariantId, 'price' => 150]);
        $this->assertDatabaseHas('product_variants', ['id' => $smallVariantId, 'price_original' => null, 'price_sale' => null]);
        $this->assertDatabaseHas('product_variants', ['id' => $largeVariantId, 'price_original' => null, 'price_sale' => null]);

        DB::table('raw_materials')->where('id', $generalMaterialId)->update(['average_cost' => 200]);
        app(ProductCostingService::class)->refreshForRawMaterial($generalMaterialId, null);
        $this->assertEquals(150, (float) DB::table('product_costings')->where('product_id', $productId)->value('hpp'));
        $this->assertEquals(525, (float) DB::table('product_variants')->where('id', $smallVariantId)->value('hpp'));

        DB::table('raw_materials')->where('id', $variantMaterialId)->update(['average_cost' => 300]);
        app(ProductCostingService::class)->refreshForRawMaterial($variantMaterialId, null);
        $this->assertEquals(600, (float) DB::table('product_variants')->where('id', $smallVariantId)->value('hpp'));
    }
}
