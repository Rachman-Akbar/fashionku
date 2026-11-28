<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    private function xlsx(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($rows as $index => $row) {
            foreach (array_values($row) as $column => $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($column + 1).($index + 1), $value);
            }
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
}
