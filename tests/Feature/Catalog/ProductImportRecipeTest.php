<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Product\Application\Excel\ProductImport;
use App\Domains\Catalog\Product\Application\Excel\ProductTemplateExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProductImportRecipeTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_rows_import_multiple_materials_from_semicolon_separated_cells(): void
    {
        $categoryId = $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $import = new ProductImport;
        $import->importProductRows(collect([
            new Collection([
                'kode_produk' => 'PRD-1',
                'nama_produk' => 'Produk Resep Sebaris',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-1',
                'harga' => 1000,
                'kode_bahan' => 'RM-1; RM-2',
                'qty_pakai' => '0.25; 0.05',
            ]),
        ]));

        $variantId = (int) DB::table('product_variants')->where('sku', 'SKU-1')->value('id');

        $this->assertGreaterThan(0, $categoryId);
        $this->assertSame(0, $import->getFailedCount());
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $variantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-1')->value('id'),
            'quantity' => 0.25,
            'unit_cost' => 100,
            'total_cost' => 25,
        ]);
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $variantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-2')->value('id'),
            'quantity' => 0.05,
            'unit_cost' => 200,
            'total_cost' => 10,
        ]);
        $this->assertDatabaseHas('product_variants', ['id' => $variantId, 'hpp' => 35]);
    }

    public function test_product_rows_import_recipe_materials_on_separate_rows_for_the_same_variant(): void
    {
        $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $import = new ProductImport;
        $baseRow = [
            'kode_produk' => 'PRD-ROWS',
            'nama_produk' => 'Produk Resep Multi Baris',
            'kategori' => 'Pakaian',
            'kode_sku_varian' => 'SKU-ROWS',
            'harga' => 1000,
        ];
        $import->importProductRows(collect([
            new Collection([...$baseRow, 'kode_bahan' => 'RM-1', 'qty_pakai' => 0.25]),
            new Collection([...$baseRow, 'kode_bahan' => 'RM-2', 'qty_pakai' => 0.05]),
        ]));

        $variantId = (int) DB::table('product_variants')->where('sku', 'SKU-ROWS')->value('id');

        $this->assertSame(0, $import->getFailedCount());
        $this->assertDatabaseCount('product_variant_materials', 2);
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $variantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-1')->value('id'),
            'quantity' => 0.25,
        ]);
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $variantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-2')->value('id'),
            'quantity' => 0.05,
        ]);
        $this->assertDatabaseHas('product_variants', ['id' => $variantId, 'hpp' => 35]);
    }

    public function test_import_saves_product_costing_separately_from_variant_recipes_and_applies_suggested_price(): void
    {
        $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $import = new ProductImport;
        $baseRow = [
            'kode_produk' => 'PRD-COSTING',
            'nama_produk' => 'Produk Dengan HPP',
            'kategori' => 'Pakaian',
        ];
        $import->importProductRows(collect([
            new Collection([
                ...$baseRow,
                'kode_sku_varian' => 'SKU-COSTING-1',
                'harga' => 60,
                'harga_normal' => 60,
                'biaya_tenaga_kerja' => 20,
                'biaya_overhead' => 10,
                'biaya_lain' => 5,
                'hasil_jadi' => 2,
                'margin_persen' => 50,
                'terapkan_harga_saran' => 'ya',
                'kode_bahan_hpp' => 'RM-1; RM-2',
                'qty_hpp' => '0.25; 0.05',
                'kode_bahan' => 'RM-2',
                'qty_pakai' => 1,
            ]),
            new Collection([
                ...$baseRow,
                'kode_sku_varian' => 'SKU-COSTING-2',
                'harga' => 70,
                'harga_normal' => 70,
                'kode_bahan' => 'RM-1',
                'qty_pakai' => 0.22,
            ]),
        ]));

        $productId = (int) DB::table('products')->where('code', 'PRD-COSTING')->value('id');
        $firstVariantId = (int) DB::table('product_variants')->where('sku', 'SKU-COSTING-1')->value('id');
        $secondVariantId = (int) DB::table('product_variants')->where('sku', 'SKU-COSTING-2')->value('id');

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
        $this->assertDatabaseHas('product_materials', [
            'product_id' => $productId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-1')->value('id'),
            'quantity' => 0.25,
        ]);
        $this->assertDatabaseHas('product_materials', [
            'product_id' => $productId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-2')->value('id'),
            'quantity' => 0.05,
        ]);
        $this->assertDatabaseHas('product_costings', [
            'product_id' => $productId,
            'material_cost' => 35,
            'labor_cost' => 20,
            'overhead_cost' => 10,
            'other_cost' => 5,
            'yield_quantity' => 2,
            'hpp' => 35,
            'margin_percent' => 50,
            'suggested_price' => 52.5,
            'selling_price' => 52.5,
        ]);
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $firstVariantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-2')->value('id'),
            'quantity' => 1,
        ]);
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $secondVariantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-1')->value('id'),
            'quantity' => 0.22,
        ]);
        $this->assertDatabaseHas('product_variants', ['id' => $firstVariantId, 'price' => 52.5, 'price_sale' => 52.5]);
        $this->assertDatabaseHas('product_variants', ['id' => $secondVariantId, 'price' => 52.5, 'price_sale' => 52.5]);
    }

    public function test_product_row_with_unpaired_inline_recipe_is_reported_without_importing_materials(): void
    {
        $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $import = new ProductImport;
        $import->importProductRows(collect([
            new Collection([
                'kode_produk' => 'PRD-2',
                'nama_produk' => 'Produk Resep Tidak Cocok',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-2',
                'harga' => 1000,
                'kode_bahan' => 'RM-1; RM-2',
                'qty_pakai' => '0.25',
            ]),
        ]));

        $this->assertSame(1, $import->getFailedCount());
        $this->assertStringContainsString('dipisahkan dengan titik koma', $import->getErrors()[0]['error']);
        $this->assertDatabaseHas('products', ['code' => 'PRD-2']);
        $this->assertDatabaseCount('product_variant_materials', 0);
    }

    public function test_skip_mode_does_not_apply_inline_recipe_to_existing_products(): void
    {
        $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $initialImport = new ProductImport;
        $initialImport->importProductRows(collect([
            new Collection([
                'kode_produk' => 'PRD-3',
                'nama_produk' => 'Produk Lewati Duplikat',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-3',
                'harga' => 1000,
                'kode_bahan' => 'RM-1',
                'qty_pakai' => '1',
            ]),
        ]));

        $skipImport = new ProductImport;
        $skipImport->importMode = 'skip';
        $skipImport->importProductRows(collect([
            new Collection([
                'kode_produk' => 'PRD-3',
                'nama_produk' => 'Produk Lewati Duplikat',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-3',
                'harga' => 1000,
                'kode_bahan' => 'RM-2',
                'qty_pakai' => '2',
            ]),
        ]));

        $variantId = (int) DB::table('product_variants')->where('sku', 'SKU-3')->value('id');

        $this->assertSame(1, $skipImport->getSkippedCount());
        $this->assertDatabaseCount('product_variant_materials', 1);
        $this->assertDatabaseHas('product_variant_materials', [
            'variant_id' => $variantId,
            'raw_material_id' => DB::table('raw_materials')->where('code', 'RM-1')->value('id'),
        ]);
    }

    public function test_product_import_saves_general_variant_attribute_and_stock_fields(): void
    {
        $this->createCategory();
        $import = new ProductImport;
        $row = [
            'kode_produk' => 'PRD-FULL',
            'nama_produk' => 'Produk Lengkap',
            'kategori' => 'Pakaian',
            'kode_sku_varian' => 'SKU-FULL',
            'nama_varian' => 'Medium - Biru',
            'atribut_varian' => 'ukuran:medium, warna:biru',
            'atribut_produk' => 'bahan:katun, motif:polos',
            'harga' => 175000,
            'harga_normal' => 200000,
            'harga_promo' => 150000,
            'brand' => 'Fashionku',
            'unit' => 'pcs',
            'deskripsi' => 'Kaos katun premium',
            'aktif' => 'ya',
            'stok_tersedia' => 7,
            'stok_po' => 2,
            'stok_minimum' => 3,
            'maks_pesanan' => 8,
        ];

        $import->importProductRows(collect([new Collection($row)]));

        $productId = (int) DB::table('products')->where('code', 'PRD-FULL')->value('id');
        $variantId = (int) DB::table('product_variants')->where('sku', 'SKU-FULL')->value('id');

        $this->assertSame(0, $import->getFailedCount());
        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'unit' => 'pcs',
            'brand' => 'Fashionku',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('product_variants', [
            'id' => $variantId,
            'name' => 'Medium - Biru',
            'price' => 175000,
            'price_original' => 200000,
            'price_sale' => 150000,
            'stock' => 7,
            'po_stock' => 2,
            'min_stock' => 3,
            'max_order_qty' => 8,
        ]);
        $this->assertDatabaseCount('product_attribute_values', 2);
        $this->assertDatabaseCount('product_variant_values', 2);
        $this->assertDatabaseHas('stock_movements', [
            'variant_id' => $variantId,
            'type' => 'inbound',
            'quantity_delta' => 7,
            'balance_after' => 7,
            'reference_type' => 'opening',
        ]);

        $update = new ProductImport;
        $update->importProductRows(collect([
            new Collection([
                'kode_produk' => 'PRD-FULL',
                'nama_produk' => 'Produk Lengkap',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-FULL',
            ]),
        ]));

        $this->assertSame(0, $update->getFailedCount());
        $this->assertDatabaseHas('product_variants', ['id' => $variantId, 'stock' => 7, 'price' => 175000]);
        $this->assertDatabaseCount('product_attribute_values', 2);
        $this->assertDatabaseCount('product_variant_values', 2);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_embedded_product_image_is_saved_as_primary_and_gallery_image(): void
    {
        $this->createCategory();
        Storage::fake('public');

        $temporaryImage = tempnam(sys_get_temp_dir(), 'product-image-');
        $temporaryGalleryImage = tempnam(sys_get_temp_dir(), 'product-gallery-');
        $temporaryWorkbook = tempnam(sys_get_temp_dir(), 'product-import-');
        $imagePath = $temporaryImage.'.png';
        $galleryImagePath = $temporaryGalleryImage.'.png';
        $workbookPath = $temporaryWorkbook.'.xlsx';
        rename($temporaryImage, $imagePath);
        rename($temporaryGalleryImage, $galleryImagePath);
        rename($temporaryWorkbook, $workbookPath);

        try {
            $image = imagecreatetruecolor(2, 2);
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagepng($image, $imagePath);
            imagedestroy($image);
            $galleryImage = imagecreatetruecolor(2, 2);
            imagefill($galleryImage, 0, 0, imagecolorallocate($galleryImage, 255, 0, 0));
            imagepng($galleryImage, $galleryImagePath);
            imagedestroy($galleryImage);

            $data = array_fill_keys(ProductTemplateExport::PRODUCT_HEADINGS, '');
            $data['kode_produk'] = 'PRD-IMAGE';
            $data['nama_produk'] = 'Produk Gambar';
            $data['kategori'] = 'Pakaian';
            $data['kode_sku_varian'] = 'SKU-IMAGE';
            $galleryData = [...$data, 'kode_sku_varian' => 'SKU-IMAGE-2'];
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('template_produk');
            $sheet->fromArray([
                ProductTemplateExport::PRODUCT_HEADINGS,
                array_values($data),
                array_values($galleryData),
            ], null, 'A1');

            $drawing = new Drawing;
            $drawing->setName('Gambar Produk');
            $drawing->setPath($imagePath);
            $drawing->setCoordinates('B2');
            $drawing->setWorksheet($sheet);
            $galleryDrawing = new Drawing;
            $galleryDrawing->setName('Gambar Galeri');
            $galleryDrawing->setPath($galleryImagePath);
            $galleryDrawing->setCoordinates('B3');
            $galleryDrawing->setWorksheet($sheet);
            (new Xlsx($spreadsheet))->save($workbookPath);

            $loadedSpreadsheet = IOFactory::load($workbookPath);
            $this->assertCount(2, $loadedSpreadsheet->getSheetByName('template_produk')->getDrawingCollection());

            $import = new ProductImport;
            Excel::import($import, $workbookPath);

            $this->assertArrayHasKey('B2', $import->drawingsByCoordinate);
            $this->assertArrayHasKey('B3', $import->drawingsByCoordinate);
            $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
            $product = DB::table('products')->where('code', 'PRD-IMAGE')->first();
            $images = DB::table('product_images')->where('product_id', $product->id)->get();
            $primaryImage = $images->firstWhere('is_primary', true);

            $this->assertCount(2, $images);
            $this->assertSame($primaryImage->url, $product->thumbnail);
            $this->assertSame(1, $images->where('is_primary', true)->count());
            foreach ($images as $productImage) {
                Storage::disk('public')->assertExists($productImage->url);
            }
        } finally {
            @unlink($imagePath);
            @unlink($galleryImagePath);
            @unlink($workbookPath);
        }
    }

    public function test_create_and_update_modes_enforce_product_and_variant_matching(): void
    {
        $this->createCategory();
        $baseRow = [
            'kode_produk' => 'PRD-MODES',
            'nama_produk' => 'Produk Mode Import',
            'kategori' => 'Pakaian',
            'harga' => 1000,
        ];
        $create = new ProductImport;
        $create->importMode = 'create';
        $create->importProductRows(collect([
            new Collection([...$baseRow, 'kode_sku_varian' => 'SKU-MODE-S', 'nama_varian' => 'Small']),
            new Collection([...$baseRow, 'kode_sku_varian' => 'SKU-MODE-M', 'nama_varian' => 'Medium']),
        ]));

        $this->assertSame(0, $create->getFailedCount());
        $this->assertSame(2, $create->getImportedCount());
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 2);

        $update = new ProductImport;
        $update->importMode = 'update';
        $update->importProductRows(collect([
            new Collection([...$baseRow, 'kode_sku_varian' => 'SKU-MODE-S', 'harga' => 1500]),
        ]));

        $this->assertSame(0, $update->getFailedCount());
        $this->assertDatabaseHas('product_variants', ['sku' => 'SKU-MODE-S', 'price' => 1500]);

        $invalidUpdate = new ProductImport;
        $invalidUpdate->importMode = 'update';
        $invalidUpdate->importProductRows(collect([
            new Collection([...$baseRow, 'kode_sku_varian' => 'SKU-UNKNOWN']),
        ]));

        $this->assertSame(1, $invalidUpdate->getFailedCount());
        $this->assertDatabaseMissing('product_variants', ['sku' => 'SKU-UNKNOWN']);
    }

    private function createCategory(): int
    {
        return (int) DB::table('categories')->insertGetId([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Pakaian',
            'slug' => 'pakaian',
            'full_slug' => 'pakaian',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createMaterial(string $code, string $name, int $averageCost): void
    {
        DB::table('raw_materials')->insert([
            'code' => $code,
            'name' => $name,
            'average_cost' => $averageCost,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
