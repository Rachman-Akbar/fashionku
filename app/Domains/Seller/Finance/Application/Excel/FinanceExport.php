<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

/**
 * Export transaksi keuangan + riwayat pembayaran hutang/piutang dalam SATU
 * sheet, memakai urutan kolom template import (FinanceTemplateExport::HEADINGS).
 *
 * Dengan begitu file hasil export bisa langsung diimport ulang: baris
 * pembayaran ditandai `jenis_data = pembayaran` dan selalu memiliki
 * `no_referensi` (dibuat otomatis bila kosong) supaya import ulang tidak
 * menggandakan cicilan.
 */
class FinanceExport extends BaseExport
{
    /** Jumlah gambar yang disematkan per baris agar file tidak terlalu besar. */
    private const MAX_EMBEDDED_IMAGES = 3;

    protected int $imageColumnIndex = 1;
    protected string $imagePathColumn = 'bukti_gambar';
    protected int $imageWidth = 80;
    protected int $imageHeight = 80;
    protected int $rowHeight = 70;

    private ?Collection $rowsCache = null;

    public function __construct(protected ?Collection $transactions = null) {}

    public function collection(): Collection
    {
        return $this->rowsCache ??= collect($this->buildRows());
    }

    public function headings(): array
    {
        return FinanceTemplateExport::HEADINGS;
    }

    public function map($row): array
    {
        // Urutan mengikuti pengelompokan template: UMUM, TRANSAKSI, PEMBAYARAN.
        return [
            $row['jenis_data'],
            $this->proofImagesText($row),
            $row['kode_keuangan'],
            $row['tanggal'],
            $row['jumlah'],
            $row['kategori'],
            $row['tipe'],
            $row['judul'],
            $row['deskripsi'],
            $row['terbayar'],
            $row['status'],
            $row['jatuh_tempo'],
            $row['tanggal_terbayar'],
            $row['kode_referensi'],
            $row['pihak_ke'],
            $row['aktif'],
            $row['metode'],
            $row['no_referensi'],
            $row['catatan'],
        ];
    }

    /**
     * Semua gambar bukti disematkan pada sel `bukti_gambar`. BaseExport hanya
     * mendukung satu gambar per baris, jadi drawings dirakit sendiri.
     */
    public function drawings(): array
    {
        $drawings = [];

        foreach ($this->collection() as $rowIndex => $row) {
            foreach (array_slice($this->proofImagePaths($row), 0, self::MAX_EMBEDDED_IMAGES) as $imageIndex => $path) {
                $drawing = new Drawing;
                $drawing->setName('Bukti_'.$imageIndex.'_'.($rowIndex + 1));
                $drawing->setDescription('Bukti transaksi');
                $drawing->setPath(Storage::disk('public')->path($path));
                $drawing->setHeight($this->imageHeight);
                $drawing->setWidth($this->imageWidth);
                $drawing->setCoordinates($this->getColumnLetter($this->imageColumnIndex).($rowIndex + 2));
                $drawing->setOffsetX(5 + ($imageIndex * ($this->imageWidth + 5)));
                $drawing->setOffsetY(5);

                $drawings[] = $drawing;
            }
        }

        return $drawings;
    }

    /** @return array<int, array<string, mixed>> */
    private function buildRows(): array
    {
        $transactions = $this->transactions ?? DB::table('financial_transactions')
            // Baris yang sudah dihapus tidak boleh ikut export: kodenya masih
            // menempati unique index sehingga import ulang akan bentrok.
            ->whereNull('financial_transactions.deleted_at')
            ->leftJoin('users', 'users.id', '=', 'financial_transactions.user_id')
            ->leftJoin('orders', 'orders.id', '=', 'financial_transactions.order_id')
            ->select('financial_transactions.*', 'users.name as counterparty_name', 'orders.order_number')
            ->orderBy('financial_transactions.occurred_at', 'desc')
            ->get();

        $rows = [];
        foreach ($transactions as $transaction) {
            $rows[] = $this->transactionRow($transaction);
        }

        foreach ($this->paymentRows($transactions) as $paymentRow) {
            $rows[] = $paymentRow;
        }

        return $rows;
    }

    /** @param  Collection<int, mixed>  $transactions */
    private function paymentRows(Collection $transactions): array
    {
        $codes = [];
        foreach ($transactions as $transaction) {
            $code = (string) ($transaction->reference_number ?? '');
            if ($code !== '') {
                $codes[(int) $transaction->id] = $code;
            }
        }

        if ($codes === []) {
            return [];
        }

        $histories = DB::table('financial_payment_histories')
            ->whereIn('financial_transaction_id', array_keys($codes))
            ->orderBy('paid_at')
            ->get();

        $rows = [];
        foreach ($histories as $history) {
            $code = $codes[(int) $history->financial_transaction_id] ?? '';
            if ($code === '') {
                continue;
            }

            $rows[] = [
                'jenis_data' => FinanceTemplateExport::JENIS_PEMBAYARAN,
                'proof_images' => $history->proof_images,
                'kode_keuangan' => $code,
                'tanggal' => $history->paid_at ? \Carbon\Carbon::parse($history->paid_at)->format('Y-m-d') : '',
                'kategori' => '',
                'tipe' => '',
                'judul' => '',
                'deskripsi' => '',
                'jumlah' => (float) $history->amount,
                'terbayar' => '',
                'status' => '',
                'jatuh_tempo' => '',
                'tanggal_terbayar' => '',
                'kode_referensi' => '',
                'pihak_ke' => '',
                'metode' => $history->payment_method ?: 'manual',
                // Referensi otomatis menjaga import ulang tetap tidak menggandakan
                // pembayaran yang memang tidak punya nomor bukti.
                'no_referensi' => $history->reference_number ?: 'EXPORT-PAY-'.$history->id,
                'catatan' => $history->notes ?? '',
                'aktif' => 'ya',
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function transactionRow(mixed $transaction): array
    {
        $metadata = $transaction->metadata ?? null;
        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true);
        }

        return [
            'jenis_data' => FinanceTemplateExport::JENIS_TRANSAKSI,
            'proof_images' => $transaction->proof_images ?? [],
            'kode_keuangan' => $transaction->reference_number ?? '',
            'tanggal' => $transaction->occurred_at ? \Carbon\Carbon::parse($transaction->occurred_at)->format('Y-m-d') : '',
            'kategori' => $transaction->category ?? '',
            'tipe' => $transaction->type ?? '',
            'judul' => $transaction->title ?? '',
            'deskripsi' => $transaction->description ?? '',
            'jumlah' => (float) ($transaction->amount ?? 0),
            'terbayar' => (float) ($transaction->paid_amount ?? 0),
            'status' => $transaction->status ?? '',
            'jatuh_tempo' => $transaction->due_date ? \Carbon\Carbon::parse($transaction->due_date)->format('Y-m-d') : '',
            'tanggal_terbayar' => $transaction->settled_at ? \Carbon\Carbon::parse($transaction->settled_at)->format('Y-m-d') : '',
            'kode_referensi' => $transaction->order_id ? ($transaction->order_number ?? '') : '',
            'pihak_ke' => $transaction->counterparty_name ?? (is_array($metadata) ? (string) ($metadata['counterparty_name'] ?? '') : ''),
            'metode' => '',
            'no_referensi' => '',
            'catatan' => '',
            'aktif' => ($transaction->is_active ?? true) ? 'ya' : 'tidak',
        ];
    }

    /** Teks sel: daftar path gambar (relatif storage) dipisah titik koma. */
    private function proofImagesText(array $row): string
    {
        return implode(';', $this->proofImagePaths($row));
    }

    /** @return array<int, string> */
    private function proofImagePaths(array $row): array
    {
        $paths = StoredImagePath::toStoragePaths($row['proof_images'] ?? []);

        return array_values(array_filter(
            $paths,
            fn (string $path): bool => preg_match('#^https?://#i', $path) !== 1 && Storage::disk('public')->exists($path)
        ));
    }
}
