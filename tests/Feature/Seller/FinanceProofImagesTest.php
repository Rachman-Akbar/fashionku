<?php

declare(strict_types=1);

namespace Tests\Feature\Seller;

use App\Domains\Seller\Finance\Application\Excel\FinanceExport;
use App\Domains\Seller\Finance\Application\Excel\FinanceImport;
use App\Domains\Seller\Finance\Application\Excel\FinanceTemplateExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Bukti transparansi keuangan: gambar bukti pada transaksi dan pada setiap
 * pembayaran hutang/piutang, plus import/export Excel yang membawa gambar.
 */
class FinanceProofImagesTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsSeller();
        $this->grantPermission('finance.manage');
        Storage::fake('public');
    }

    private function grantPermission(string $name): void
    {
        $roleId = DB::table('roles')->where('name', 'admin')->value('id');
        $now = now();

        $permissionId = DB::table('permissions')->insertGetId([
            'name' => $name,
            'description' => $name,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function storeImage(string $name): string
    {
        $image = imagecreatetruecolor(10, 10);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 200));
        ob_start();
        imagepng($image);
        $contents = (string) ob_get_clean();

        $path = "marketplace/finance-proofs/{$name}";
        Storage::disk('public')->put($path, $contents);

        return $path;
    }

    public function test_transaksi_menyimpan_dan_mengembalikan_bukti_gambar(): void
    {
        $path = $this->storeImage('nota.png');

        $response = $this->postJson('/api/v1/seller/finance', [
            'type' => 'expense',
            'title' => 'Pembelian bahan',
            'amount' => 250000,
            'occurred_at' => now()->toIso8601String(),
            'status' => 'posted',
            // UI mengirim URL unggahan, backend harus menyimpan path relatif.
            'proof_images' => ['/storage/'.$path],
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.proof_images', ['/storage/'.$path]);
        $response->assertJsonPath('data.proof_image_count', 1);

        $this->assertDatabaseHas('financial_transactions', [
            'id' => $response->json('data.id'),
            'proof_images' => json_encode([$path]),
        ]);
    }

    public function test_pembayaran_hutang_menyimpan_bukti_di_riwayat(): void
    {
        $proof = $this->storeImage('transfer.png');

        $created = $this->postJson('/api/v1/seller/finance', [
            'type' => 'payable',
            'title' => 'Hutang supplier',
            'amount' => 1000000,
            'occurred_at' => now()->toIso8601String(),
        ])->assertStatus(201);

        $id = $created->json('data.id');

        $this->patchJson("/api/v1/seller/finance/{$id}/payments", [
            'amount' => 400000,
            'payment_method' => 'transfer',
            'proof_images' => ['/storage/'.$proof],
        ])->assertOk()->assertJsonPath('data.outstanding_amount', 600000);

        $history = $this->getJson("/api/v1/seller/finance/{$id}/payments")->assertOk();
        $history->assertJsonPath('data.0.proof_images', ['/storage/'.$proof]);
        $this->assertSame(1, count($history->json('data.0.proof_images')));
    }

    public function test_piutang_dapat_beralih_dari_nasabah_berakun_ke_pelanggan_tanpa_akun(): void
    {
        $account = $this->makeUser(['name' => 'Nasabah Berakun']);
        $created = $this->postJson('/api/v1/seller/finance', [
            'type' => 'receivable',
            'title' => 'Piutang Pelanggan',
            'amount' => 500000,
            'occurred_at' => now()->toIso8601String(),
            'user_id' => $account->id,
        ])->assertCreated();

        $id = $created->json('data.id');
        $this->assertSame($account->id, $created->json('data.user_id'));

        $this->putJson("/api/v1/seller/finance/{$id}", [
            'type' => 'receivable',
            'title' => 'Piutang Pelanggan',
            'amount' => 500000,
            'occurred_at' => now()->toIso8601String(),
            'user_id' => null,
            'metadata' => [
                'counterparty_customer_id' => 42,
                'counterparty_name' => 'Nasabah Tanpa Akun',
                'counterparty_email' => 'tanpa-akun@example.test',
            ],
        ])->assertOk()
            ->assertJsonPath('data.user_id', null)
            ->assertJsonPath('data.counterparty_name', 'Nasabah Tanpa Akun')
            ->assertJsonPath('data.counterparty_email', 'tanpa-akun@example.test');

        $this->assertDatabaseHas('financial_transactions', [
            'id' => $id,
            'user_id' => null,
        ]);
    }

    public function test_bukti_gambar_dibatasi_lima_per_transaksi(): void
    {
        $proof = '/storage/'.$this->storeImage('limit.png');

        $this->postJson('/api/v1/seller/finance', [
            'type' => 'expense',
            'title' => 'Bukti terlalu banyak',
            'amount' => 10000,
            'occurred_at' => now()->toIso8601String(),
            'proof_images' => array_fill(0, 6, $proof),
        ])->assertStatus(422);
    }

    public function test_import_excel_menyimpan_gambar_bukti_dan_menghubungkan_relasi(): void
    {
        $embedded = $this->storeImage('embedded.png');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['bukti_gambar', 'kode_keuangan', 'tanggal', 'kategori', 'tipe', 'judul', 'deskripsi', 'jumlah', 'terbayar', 'status', 'jatuh_tempo', 'tanggal_terbayar', 'kode_referensi', 'pihak_ke', 'aktif'],
            // baris pertama: gambar disematkan di sel
            ['', 'FIN-IMP-001', '2024-11-15', 'penjualan', 'income', 'Penjualan Harian', 'nota kasir', 5000000, 0, 'posted', '', '', '', 'Budi Santoso', 'ya'],
            // baris kedua: nilai sel berisi path gambar yang sudah tersimpan
            ['/storage/'.$embedded, 'FIN-IMP-002', '2024-11-16', 'lainnya', 'receivable', 'Piutang Pelanggan', '', 1500000, 500000, 'partial', '2024-11-30', '', '', 'Ahmad Wijaya', 'ya'],
        ]);

        $drawing = new Drawing;
        $drawing->setPath(Storage::disk('public')->path($embedded));
        $drawing->setCoordinates('A2');
        $drawing->setHeight(40);
        $drawing->setWorksheet($sheet);

        $file = tempnam(sys_get_temp_dir(), 'finance-import').'.xlsx';
        (new Xlsx($spreadsheet))->save($file);

        $import = new FinanceImport;
        $import->setWorkbookPath($file);
        $import->importMode = 'upsert';
        Excel::import($import, $file);

        $this->assertSame(2, $import->getImportedCount(), json_encode($import->getErrors()));
        $this->assertSame(0, $import->getFailedCount());

        $income = DB::table('financial_transactions')->where('reference_number', 'fin-imp-001')->first();
        $this->assertSame('posted', $income->status);
        $this->assertNotEmpty(json_decode((string) $income->proof_images, true));

        $receivable = DB::table('financial_transactions')->where('reference_number', 'fin-imp-002')->first();
        $this->assertSame('partial', $receivable->status);
        $this->assertSame(500000.0, (float) $receivable->paid_amount);
        $this->assertSame([$embedded], json_decode((string) $receivable->proof_images, true));

        // Piutang dengan terbayar awal tetap punya riwayat pembayaran.
        $this->assertSame(1, DB::table('financial_payment_histories')->where('financial_transaction_id', $receivable->id)->count());

        unlink($file);
    }

    public function test_import_membaca_sel_tanggal_excel_dan_menolak_tanggal_rusak(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['kode_keuangan', 'tanggal', 'kategori', 'tipe', 'judul', 'jumlah', 'status'],
            ['FIN-DATE-001', '', 'lainnya', 'payable', 'Hutang tanggal serial', 1000000, 'open'],
            ['FIN-DATE-002', 'bukan-tanggal', 'lainnya', 'expense', 'Tanggal rusak', 100000, 'posted'],
        ]);
        // Sel tanggal asli Excel tersimpan sebagai angka serial, bukan string.
        $sheet->setCellValue('B2', \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new \DateTime('2024-11-15')));
        $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        $file = tempnam(sys_get_temp_dir(), 'finance-dates').'.xlsx';
        (new Xlsx($spreadsheet))->save($file);

        $import = new FinanceImport;
        $import->setWorkbookPath($file);
        Excel::import($import, $file);

        $this->assertSame(1, $import->getImportedCount());
        $this->assertSame(1, $import->getFailedCount());

        $row = DB::table('financial_transactions')->where('reference_number', 'fin-date-001')->first();
        $this->assertStringStartsWith('2024-11-15', (string) $row->occurred_at);

        unlink($file);
    }

    public function test_export_excel_membawa_kolom_dan_gambar_bukti(): void
    {
        $proof = $this->storeImage('export.png');

        $this->postJson('/api/v1/seller/finance', [
            'type' => 'expense',
            'title' => 'Ekspor bukti',
            'amount' => 75000,
            'occurred_at' => now()->toIso8601String(),
            'proof_images' => ['/storage/'.$proof],
        ])->assertStatus(201);

        $binary = Excel::raw(new FinanceExport, \Maatwebsite\Excel\Excel::XLSX);
        $file = tempnam(sys_get_temp_dir(), 'finance-export').'.xlsx';
        file_put_contents($file, $binary);

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getSheet(0);

        $this->assertSame('bukti_gambar', $sheet->getCell('B1')->getValue());
        $this->assertSame($proof, $sheet->getCell('B2')->getValue());
        $this->assertGreaterThanOrEqual(1, count($sheet->getDrawingCollection()));

        unlink($file);
    }

    public function test_template_import_keuangan_memuat_kolom_bukti_gambar(): void
    {
        $template = new FinanceTemplateExport;

        $this->assertSame('jenis_data', $template->getHeadings()[0]);
        $this->assertSame('bukti_gambar', $template->getHeadings()[1]);
        $this->assertSame(1, $template->getImageColumnIndex());
    }
}
