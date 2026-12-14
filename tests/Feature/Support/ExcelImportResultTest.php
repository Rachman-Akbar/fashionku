<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Domains\Catalog\Product\Application\Excel\ProductTemplateExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Hasil import harus SELALU berupa JSON berisi jumlah berhasil/gagal.
 *
 * Sebelumnya backend membalas file .xlsx (BinaryFileResponse) saat ada baris
 * gagal, sehingga UI tidak bisa membaca jumlahnya dan selalu menampilkan 0.
 */
class ExcelImportResultTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private function xlsx(array $rows, string $sheetName = 'Sheet1'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetName);

        foreach ($rows as $index => $row) {
            foreach (array_values($row) as $column => $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($column + 1).($index + 1), $value);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'import-test-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'import.xlsx', null, null, true);
    }

    private function xlsxWithSheets(array $sheetNames): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle(array_shift($sheetNames));

        foreach ($sheetNames as $sheetName) {
            $spreadsheet->createSheet()->setTitle($sheetName);
        }

        $path = tempnam(sys_get_temp_dir(), 'import-test-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'import.xlsx', null, null, true);
    }

    public function test_import_with_both_successful_and_failed_rows_reports_real_counts(): void
    {
        $this->actingAsSeller();

        // Satu baris valid, satu baris tanpa nama wajib -> gagal validasi.
        $file = $this->xlsx([
            ['kode_bahan', 'nama', 'satuan', 'stok_awal', 'biaya_satuan'],
            ['RM-TEST-1', 'Bahan Uji Satu', 'kg', 1, 1000],
            ['RM-TEST-2', '', 'kg', 1, 1000],
        ]);

        $response = $this->postJson('/api/v1/excel/raw-material/import', [
            'file' => $file,
            'import_mode' => 'upsert',
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/json');

        $data = $response->json('data');

        $this->assertSame(1, $data['success_count'], 'Baris valid harus terhitung berhasil.');
        $this->assertSame(1, $data['error_count'], 'Baris tidak valid harus terhitung gagal.');
        $this->assertSame(2, $data['total_rows']);
        $this->assertNotEmpty($data['errors'], 'Daftar error baris harus ikut dikirim ke UI.');
        $this->assertArrayHasKey('message', $data['errors'][0]);
        $this->assertNotNull($data['error_file']['download_url'] ?? null, 'File error harus bisa diunduh lewat tautan.');

        // File error harus benar-benar bisa diunduh lewat tautan bertoken.
        $downloadUrl = (string) parse_url($data['error_file']['download_url'], PHP_URL_PATH);
        $download = $this->get($downloadUrl);
        $download->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $download->headers->get('content-type'));
    }

    public function test_import_without_errors_returns_zero_failed_rows(): void
    {
        $this->actingAsSeller();

        $file = $this->xlsx([
            ['kode_bahan', 'nama', 'satuan', 'stok_awal', 'biaya_satuan'],
            ['RM-TEST-9', 'Bahan Uji Sembilan', 'pcs', 0, 2500],
        ]);

        $response = $this->postJson('/api/v1/excel/raw-material/import', [
            'file' => $file,
            'import_mode' => 'upsert',
        ]);

        $response->assertOk();

        $data = $response->json('data');

        $this->assertSame(1, $data['success_count']);
        $this->assertSame(0, $data['error_count']);
        $this->assertSame([], $data['errors']);
    }

    public function test_product_import_reads_only_the_first_sheet_and_ignores_the_rest(): void
    {
        $this->actingAsSeller();
        DB::table('categories')->insert([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Kaos',
            'slug' => 'kaos',
            'full_slug' => 'kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headings = ProductTemplateExport::PRODUCT_HEADINGS;
        $firstRow = array_replace(array_fill_keys($headings, ''), [
            'nama_produk' => 'Produk Sheet Pertama',
            'kategori' => 'Kaos',
            'kode_sku_varian' => 'SKU-SATU',
            'harga' => 100000,
            'aktif' => 'ya',
        ]);
        $secondRow = array_replace(array_fill_keys($headings, ''), [
            'nama_produk' => 'Produk Sheet Kedua',
            'kategori' => 'Kaos',
            'kode_sku_varian' => 'SKU-DUA',
            'harga' => 200000,
            'aktif' => 'ya',
        ]);

        $spreadsheet = new Spreadsheet;
        $firstSheet = $spreadsheet->getActiveSheet();
        $firstSheet->setTitle('template_impor');
        $firstSheet->fromArray([$headings, array_values($firstRow)], null, 'A1');
        $secondSheet = $spreadsheet->createSheet();
        $secondSheet->setTitle('template_stok');
        $secondSheet->fromArray([$headings, array_values($secondRow)], null, 'A1');

        $path = tempnam(sys_get_temp_dir(), 'import-first-sheet-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $file = new UploadedFile($path, 'import.xlsx', null, null, true);

        try {
            $response = $this->postJson('/api/v1/excel/product/import', [
                'file' => $file,
            ]);

            $response->assertOk();
            $this->assertSame(0, $response->json('data.error_count'));

            // Hanya data dari sheet pertama yang diimpor; sheet kedua diabaikan.
            $this->assertDatabaseHas('products', ['name' => 'Produk Sheet Pertama']);
            $this->assertDatabaseMissing('products', ['name' => 'Produk Sheet Kedua']);
        } finally {
            @unlink($path);
        }
    }

    public function test_product_import_allows_three_data_sheets_and_ignores_the_guide_sheet(): void
    {
        $this->actingAsSeller();

        $response = $this->postJson('/api/v1/excel/product/import', [
            'file' => $this->xlsxWithSheets([
                'template_produk_umum',
                'template_stok',
                'template_hpp',
                'penjelasan_kolom',
            ]),
        ]);

        $response->assertOk();
        $this->assertSame(0, $response->json('data.total_rows'));
    }

    public function test_product_import_preserves_explicit_sku_and_allows_blank_sku_for_single_variant(): void
    {
        $this->actingAsSeller();
        DB::table('categories')->insert([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Kaos',
            'slug' => 'kaos',
            'full_slug' => 'kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headings = ProductTemplateExport::PRODUCT_HEADINGS;
        $explicitSkuRow = array_replace(array_fill_keys($headings, ''), [
            'nama_produk' => 'Produk SKU Explicit',
            'kategori' => 'Kaos',
            'kode_sku_varian' => 'CUSTOM-SKU-001',
            'nama_varian' => 'Default',
            'harga' => 150000,
            'aktif' => 'ya',
        ]);
        $singleProductRow = array_replace(array_fill_keys($headings, ''), [
            'nama_produk' => 'Product umum',
            'kategori' => 'Kaos',
            'harga' => 100000,
            'aktif' => 'ya',
        ]);

        $createResponse = $this->postJson('/api/v1/excel/product/import', [
            'file' => $this->xlsx([
                $headings,
                array_values($explicitSkuRow),
                array_values($singleProductRow),
            ], 'template_impor'),
            'import_mode' => 'create',
        ]);

        $createResponse->assertOk();
        $this->assertSame(2, $createResponse->json('data.success_count'));
        $this->assertSame(0, $createResponse->json('data.error_count'));
        $this->assertDatabaseHas('products', ['name' => 'Produk SKU Explicit']);
        $this->assertDatabaseHas('products', ['name' => 'Product umum']);
        $this->assertDatabaseHas('product_variants', [
            'sku' => 'CUSTOM-SKU-001',
            'price' => 150000,
        ]);

        $singleVariant = DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.name', 'Product umum')
            ->first(['product_variants.id', 'product_variants.sku']);
        $this->assertNotNull($singleVariant);
        $this->assertNotEmpty($singleVariant->sku);

        $searchResponse = $this->getJson('/api/v1/catalog/seller/products?search=Product umum');
        $searchResponse->assertOk()->assertJsonFragment([
            'name' => 'Product umum',
        ]);

        $singleProductRow['harga'] = 125000;
        $previewResponse = $this->postJson('/api/v1/excel/product/import/preview', [
            'file' => $this->xlsx([
                $headings,
                array_values($singleProductRow),
            ], 'template_impor'),
            'import_mode' => 'update',
        ]);
        $previewResponse->assertOk();
        $this->assertTrue($previewResponse->json('data.preview.0.valid'));

        $updateResponse = $this->postJson('/api/v1/excel/product/import', [
            'file' => $this->xlsx([
                $headings,
                array_values($singleProductRow),
            ], 'template_impor'),
            'import_mode' => 'update',
        ]);

        $updateResponse->assertOk();
        $this->assertSame(1, $updateResponse->json('data.success_count'));
        $this->assertSame(0, $updateResponse->json('data.error_count'));
        $this->assertDatabaseCount('product_variants', 2);
        $this->assertDatabaseHas('product_variants', [
            'id' => $singleVariant->id,
            'sku' => $singleVariant->sku,
            'price' => 125000,
        ]);
    }

    public function test_total_rows_counts_rows_not_materials(): void
    {
        $this->actingAsSeller();
        DB::table('categories')->insert([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Kaos',
            'slug' => 'kaos',
            'full_slug' => 'kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([['BHN-001', 'Bahan Satu'], ['BHN-002', 'Bahan Dua']] as [$code, $name]) {
            DB::table('raw_materials')->insert([
                'code' => $code,
                'name' => $name,
                'average_cost' => 10000,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $headings = ProductTemplateExport::PRODUCT_HEADINGS;
        $rowWithRecipe = array_replace(array_fill_keys($headings, ''), [
            'nama_produk' => 'Produk Resep Majemuk',
            'kategori' => 'Kaos',
            'kode_sku_varian' => 'SKU-RESEP-01',
            'harga' => 120000,
            'aktif' => 'ya',
            'kode_bahan' => 'BHN-001, BHN-002',
            'qty_pakai' => '0.25, 0.05',
        ]);
        $plainRow = array_replace(array_fill_keys($headings, ''), [
            'nama_produk' => 'Produk Biasa',
            'kategori' => 'Kaos',
            'kode_sku_varian' => 'SKU-BIASA-01',
            'harga' => 80000,
            'aktif' => 'ya',
        ]);

        $response = $this->postJson('/api/v1/excel/product/import', [
            'file' => $this->xlsx([$headings, array_values($rowWithRecipe), array_values($plainRow)], 'produk'),
            'import_mode' => 'upsert',
        ]);

        $response->assertOk();
        $this->assertSame(0, $response->json('data.error_count'), json_encode($response->json('data.errors')));
        // 2 baris data = 2, bukan 2 + jumlah bahan.
        $this->assertSame(2, $response->json('data.success_count'));
        $this->assertSame(2, $response->json('data.total_rows'));
    }

    public function test_import_restores_soft_deleted_product_with_same_name(): void
    {
        $this->actingAsSeller();
        DB::table('categories')->insert([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Kaos',
            'slug' => 'kaos',
            'full_slug' => 'kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = (int) DB::table('products')->insertGetId([
            'name' => 'Kaos Polos Basic Combed 30s',
            'slug' => 'kaos-polos-basic-combed-30s',
            'primary_category_id' => DB::table('categories')->where('slug', 'kaos')->value('id'),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('products')->where('id', $productId)->update(['deleted_at' => now()]);

        $headings = ProductTemplateExport::PRODUCT_HEADINGS;
        $row = array_replace(array_fill_keys($headings, ''), [
            'nama_produk' => 'Kaos Polos Basic Combed 30s',
            'kategori' => 'Kaos',
            'kode_sku_varian' => 'SKU-RESTORE-01',
            'harga' => 90000,
            'aktif' => 'ya',
        ]);

        $response = $this->postJson('/api/v1/excel/product/import', [
            'file' => $this->xlsx([$headings, array_values($row)], 'produk'),
            'import_mode' => 'upsert',
        ]);

        $response->assertOk();
        $this->assertSame(0, $response->json('data.error_count'), json_encode($response->json('data.errors')));
        $this->assertDatabaseHas('products', ['id' => $productId, 'name' => 'Kaos Polos Basic Combed 30s']);
        $this->assertNull(DB::table('products')->where('id', $productId)->value('deleted_at'));
    }
}
