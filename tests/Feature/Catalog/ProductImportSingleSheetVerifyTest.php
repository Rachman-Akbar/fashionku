<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Product\Application\Excel\ProductImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductImportSingleSheetVerifyTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_example_single_sheet_import_succeeds(): void
    {
        DB::table('categories')->insert([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Kaos',
            'slug' => 'kaos',
            'full_slug' => 'kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('categories')->insert([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Celana',
            'slug' => 'celana',
            'full_slug' => 'celana',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('raw_materials')->insert([
            'code' => 'BHN-001',
            'name' => 'Bahan Satu',
            'average_cost' => 10000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('raw_materials')->insert([
            'code' => 'BHN-002',
            'name' => 'Bahan Dua',
            'average_cost' => 20000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = [
            ['gambar'=>'','nama_produk'=>'T-Shirt Oversize Heavyweight','kategori'=>'kaos','kode_sku_varian'=>'TSH-OVR-S-BLK','atribut_varian'=>'ukuran:small, warna:hitam','harga'=>79000,'brand'=>'Fashionku','deskripsi'=>'Oversized tee berbahan cotton tebal untuk gaya streetwear.','aktif'=>'ya','kode_bahan'=>'BHN-001','qty_pakai'=>'0.25'],
            ['gambar'=>'','nama_produk'=>'T-Shirt Oversize Heavyweight','kategori'=>'kaos','kode_sku_varian'=>'TSH-OVR-M-BLK','atribut_varian'=>'ukuran:medium, warna:hitam','harga'=>79000,'brand'=>'Fashionku','deskripsi'=>'Oversized tee berbahan cotton tebal untuk gaya streetwear.','aktif'=>'ya','kode_bahan'=>'BHN-002','qty_pakai'=>'0.05'],
        ];

        $import = new ProductImport;
        $import->importProductRows(collect(array_map(fn ($r) => new Collection($r), $rows)));

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
        $this->assertDatabaseHas('products', ['name' => 'T-Shirt Oversize Heavyweight']);
        $variantId = (int) DB::table('product_variants')->where('sku', 'TSH-OVR-S-BLK')->value('id');
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $variantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'BHN-001')->value('id'),
            'quantity' => 0.25,
        ]);
        $this->assertDatabaseHas('product_variants', ['id' => $variantId, 'hpp' => 2500]);
    }
}
