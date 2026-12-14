<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * File contoh kasus import keuangan.
 *
 * Dua kasus, masing-masing tetap SATU sheet data (sesuai template):
 *   1. `keuangan`        → hanya baris transaksi (import keuangan);
 *   2. `keuangan-bayar`  → baris transaksi + baris pembayaran/cicilan
 *                          (import keuangan + bayar).
 *
 * Susunan kolom selalu sama dengan FinanceTemplateExport::HEADINGS, jadi file
 * contoh bisa langsung diimport tanpa mengubah apa pun.
 */
class FinanceExampleExport implements Export, WithMultipleSheets
{
    public const CASE_KEUANGAN = 'keuangan';

    public const CASE_KEUANGAN_BAYAR = 'keuangan-bayar';

    /** Kasus yang boleh diunduh lewat endpoint contoh import. */
    public const CASES = [self::CASE_KEUANGAN, self::CASE_KEUANGAN_BAYAR];

    public function __construct(private string $case = self::CASE_KEUANGAN_BAYAR) {}

    public function sheets(): array
    {
        $template = new FinanceTemplateExport;
        $rows = $this->rows();

        return [
            new FinanceExampleSheet(
                $this->sheetName(),
                FinanceTemplateExport::HEADINGS,
                $rows,
                $template->getImageColumnIndex(),
                $this->imagePaths(count($rows)),
            ),
            new FinanceGuideSheet($template),
        ];
    }

    /**
     * Gambar bukti contoh per baris: tiap angsuran punya bukti transfer sendiri.
     *
     * @return array<int, string>
     */
    private function imagePaths(int $rowCount): array
    {
        if ($this->case === self::CASE_KEUANGAN) {
            return [];
        }

        $paths = [];

        foreach ($this->paymentRows() as $offset => $payment) {
            $path = self::paymentProofImagePath((int) ($payment['angsuran'] ?? 0));
            if ($path === null) {
                continue;
            }

            // Indeks baris pada sheet: baris transaksi lebih dulu, lalu pembayaran.
            $paths[count($this->transactionRows()) + $offset] = $path;
        }

        return array_slice($paths, 0, $rowCount, true);
    }

    /**
     * Lokasi gambar contoh bukti transfer untuk angsuran ke-n (1..3).
     */
    public static function paymentProofImagePath(int $installment): ?string
    {
        $path = public_path("images/excel-examples/contoh-bukti-angsuran-{$installment}.png");

        return file_exists($path) ? $path : null;
    }

    private function sheetName(): string
    {
        return $this->case === self::CASE_KEUANGAN ? 'contoh keuangan' : 'contoh keuangan bayar';
    }

    /**
     * Baris contoh sesuai kasus yang dipilih.
     *
     * @return array<int, array<int, mixed>>
     */
    public function rows(): array
    {
        $transactions = $this->transactionRows();

        if ($this->case === self::CASE_KEUANGAN) {
            return $transactions;
        }

        return [...$transactions, ...array_map(fn (array $payment): array => $payment['row'], $this->paymentRows())];
    }

    /** Kasus 1 - import keuangan: pemasukan, pengeluaran, piutang, hutang. */
    private function transactionRows(): array
    {
        return [
            // Pemasukan tunai (langsung posted).
            $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_TRANSAKSI,
                'kode_keuangan' => 'FIN-202411001',
                'tanggal' => '2024-11-15',
                'jumlah' => 5000000,
                'kategori' => 'penjualan',
                'tipe' => 'income',
                'judul' => 'Penjualan Harian',
                'deskripsi' => 'Hasil penjualan toko 15 Nov',
                'status' => 'posted',
                'kode_referensi' => 'INV-202411001',
                'pihak_ke' => 'Budi Santoso',
                'aktif' => 'ya',
            ]),
            // Pengeluaran bahan baku.
            $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_TRANSAKSI,
                'kode_keuangan' => 'FIN-202411002',
                'tanggal' => '2024-11-15',
                'jumlah' => 2000000,
                'kategori' => 'bahan_baku',
                'tipe' => 'expense',
                'judul' => 'Pembelian Bahan Baku',
                'deskripsi' => 'Beli katun dan benang',
                'status' => 'posted',
                'pihak_ke' => 'Supplier A',
                'aktif' => 'ya',
            ]),
            // Piutang yang sudah dibayar sebagian saat dicatat (kolom terbayar).
            $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_TRANSAKSI,
                'kode_keuangan' => 'FIN-202411003',
                'tanggal' => '2024-11-16',
                'jumlah' => 1500000,
                'kategori' => 'lainnya',
                'tipe' => 'receivable',
                'judul' => 'Piutang Pelanggan',
                'deskripsi' => 'Piutang dari PLG-003',
                'terbayar' => 500000,
                'jatuh_tempo' => '2024-11-30',
                'pihak_ke' => 'Ahmad Wijaya',
                'aktif' => 'ya',
            ]),
            // Surat hutang yang akan diangsur (belum dibayar).
            $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_TRANSAKSI,
                'kode_keuangan' => 'FIN-202411004',
                'tanggal' => '2024-11-19',
                'jumlah' => 12000000,
                'kategori' => 'lainnya',
                'tipe' => 'payable',
                'judul' => 'Hutang Konveksi Batch Desember',
                'deskripsi' => 'Dibayar 3 kali angsuran',
                'jatuh_tempo' => '2025-01-10',
                'pihak_ke' => 'Konveksi Mitra Jaya',
                'aktif' => 'ya',
            ]),
            // Surat piutang yang akan diangsur (belum dibayar).
            $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_TRANSAKSI,
                'kode_keuangan' => 'FIN-202411005',
                'tanggal' => '2024-11-19',
                'jumlah' => 6000000,
                'kategori' => 'lainnya',
                'tipe' => 'receivable',
                'judul' => 'Piutang Reseller Bandung',
                'deskripsi' => 'Dibayar 2 kali angsuran',
                'jatuh_tempo' => '2025-01-05',
                'pihak_ke' => 'Reseller Bandung',
                'aktif' => 'ya',
            ]),
        ];
    }

    /**
     * Kasus 2 - import pembayaran: 3 kali pembayaran (cicilan) sampai lunas,
     * masing-masing dengan bukti transfer. Satu baris = satu kali bayar.
     *
     * @return array<int, array{row: array<int, mixed>, angsuran: int}>
     */
    private function paymentRows(): array
    {
        return [
            // Hutang 12.000.000 diangsur 3 kali: 3 + 4 + 5 juta = lunas.
            ['angsuran' => 1, 'row' => $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_PEMBAYARAN,
                'kode_keuangan' => 'FIN-202411004',
                'tanggal' => '2024-11-20',
                'jumlah' => 3000000,
                'metode' => 'transfer',
                'no_referensi' => 'TRF-BCA-001',
                'catatan' => 'Angsuran 1 dari 3',
            ])],
            ['angsuran' => 2, 'row' => $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_PEMBAYARAN,
                'kode_keuangan' => 'FIN-202411004',
                'tanggal' => '2024-12-05',
                'jumlah' => 4000000,
                'metode' => 'transfer',
                'no_referensi' => 'TRF-BCA-002',
                'catatan' => 'Angsuran 2 dari 3',
            ])],
            ['angsuran' => 3, 'row' => $this->row([
                'jenis_data' => FinanceTemplateExport::JENIS_PEMBAYARAN,
                'kode_keuangan' => 'FIN-202411004',
                'tanggal' => '2024-12-20',
                'jumlah' => 5000000,
                'metode' => 'transfer',
                'no_referensi' => 'TRF-BCA-003',
                'catatan' => 'Pelunasan (angsuran 3 dari 3)',
            ])],
        ];
    }

    /**
     * Baris utuh 19 kolom berdasarkan nama kolom.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, mixed>
     */
    private function row(array $values): array
    {
        $row = array_fill(0, count(FinanceTemplateExport::HEADINGS), '');

        foreach ($values as $column => $value) {
            $index = array_search($column, FinanceTemplateExport::HEADINGS, true);
            if ($index === false) {
                continue;
            }

            $row[$index] = $value;
        }

        return $row;
    }
}
