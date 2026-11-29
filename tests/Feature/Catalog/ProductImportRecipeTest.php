<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Product\Application\Excel\ProductImport;
use App\Domains\Catalog\Product\Application\Excel\ProductTemplateExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class ProductImportRecipeTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_product_rows_import_multiple_materials_from_semicolon_separated_cells(): void
    {
        $categoryId = $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $import = new ProductImport;
        $import->importProductRows(collect([
            new Collection([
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
        $this->assertDatabaseCount('product_materials', 0);
        $this->assertDatabaseHas('product_variants', ['id' => $variantId, 'hpp' => 35]);
    }

    public function test_product_rows_import_recipe_materials_on_separate_rows_for_the_same_variant(): void
    {
        $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $import = new ProductImport;
        $baseRow = [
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
            'nama_produk' => 'Produk Dengan HPP',
            'kategori' => 'Pakaian',
        ];
        $import->importProductRows(collect([
            new Collection([
                ...$baseRow,
                'kode_sku_varian' => 'SKU-COSTING-1',
                'harga' => 60,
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
                'kode_bahan' => 'RM-1',
                'qty_pakai' => 0.22,
            ]),
        ]));

        $productId = (int) DB::table('products')->where('name', 'Produk Dengan HPP')->value('id');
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
        $this->assertDatabaseHas('product_variants', ['id' => $firstVariantId, 'hpp' => 235, 'price' => 353]);
        $this->assertDatabaseHas('product_variants', ['id' => $secondVariantId, 'hpp' => 57, 'price' => 86]);
    }

    public function test_product_row_with_unpaired_inline_recipe_is_reported_without_importing_materials(): void
    {
        $this->createCategory();
        $this->createMaterial('RM-1', 'Bahan Satu', 100);
        $this->createMaterial('RM-2', 'Bahan Dua', 200);

        $import = new ProductImport;
        $import->importProductRows(collect([
            new Collection([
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
        $this->assertDatabaseHas('products', ['name' => 'Produk Resep Tidak Cocok']);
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

        $productId = (int) DB::table('products')->where('name', 'Produk Lengkap')->value('id');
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
            'price_original' => null,
            'price_sale' => null,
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
            $data['nama_produk'] = 'Produk Gambar';
            $data['kategori'] = 'Pakaian';
            $data['kode_sku_varian'] = 'SKU-IMAGE';
            $galleryData = [...$data, 'kode_sku_varian' => 'SKU-IMAGE-2'];
            $spreadsheet = new Spreadsheet;
            // Import hanya membaca sheet pertama, jadi sheet data (template_impor)
            // harus menjadi sheet pertama pada workbook.
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('template_impor');
            $sheet->fromArray([
                ProductTemplateExport::PRODUCT_HEADINGS,
                array_values($data),
                array_values($galleryData),
            ], null, 'A1');

            $legacySheet = $spreadsheet->createSheet();
            $legacySheet->setTitle('template_produk_umum');
            $legacySheet->fromArray([ProductTemplateExport::PRODUCT_UMUM_HEADINGS], null, 'A1');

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
            $this->assertCount(0, $loadedSpreadsheet->getSheetByName('template_produk_umum')->getDrawingCollection());
            $this->assertCount(2, $loadedSpreadsheet->getSheetByName('template_impor')->getDrawingCollection());

            $import = new ProductImport;
            $import->selectImportSheets(['template_produk_umum', 'template_impor']);
            Excel::import($import, $workbookPath);

            $this->assertArrayHasKey('B2', $import->drawingsByCoordinate);
            $this->assertArrayHasKey('B3', $import->drawingsByCoordinate);
            $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
            $product = DB::table('products')->where('name', 'Produk Gambar')->first();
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

    public function test_product_image_anchored_next_to_the_image_cell_is_still_imported(): void
    {
        $this->createCategory();
        Storage::fake('public');

        $temporaryImage = tempnam(sys_get_temp_dir(), 'product-offset-image-');
        $temporaryWorkbook = tempnam(sys_get_temp_dir(), 'product-offset-workbook-');
        $imagePath = $temporaryImage.'.png';
        $workbookPath = $temporaryWorkbook.'.xlsx';
        rename($temporaryImage, $imagePath);
        rename($temporaryWorkbook, $workbookPath);

        try {
            $image = imagecreatetruecolor(2, 2);
            imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
            imagepng($image, $imagePath);
            imagedestroy($image);

            $row = array_fill_keys(ProductTemplateExport::PRODUCT_HEADINGS, '');
            $row['nama_produk'] = 'Produk Gambar Geser';
            $row['kategori'] = 'Pakaian';
            $row['kode_sku_varian'] = 'SKU-IMG-GESER';

            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('template_impor');
            $sheet->fromArray([
                ProductTemplateExport::PRODUCT_HEADINGS,
                array_values($row),
            ], null, 'A1');

            // Gambar ditempel bergeser ke kolom C, bukan tepat di kolom gambar (B).
            $drawing = new Drawing;
            $drawing->setName('Gambar Geser');
            $drawing->setPath($imagePath);
            $drawing->setCoordinates('C2');
            $drawing->setWorksheet($sheet);
            (new Xlsx($spreadsheet))->save($workbookPath);

            $import = new ProductImport;
            $import->selectImportSheets(['template_impor']);
            $import->setWorkbookPath($workbookPath);
            Excel::import($import, $workbookPath);

            $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
            $product = DB::table('products')->where('name', 'Produk Gambar Geser')->first();
            $this->assertNotNull($product?->thumbnail);
            Storage::disk('public')->assertExists($product->thumbnail);
        } finally {
            @unlink($imagePath);
            @unlink($workbookPath);
        }
    }

    public function test_product_image_import_works_through_excel_upload_endpoint(): void
    {
        $this->actingAsSeller();
        $this->createCategory();
        Storage::fake('public');

        $temporaryImage = tempnam(sys_get_temp_dir(), 'product-upload-image-');
        $temporaryWorkbook = tempnam(sys_get_temp_dir(), 'product-upload-workbook-');
        $imagePath = $temporaryImage.'.png';
        $workbookPath = $temporaryWorkbook.'.xlsx';
        rename($temporaryImage, $imagePath);
        rename($temporaryWorkbook, $workbookPath);

        try {
            $image = imagecreatetruecolor(2, 2);
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagepng($image, $imagePath);
            imagedestroy($image);

            $row = array_fill_keys(ProductTemplateExport::PRODUCT_HEADINGS, '');
            $row['nama_produk'] = 'Produk Gambar Upload';
            $row['kategori'] = 'Pakaian';
            $row['kode_sku_varian'] = 'SKU-IMAGE-UPLOAD';

            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('template_impor');
            $sheet->fromArray([
                ProductTemplateExport::PRODUCT_HEADINGS,
                array_values($row),
            ], null, 'A1');

            $drawing = new Drawing;
            $drawing->setName('Gambar Produk Upload');
            $drawing->setPath($imagePath);
            $drawing->setCoordinates('B2');
            $drawing->setWorksheet($sheet);
            (new Xlsx($spreadsheet))->save($workbookPath);

            $response = $this->postJson('/api/v1/excel/product/import', [
                'file' => new UploadedFile($workbookPath, 'product-image.xlsx', null, null, true),
                'import_mode' => 'create',
            ]);

            $response->assertOk();
            $this->assertSame(1, $response->json('data.success_count'), json_encode($response->json('data.errors')));
            $this->assertSame(0, $response->json('data.error_count'));

            $product = DB::table('products')->where('name', 'Produk Gambar Upload')->first();
            $this->assertNotNull($product?->thumbnail);
            Storage::disk('public')->assertExists($product->thumbnail);
            $this->assertDatabaseHas('product_images', [
                'product_id' => $product->id,
                'url' => $product->thumbnail,
                'is_primary' => true,
            ]);
        } finally {
            @unlink($imagePath);
            @unlink($workbookPath);
        }
    }

    public function test_product_image_place_in_cell_import_works_through_excel_upload_endpoint(): void
    {
        $this->actingAsSeller();
        $this->createCategory();
        Storage::fake('public');

        $temporaryImage = tempnam(sys_get_temp_dir(), 'product-cell-image-');
        $temporaryWorkbook = tempnam(sys_get_temp_dir(), 'product-cell-workbook-');
        $imagePath = $temporaryImage.'.png';
        $workbookPath = $temporaryWorkbook.'.xlsx';
        rename($temporaryImage, $imagePath);
        rename($temporaryWorkbook, $workbookPath);

        try {
            $image = imagecreatetruecolor(2, 2);
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagepng($image, $imagePath);
            imagedestroy($image);

            $row = array_fill_keys(ProductTemplateExport::PRODUCT_HEADINGS, '');
            $row['nama_produk'] = 'Produk Gambar Dalam Sel';
            $row['kategori'] = 'Pakaian';
            $row['kode_sku_varian'] = 'SKU-CELL-IMAGE';

            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('template_impor');
            $sheet->fromArray([
                ProductTemplateExport::PRODUCT_HEADINGS,
                array_values($row),
            ], null, 'A1');
            $sheet->setCellValue('B2', '=_xlfn.DISPIMG("ID_CELL_IMAGE",1)');
            (new Xlsx($spreadsheet))->save($workbookPath);

            $zip = new \ZipArchive;
            $this->assertSame(true, $zip->open($workbookPath));
            $cellImages = <<<'XML'
                <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
                <etc:cellImages xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:etc="http://www.wps.cn/officeDocument/2017/etCustomData">
                    <etc:cellImage><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="ID_CELL_IMAGE"/><xdr:cNvPicPr/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId1"/></xdr:blipFill></xdr:pic></etc:cellImage>
                </etc:cellImages>
                XML;
            $imageRelationships = <<<'XML'
                <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/></Relationships>
                XML;
            $workbookRelationships = $zip->getFromName('xl/_rels/workbook.xml.rels');
            $this->assertIsString($workbookRelationships);
            $workbookRelationships = str_replace(
                '</Relationships>',
                '<Relationship Id="rIdCellImages" Type="http://www.wps.cn/officeDocument/2020/cellImage" Target="cellimages.xml"/></Relationships>',
                $workbookRelationships,
            );
            $this->assertTrue($zip->addFromString('xl/cellimages.xml', $cellImages));
            $this->assertTrue($zip->addFromString('xl/_rels/cellimages.xml.rels', $imageRelationships));
            $this->assertTrue($zip->addFromString('xl/media/image1.png', file_get_contents($imagePath)));
            $this->assertTrue($zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelationships));
            $zip->close();

            $response = $this->postJson('/api/v1/excel/product/import', [
                'file' => new UploadedFile($workbookPath, 'product-cell-image.xlsx', null, null, true),
                'import_mode' => 'create',
            ]);

            $response->assertOk();
            $this->assertSame(1, $response->json('data.success_count'), json_encode($response->json('data.errors')));
            $this->assertSame(0, $response->json('data.error_count'));

            $product = DB::table('products')->where('name', 'Produk Gambar Dalam Sel')->first();
            $this->assertNotNull($product?->thumbnail);
            Storage::disk('public')->assertExists($product->thumbnail);
            $this->assertDatabaseHas('product_images', [
                'product_id' => $product->id,
                'url' => $product->thumbnail,
                'is_primary' => true,
            ]);
        } finally {
            @unlink($imagePath);
            @unlink($workbookPath);
        }
    }

    public function test_create_and_update_modes_enforce_product_and_variant_matching(): void
    {
        $this->createCategory();
        $baseRow = [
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

        $this->assertSame(3, $invalidUpdate->getFailedCount());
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

    public function test_product_image_cell_accepts_storage_path_and_remote_url(): void
    {
        $this->createCategory();
        Storage::fake('public');

        $storedPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/AF/9k1wAAAAAElFTkSuQmCC');
        $remotePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('products/lama.png', $storedPng);
        Http::fake([
            'images.example.com/*' => Http::response($remotePng, 200, ['Content-Type' => 'image/png']),
        ]);

        $import = new ProductImport;
        $import->importProductRows(collect([
            new Collection([
                'nama_produk' => 'Produk Gambar URL',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-IMG-URL',
                'harga' => 1000,
                'gambar' => 'https://images.example.com/foto.png',
            ]),
            new Collection([
                'nama_produk' => 'Produk Gambar URL',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-IMG-PATH',
                'harga' => 1000,
                'gambar' => 'products/lama.png',
            ]),
        ]));

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
        $this->assertSame([], $import->getWarnings());

        $productId = (int) DB::table('products')->where('name', 'Produk Gambar URL')->value('id');
        $images = DB::table('product_images')->where('product_id', $productId)->get();
        $this->assertCount(2, $images);
        foreach ($images as $image) {
            Storage::disk('public')->assertExists($image->url);
        }
        $this->assertSame(1, $images->where('is_primary', true)->count());
    }

    public function test_product_image_cell_with_unreachable_url_keeps_row_and_reports_warning(): void
    {
        $this->createCategory();
        Storage::fake('public');
        Http::fake(['images.example.com/*' => Http::response('', 404)]);

        $import = new ProductImport;
        $import->importProductRows(collect([
            new Collection([
                'nama_produk' => 'Produk Gambar Gagal',
                'kategori' => 'Pakaian',
                'kode_sku_varian' => 'SKU-IMG-GAGAL',
                'harga' => 1000,
                'gambar' => 'https://images.example.com/hilang.png',
            ]),
        ]));

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
        $this->assertDatabaseHas('products', ['name' => 'Produk Gambar Gagal']);
        $this->assertCount(1, $import->getWarnings());
        $this->assertStringContainsString('Gambar tidak dapat diimpor', $import->getWarnings()[0]['message']);
    }

    public function test_variant_rows_are_grouped_into_one_product_by_product_name(): void
    {
        $this->createCategory();

        $import = new ProductImport;
        $import->importProductRows(collect([
            new Collection(['nama_produk' => 'Kaos Grup', 'kategori' => 'Pakaian', 'kode_sku_varian' => 'GRUP-S', 'nama_varian' => 'Small', 'harga' => 1000]),
            new Collection(['nama_produk' => 'Kaos Grup', 'kategori' => 'Pakaian', 'kode_sku_varian' => 'GRUP-M', 'nama_varian' => 'Medium', 'harga' => 1000]),
        ]));

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 2);

        $update = new ProductImport;
        $update->importProductRows(collect([
            new Collection(['nama_produk' => 'Kaos Grup', 'kategori' => 'Pakaian', 'kode_sku_varian' => 'GRUP-L', 'nama_varian' => 'Large', 'harga' => 1250]),
        ]));

        $this->assertSame(0, $update->getFailedCount(), json_encode($update->getErrors()));
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 3);
        $this->assertDatabaseHas('product_variants', ['sku' => 'GRUP-L', 'product_id' => DB::table('products')->where('name', 'Kaos Grup')->value('id')]);
    }
}
