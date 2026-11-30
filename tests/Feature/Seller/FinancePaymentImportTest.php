<?php

declare(strict_types=1);

namespace Tests\Feature\Seller;

use App\Domains\Seller\Finance\Application\Excel\FinanceExampleExport;
use App\Domains\Seller\Finance\Application\Excel\FinanceExport;
use App\Domains\Seller\Finance\Application\Excel\FinanceImport;
use App\Domains\Seller\Finance\Application\Excel\FinanceTemplateExport;
use App\Domains\Seller\Finance\Application\Services\FinancialTransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Import pembayaran hutang/piutang (cicilan) pada sheet yang sama dengan
 * transaksi, dibedakan kolom `jenis_data`.
 */
class FinancePaymentImportTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsSeller();
        $this->grantPermission('finance.manage');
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

    private function buildWorkbook(string $path, array $rows): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('template');
        $sheet->fromArray([FinanceTemplateExport::HEADINGS, ...$rows]);

        (new Xlsx($spreadsheet))->save($path);
    }

    /**
     * Baris diisi berdasarkan NAMA kolom (bukan nomor urut) supaya tes tidak
     * rusak saat urutan kelompok kolom template berubah.
     *
     * @param  array<string, mixed>  $values
     */
    private function row(array $values): array
    {
        $row = array_fill(0, count(FinanceTemplateExport::HEADINGS), '');

        foreach ($values as $column => $value) {
            $index = array_search($column, FinanceTemplateExport::HEADINGS, true);
            $this->assertNotFalse($index, "Kolom {$column} tidak ada pada template keuangan.");

            $row[$index] = $value;
        }

        return $row;
    }

    /** @param  array<string, mixed>  $values */
    private function transactionRow(array $values = []): array
    {
        return $this->row(['jenis_data' => FinanceTemplateExport::JENIS_TRANSAKSI] + $values);
    }

    /** @param  array<string, mixed>  $values */
    private function paymentRow(array $values = []): array
    {
        return $this->row(['jenis_data' => FinanceTemplateExport::JENIS_PEMBAYARAN] + $values);
    }

    public function test_import_mencatat_angsuran_dan_riwayat_pembayaran(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'finance-payments').'.xlsx';
        $this->buildWorkbook($file, [
            // Baris pembayaran sengaja ditulis SEBELUM transaksinya.
            $this->paymentRow(['kode_keuangan' => 'FIN-PAY-001', 'tanggal' => '2024-11-20', 'jumlah' => 3000000, 'metode' => 'transfer', 'no_referensi' => 'TRF-001', 'catatan' => 'Angsuran 1 dari 3']),
            $this->paymentRow(['kode_keuangan' => 'FIN-PAY-001', 'tanggal' => '2024-12-05', 'jumlah' => 4000000, 'metode' => 'transfer', 'no_referensi' => 'TRF-002', 'catatan' => 'Angsuran 2 dari 3']),
            $this->transactionRow(['kode_keuangan' => 'FIN-PAY-001', 'tanggal' => '2024-11-19', 'kategori' => 'lainnya', 'tipe' => 'payable', 'judul' => 'Hutang Konveksi', 'jumlah' => 12000000, 'jatuh_tempo' => '2025-01-10']),
            $this->transactionRow(['kode_keuangan' => 'FIN-RCV-001', 'tanggal' => '2024-11-19', 'kategori' => 'lainnya', 'tipe' => 'receivable', 'judul' => 'Piutang Reseller', 'jumlah' => 6000000]),
            // Nomor referensi sama dengan baris pertama -> dilewati (anti-dobel).
            $this->paymentRow(['kode_keuangan' => 'FIN-PAY-001', 'tanggal' => '2024-11-20', 'jumlah' => 3000000, 'metode' => 'transfer', 'no_referensi' => 'TRF-001', 'catatan' => 'Baris dobel']),
            // Melebihi sisa tagihan -> gagal.
            $this->paymentRow(['kode_keuangan' => 'FIN-RCV-001', 'tanggal' => '2024-12-01', 'jumlah' => 99000000, 'metode' => 'transfer', 'no_referensi' => 'TRF-003']),
            // Piutang lunas dalam satu pembayaran.
            $this->paymentRow(['kode_keuangan' => 'FIN-RCV-001', 'tanggal' => '2024-12-10', 'jumlah' => 6000000, 'metode' => 'cash', 'no_referensi' => 'KW-014', 'catatan' => 'Pelunasan']),
        ]);

        $import = new FinanceImport;
        $import->setWorkbookPath($file);
        Excel::import($import, $file);

        // 2 transaksi + 3 pembayaran valid; 1 baris dobel dilewati; 1 gagal.
        $this->assertSame(5, $import->getImportedCount(), json_encode($import->getErrors()));
        $this->assertSame(1, $import->getFailedCount());
        $this->assertSame(1, $import->getSkippedCount());

        $payable = DB::table('financial_transactions')->whereRaw('LOWER(reference_number) = ?', ['fin-pay-001'])->first();
        $this->assertSame(7000000.0, (float) $payable->paid_amount);
        $this->assertSame('partial', $payable->status);

        $payments = DB::table('financial_payment_histories')
            ->where('financial_transaction_id', $payable->id)
            ->orderBy('paid_at')
            ->get();

        $this->assertCount(2, $payments);
        $this->assertSame('TRF-001', $payments[0]->reference_number);
        $this->assertSame(3000000.0, (float) $payments[0]->amount);
        $this->assertSame(5000000.0, (float) $payments[1]->balance_after);
        $this->assertStringStartsWith('2024-11-20', (string) $payments[0]->paid_at);

        $receivable = DB::table('financial_transactions')->whereRaw('LOWER(reference_number) = ?', ['fin-rcv-001'])->first();
        $this->assertSame(6000000.0, (float) $receivable->paid_amount);
        $this->assertSame('paid', $receivable->status);

        unlink($file);
    }

    public function test_import_ulang_tidak_menggandakan_pembayaran(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'finance-payments').'.xlsx';
        $this->buildWorkbook($file, [
            $this->transactionRow(['kode_keuangan' => 'FIN-PAY-002', 'tanggal' => '2024-11-19', 'kategori' => 'lainnya', 'tipe' => 'payable', 'judul' => 'Hutang Uji', 'jumlah' => 9000000]),
            $this->paymentRow(['kode_keuangan' => 'FIN-PAY-002', 'tanggal' => '2024-11-25', 'jumlah' => 1500000, 'metode' => 'transfer', 'no_referensi' => 'TRF-A']),
            $this->paymentRow(['kode_keuangan' => 'FIN-PAY-002', 'tanggal' => '2024-12-10', 'jumlah' => 2000000, 'metode' => 'transfer', 'no_referensi' => 'TRF-B']),
        ]);

        $first = new FinanceImport;
        $first->setWorkbookPath($file);
        Excel::import($first, $file);
        $this->assertSame(3, $first->getImportedCount(), json_encode($first->getErrors()));

        $second = new FinanceImport;
        $second->setWorkbookPath($file);
        Excel::import($second, $file);

        $this->assertSame(1, $second->getImportedCount(), json_encode($second->getErrors()));
        $this->assertSame(2, $second->getSkippedCount());

        $transaction = DB::table('financial_transactions')->whereRaw('LOWER(reference_number) = ?', ['fin-pay-002'])->first();
        $this->assertSame(3500000.0, (float) $transaction->paid_amount);
        $this->assertSame(2, DB::table('financial_payment_histories')->where('financial_transaction_id', $transaction->id)->count());

        unlink($file);
    }

    public function test_pratinjau_import_menandai_baris_pembayaran_yang_salah(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'finance-preview').'.xlsx';
        $this->buildWorkbook($file, [
            $this->transactionRow(['kode_keuangan' => 'FIN-PRV-001', 'tanggal' => '2024-11-19', 'kategori' => 'lainnya', 'tipe' => 'payable', 'judul' => 'Hutang Pratinjau', 'jumlah' => 5000000]),
            $this->paymentRow(['kode_keuangan' => 'FIN-PRV-001', 'tanggal' => '2024-11-20', 'jumlah' => 2000000, 'metode' => 'transfer', 'no_referensi' => 'PRV-1']),
            $this->paymentRow(['kode_keuangan' => 'FIN-PRV-001', 'tanggal' => '2024-11-21', 'jumlah' => 9000000, 'metode' => 'transfer', 'no_referensi' => 'PRV-2']),
            $this->paymentRow(['kode_keuangan' => 'FIN-TIDAK-ADA', 'tanggal' => '2024-11-21', 'jumlah' => 100000, 'metode' => 'transfer', 'no_referensi' => 'PRV-3']),
        ]);

        $response = $this->postJson('/api/v1/excel/finance/import/preview', [
            'file' => new UploadedFile($file, 'finance.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'import_mode' => 'upsert',
        ])->assertOk();

        $this->assertSame(4, $response->json('data.total_rows'));
        $this->assertSame(2, $response->json('data.valid_rows'));
        $this->assertSame(2, $response->json('data.invalid_rows'));
        $this->assertFalse($response->json('data.can_continue'));
        $this->assertStringContainsString('sisa tagihan', (string) $response->json('data.preview.2.errors.0'));
        $this->assertStringContainsString('tidak ditemukan', (string) $response->json('data.preview.3.errors.0'));

        unlink($file);
    }

    public function test_export_bisa_diimport_ulang_tanpa_menggandakan_data(): void
    {
        $service = app(FinancialTransactionService::class);
        $transaction = $service->save([
            'reference_number' => 'FIN-RT-001',
            'type' => 'payable',
            'title' => 'Hutang Roundtrip',
            'amount' => 10000000,
            'occurred_at' => now(),
        ], null);
        $service->recordPayment((int) $transaction->id, 2500000, ['payment_method' => 'transfer', 'reference_number' => 'RT-TRF-1']);
        $service->recordPayment((int) $transaction->id, 1500000, ['payment_method' => 'cash', 'notes' => 'tanpa nomor referensi']);

        $binary = Excel::raw(new FinanceExport, ExcelType::XLSX);
        $file = tempnam(sys_get_temp_dir(), 'finance-roundtrip').'.xlsx';
        file_put_contents($file, $binary);

        $import = new FinanceImport;
        $import->setWorkbookPath($file);
        Excel::import($import, $file);

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));

        $fresh = DB::table('financial_transactions')->whereRaw('LOWER(reference_number) = ?', ['fin-rt-001'])->first();
        $this->assertSame(4000000.0, (float) $fresh->paid_amount);
        $this->assertSame(2, DB::table('financial_payment_histories')->where('financial_transaction_id', $fresh->id)->count());

        unlink($file);
    }

    public function test_kolom_template_terbagi_tiga_kelompok(): void
    {
        $this->assertSame(
            [...FinanceTemplateExport::SHARED_HEADINGS, ...FinanceTemplateExport::TRANSACTION_HEADINGS, ...FinanceTemplateExport::PAYMENT_HEADINGS],
            FinanceTemplateExport::HEADINGS,
        );
        $this->assertSame([], array_intersect(FinanceTemplateExport::SHARED_HEADINGS, FinanceTemplateExport::TRANSACTION_HEADINGS));
        $this->assertSame([], array_intersect(FinanceTemplateExport::SHARED_HEADINGS, FinanceTemplateExport::PAYMENT_HEADINGS));
        $this->assertSame([], array_intersect(FinanceTemplateExport::TRANSACTION_HEADINGS, FinanceTemplateExport::PAYMENT_HEADINGS));

        // Setiap kolom di HEADINGS punya penjelasan di sheet penjelasan kolom.
        $guide = (new FinanceTemplateExport)->getColumnDescriptions();
        $explained = [];

        foreach ($guide as $row) {
            if (in_array($row[0], FinanceTemplateExport::HEADINGS, true)) {
                $explained[] = $row[0];
            }
        }

        $this->assertSame(FinanceTemplateExport::HEADINGS, $explained);

        // Tiga judul kelompok + tabel perbedaan dua jenis import.
        $flat = implode("\n", array_map(fn (array $row): string => (string) $row[0], $guide));
        $this->assertStringContainsString('A. UMUM', $flat);
        $this->assertStringContainsString('B. KHUSUS BARIS TRANSAKSI', $flat);
        $this->assertStringContainsString('C. KHUSUS BARIS PEMBAYARAN', $flat);
        $this->assertStringContainsString('BEDA "IMPORT KEUANGAN" DAN "IMPORT PEMBAYARAN"', $flat);
    }

    public function test_template_dan_contoh_kasus_satu_sheet_dengan_angsuran(): void
    {
        $template = new FinanceTemplateExport;

        // Satu sheet data saja + penjelasan kolom.
        $binary = Excel::raw($template, ExcelType::XLSX);
        $file = tempnam(sys_get_temp_dir(), 'finance-template').'.xlsx';
        file_put_contents($file, $binary);
        $book = IOFactory::load($file);
        $this->assertSame(['template', 'penjelasan kolom'], $book->getSheetNames());
        $this->assertSame(FinanceTemplateExport::HEADINGS, $book->getSheet(0)->toArray()[0]);

        // Kelompok kolom diberi warna berbeda pada baris header.
        $headings = FinanceTemplateExport::HEADINGS;
        $sharedFill = $book->getSheet(0)->getStyle('A1')->getFill()->getStartColor()->getRGB();
        $paymentFill = $book->getSheet(0)->getStyle($this->columnLetter(array_search('metode', $headings, true)).'1')->getFill()->getStartColor()->getRGB();
        $this->assertNotSame($sharedFill, $paymentFill);
        unlink($file);

        $examples = $template->getExampleRows();
        $kinds = array_column($examples, 0);
        $this->assertSame(5, count(array_keys($kinds, FinanceTemplateExport::JENIS_TRANSAKSI, true)));
        $this->assertSame(3, count(array_keys($kinds, FinanceTemplateExport::JENIS_PEMBAYARAN, true)));

        // Angsuran hutang FIN-202411004 berjumlah 3 baris dan totalnya lunas.
        $amountIndex = array_search('jumlah', FinanceTemplateExport::HEADINGS, true);
        $installments = array_values(array_filter($examples, fn (array $row): bool => $row[0] === FinanceTemplateExport::JENIS_PEMBAYARAN && $row[$this->columnIndex('kode_keuangan')] === 'FIN-202411004'));
        $this->assertCount(3, $installments);
        $this->assertSame(12000000, array_sum(array_map(fn (array $row): int => (int) $row[$amountIndex], $installments)));

        // Baris pembayaran tidak mengisi kolom khusus transaksi.
        $transactionOnlyIndexes = array_map(
            fn (string $heading): int => $this->columnIndex($heading),
            FinanceTemplateExport::TRANSACTION_HEADINGS,
        );
        foreach ($examples as $row) {
            if ($row[0] !== FinanceTemplateExport::JENIS_PEMBAYARAN) {
                continue;
            }

            foreach ($transactionOnlyIndexes as $index) {
                $this->assertSame('', $row[$index], 'Baris pembayaran mengisi kolom khusus transaksi.');
            }
        }
    }

    public function test_dua_file_contoh_kasus_keuangan(): void
    {
        // Kasus 1: hanya baris transaksi.
        $file = tempnam(sys_get_temp_dir(), 'contoh-keuangan').'.xlsx';
        file_put_contents($file, Excel::raw(new FinanceExampleExport(FinanceExampleExport::CASE_KEUANGAN), ExcelType::XLSX));
        $book = IOFactory::load($file);
        $this->assertSame(['contoh keuangan', 'penjelasan kolom'], $book->getSheetNames());

        $rows = $book->getSheet(0)->toArray();
        $this->assertSame(FinanceTemplateExport::HEADINGS, $rows[0]);
        $this->assertCount(6, $rows, 'Kasus keuangan hanya berisi 5 baris transaksi.');
        foreach (array_slice($rows, 1) as $row) {
            $this->assertSame(FinanceTemplateExport::JENIS_TRANSAKSI, $row[$this->columnIndex('jenis_data')]);
        }
        $this->assertCount(0, $book->getSheet(0)->getDrawingCollection());
        unlink($file);

        // Kasus 2: transaksi + 3 kali pembayaran, tiap pembayaran punya gambar bukti.
        $file = tempnam(sys_get_temp_dir(), 'contoh-keuangan-bayar').'.xlsx';
        file_put_contents($file, Excel::raw(new FinanceExampleExport(FinanceExampleExport::CASE_KEUANGAN_BAYAR), ExcelType::XLSX));
        $book = IOFactory::load($file);
        $this->assertSame(['contoh keuangan bayar', 'penjelasan kolom'], $book->getSheetNames());

        $sheet = $book->getSheet(0);
        $rows = $sheet->toArray();
        $this->assertCount(9, $rows, 'Kasus keuangan + bayar berisi 5 transaksi + 3 pembayaran.');

        $payments = array_values(array_filter(array_slice($rows, 1), fn (array $row): bool => $row[$this->columnIndex('jenis_data')] === FinanceTemplateExport::JENIS_PEMBAYARAN));
        $this->assertCount(3, $payments);
        $this->assertSame(12000000, array_sum(array_map(fn (array $row): int => (int) $row[$this->columnIndex('jumlah')], $payments)));

        // 3 gambar bukti tersemat pada kolom bukti_gambar baris pembayaran.
        $imageColumn = $this->columnLetter($this->columnIndex('bukti_gambar'));
        $drawings = $sheet->getDrawingCollection();
        $this->assertCount(3, $drawings);
        foreach ($drawings as $drawing) {
            $this->assertStringStartsWith($imageColumn, $drawing->getCoordinates());
            $this->assertGreaterThanOrEqual(7, (int) preg_replace('/\D/', '', $drawing->getCoordinates()));
        }
        unlink($file);

        // Kasus tidak dikenal ditolak.
        $this->getJson('/api/v1/excel/finance/examples/ngawur')->assertNotFound();
        $this->get('/api/v1/excel/finance/examples/keuangan')->assertOk();
    }

    public function test_contoh_kasus_keuangan_bayar_bisa_diimport_langsung(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'contoh-keuangan-bayar').'.xlsx';
        file_put_contents($file, Excel::raw(new FinanceExampleExport(FinanceExampleExport::CASE_KEUANGAN_BAYAR), ExcelType::XLSX));

        $import = new FinanceImport;
        $import->setWorkbookPath($file);
        Excel::import($import, $file);

        // 5 transaksi + 3 pembayaran.
        $this->assertSame(8, $import->getImportedCount(), json_encode($import->getErrors()));
        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));

        $payable = DB::table('financial_transactions')->whereRaw('LOWER(reference_number) = ?', ['fin-202411004'])->first();
        $this->assertSame('paid', $payable->status);
        $this->assertSame(12000000.0, (float) $payable->paid_amount);

        $payments = DB::table('financial_payment_histories')
            ->where('financial_transaction_id', $payable->id)
            ->orderBy('paid_at')
            ->get();

        $this->assertCount(3, $payments);
        $this->assertSame([3000000.0, 4000000.0, 5000000.0], $payments->pluck('amount')->map(fn ($value): float => (float) $value)->all());
        $this->assertSame(0.0, (float) $payments->last()->balance_after);

        // Gambar bukti contoh ikut tersimpan pada setiap pembayaran.
        foreach ($payments as $payment) {
            $images = json_decode((string) $payment->proof_images, true);
            $this->assertIsArray($images);
            $this->assertCount(1, $images);
        }

        unlink($file);
    }

    private function columnIndex(string $heading): int
    {
        $index = array_search($heading, FinanceTemplateExport::HEADINGS, true);
        $this->assertNotFalse($index, "Kolom {$heading} tidak ada pada template keuangan.");

        return (int) $index;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }
}
