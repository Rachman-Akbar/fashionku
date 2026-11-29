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

    public function test_product_preview_and_import_reject_more_than_three_data_sheets(): void
    {
        $this->actingAsSeller();
        $sheetNames = [
            'template_produk_umum',
            'template_stok',
            'template_hpp',
            'template_impor',
        ];

        $importResponse = $this->postJson('/api/v1/excel/product/import', [
            'file' => $this->xlsxWithSheets($sheetNames),
        ]);
        $importResponse->assertUnprocessable();
        $importResponse->assertJsonValidationErrors('file');
        $this->assertStringContainsString('maksimal 3 sheet data', $importResponse->json('errors.file.0'));

        $previewResponse = $this->postJson('/api/v1/excel/product/import/preview', [
            'file' => $this->xlsxWithSheets($sheetNames),
        ]);
        $previewResponse->assertUnprocessable();
        $previewResponse->assertJsonValidationErrors('file');
        $this->assertStringContainsString('maksimal 3 sheet data', $previewResponse->json('errors.file.0'));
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
}
