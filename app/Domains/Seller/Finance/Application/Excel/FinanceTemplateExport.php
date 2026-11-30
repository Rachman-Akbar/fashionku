<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use App\Domains\Shared\Excel\Application\Exports\ExcelWorkbookStyles;
use App\Domains\Shared\Excel\Application\Templates\BaseTemplateExport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template import keuangan dalam SATU sheet data.
 *
 * Sheet yang sama menampung dua jenis baris, dibedakan kolom `jenis_data`:
 *   - "import keuangan" (transaksi): pemasukan, pengeluaran, surat hutang,
 *     surat piutang;
 *   - "import pembayaran" (cicilan/pelunasan): pembayaran untuk transaksi
 *     hutang/piutang, satu baris = satu kali bayar.
 *
 * Urutan kolom sengaja dikelompokkan: kolom UMUM lebih dulu (dipakai kedua
 * jenis baris), lalu kolom khusus transaksi, lalu kolom khusus pembayaran.
 * HEADINGS adalah satu-satunya sumber urutan kolom untuk template, file contoh,
 * dan export.
 */
class FinanceTemplateExport extends BaseTemplateExport
{
    public const JENIS_TRANSAKSI = 'transaksi';

    public const JENIS_PEMBAYARAN = 'pembayaran';

    /** Nilai kolom jenis_data yang diterima (huruf besar/kecil bebas). */
    public const PAYMENT_ROW_TYPES = ['pembayaran', 'payment', 'bayar', 'cicilan', 'angsuran'];

    /**
     * Kolom UMUM: dipakai baris transaksi maupun baris pembayaran.
     */
    public const SHARED_HEADINGS = [
        'jenis_data',
        'bukti_gambar',
        'kode_keuangan',
        'tanggal',
        'jumlah',
    ];

    /**
     * Kolom khusus baris TRANSAKSI (import keuangan).
     */
    public const TRANSACTION_HEADINGS = [
        'kategori',
        'tipe',
        'judul',
        'deskripsi',
        'terbayar',
        'status',
        'jatuh_tempo',
        'tanggal_terbayar',
        'kode_referensi',
        'pihak_ke',
        'aktif',
    ];

    /**
     * Kolom khusus baris PEMBAYARAN (import pembayaran / cicilan).
     */
    public const PAYMENT_HEADINGS = [
        'metode',
        'no_referensi',
        'catatan',
    ];

    public const HEADINGS = [
        ...self::SHARED_HEADINGS,
        ...self::TRANSACTION_HEADINGS,
        ...self::PAYMENT_HEADINGS,
    ];

    /** Penjelasan tiap kolom: [wajib/opsional, format, keterangan]. */
    private const COLUMN_GUIDE = [
        'jenis_data' => [
            'Opsional',
            'transaksi / pembayaran',
            'Pembeda jenis baris. Kosongkan atau isi "transaksi" untuk baris transaksi keuangan. Isi "pembayaran" untuk baris pembayaran/cicilan hutang-piutang. Satu baris pembayaran = satu kali bayar, jadi kode transaksi yang sama boleh muncul beberapa kali untuk angsuran.',
        ],
        'bukti_gambar' => [
            'Opsional',
            'Gambar tersemat / URL / path',
            'Bukti transparansi. Tempel gambar langsung di sel ini (Insert > Picture), atau isi URL/path gambar. Beberapa gambar dipisah titik koma (;), maksimal 5. Berlaku untuk baris transaksi maupun pembayaran.',
        ],
        'kode_keuangan' => [
            'Wajib',
            'Kode unik',
            'Baris transaksi: kode unik transaksi (kunci upsert). Baris pembayaran: kode transaksi hutang/piutang yang dibayar, mis. FIN-202411004.',
        ],
        'tanggal' => [
            'Opsional',
            'Tanggal (YYYY-MM-DD)',
            'Baris transaksi: tanggal transaksi. Baris pembayaran: tanggal pembayaran diterima/dilakukan. Default: hari ini.',
        ],
        'jumlah' => [
            'Wajib',
            'Angka',
            'Baris transaksi: total nominal transaksi. Baris pembayaran: nominal yang dibayar pada baris itu (tidak boleh melebihi sisa tagihan).',
        ],
        'kategori' => [
            'Opsional',
            'Teks',
            'Khusus baris transaksi. Contoh: penjualan, bahan_baku, produksi, operasional, marketing, gaji, transportasi, sewa, utilitas, lainnya.',
        ],
        'tipe' => [
            'Opsional',
            'income/expense/receivable/payable',
            'Khusus baris transaksi. income=pemasukan, expense=pengeluaran, receivable=piutang, payable=hutang. Default: expense.',
        ],
        'judul' => [
            'Wajib untuk transaksi',
            'Teks',
            'Khusus baris transaksi. Judul singkat, mis. Penjualan Harian atau Hutang Konveksi.',
        ],
        'deskripsi' => [
            'Opsional',
            'Teks panjang',
            'Khusus baris transaksi. Keterangan detail transaksi.',
        ],
        'terbayar' => [
            'Opsional',
            'Angka',
            'Khusus baris transaksi hutang/piutang yang baru dibuat: nominal yang sudah dibayar saat transaksi dicatat. Pembayaran berikutnya ditulis sebagai baris pembayaran.',
        ],
        'status' => [
            'Opsional',
            'Teks',
            'Khusus baris transaksi. Pemasukan/pengeluaran: draft, posted, cancelled. Hutang/piutang dihitung otomatis dari jumlah dan terbayar.',
        ],
        'jatuh_tempo' => [
            'Opsional',
            'Tanggal (YYYY-MM-DD)',
            'Khusus baris transaksi hutang/piutang. Contoh: 2025-01-10.',
        ],
        'tanggal_terbayar' => [
            'Opsional',
            'Tanggal (YYYY-MM-DD)',
            'Khusus baris transaksi yang statusnya sudah paid: tanggal lunas penuh.',
        ],
        'kode_referensi' => [
            'Opsional',
            'Nomor pesanan',
            'Khusus baris transaksi. Nomor pesanan terkait (orders.order_number). Jika ditemukan, transaksi terhubung ke pesanan.',
        ],
        'pihak_ke' => [
            'Opsional',
            'Nama pengguna',
            'Khusus baris transaksi. Nama pihak kedua (pelanggan/supplier). Dicocokkan dengan nama pengguna yang ada; jika tidak ditemukan hanya disimpan sebagai catatan pihak.',
        ],
        'aktif' => [
            'Opsional',
            'ya/tidak',
            'Khusus baris transaksi. Status aktif transaksi. Default: ya.',
        ],
        'metode' => [
            'Opsional',
            'transfer/cash/ewallet/manual',
            'Khusus baris pembayaran. Metode pembayaran. Default: manual.',
        ],
        'no_referensi' => [
            'Opsional',
            'Teks',
            'Khusus baris pembayaran. Nomor bukti transfer/kuitansi. Dipakai sebagai penanda anti-dobel, sehingga import ulang tidak menggandakan pembayaran yang sama.',
        ],
        'catatan' => [
            'Opsional',
            'Teks',
            'Khusus baris pembayaran. Contoh: "Angsuran 1 dari 3".',
        ],
    ];

    public function getSheetName(): string
    {
        return 'finance';
    }

    public function getHeadings(): array
    {
        return self::HEADINGS;
    }

    /**
     * Contoh baris untuk file contoh kasus (kasus lengkap: keuangan + bayar).
     * Sumber datanya sama dengan FinanceExampleExport, supaya template dan file
     * contoh tidak pernah berbeda isi.
     */
    public function getExampleRows(): array
    {
        return (new FinanceExampleExport(FinanceExampleExport::CASE_KEUANGAN_BAYAR))->rows();
    }

    /**
     * Sheet penjelasan dibagi tiga kelompok kolom (UMUM, TRANSAKSI, PEMBAYARAN)
     * supaya beda "import keuangan" dan "import pembayaran" langsung terlihat.
     */
    public function getColumnDescriptions(): array
    {
        $rows = [
            ['PANDUAN IMPORT KEUANGAN (SATU SHEET)', '', '', ''],
            ['', '', '', 'Sheet template menampung dua jenis baris. Kolom UMUM dipakai keduanya; kolom TRANSAKSI dan PEMBAYARAN hanya dibaca pada baris jenisnya sendiri, jadi boleh dikosongkan.'],
            ['BEDA "IMPORT KEUANGAN" DAN "IMPORT PEMBAYARAN"', '', '', ''],
            ['Jenis Baris', 'Nilai jenis_data', 'Kolom yang dibutuhkan', 'Keterangan & Contoh'],
            ['Import keuangan (transaksi)', self::JENIS_TRANSAKSI.' / kosong', 'UMUM + kelompok TRANSAKSI', 'Mencatat pemasukan, pengeluaran, surat hutang, dan surat piutang. Contoh: kode_keuangan FIN-202411004, tipe payable, judul Hutang Konveksi, jumlah 12000000, jatuh_tempo 2025-01-10.'],
            ['Import pembayaran (cicilan)', self::JENIS_PEMBAYARAN, 'UMUM + kelompok PEMBAYARAN', 'Mencatat pembayaran/cicilan untuk transaksi hutang/piutang yang sudah ada (atau yang ada di file yang sama). Contoh: kode_keuangan FIN-202411004, jumlah 3000000, metode transfer, no_referensi TRF-BCA-001, catatan Angsuran 1 dari 3.'],
            ['', '', '', ''],
        ];

        $groups = [
            [
                'A. UMUM - DIPAKAI KEDUA JENIS BARIS',
                'Kolom di bawah ini dibaca pada baris transaksi maupun baris pembayaran.',
                self::SHARED_HEADINGS,
            ],
            [
                'B. KHUSUS BARIS TRANSAKSI (jenis_data = '.self::JENIS_TRANSAKSI.')',
                'Hanya dibaca saat jenis_data dikosongkan atau berisi "transaksi".',
                self::TRANSACTION_HEADINGS,
            ],
            [
                'C. KHUSUS BARIS PEMBAYARAN (jenis_data = '.self::JENIS_PEMBAYARAN.')',
                'Hanya dibaca saat jenis_data berisi "pembayaran" (atau cicilan/angsuran).',
                self::PAYMENT_HEADINGS,
            ],
        ];

        foreach ($groups as [$title, $note, $headings]) {
            $rows[] = [$title, '', '', ''];
            $rows[] = ['', '', '', $note];
            $rows[] = ['Nama Kolom', 'Wajib / Opsional', 'Format Data', 'Keterangan & Aturan Relasi'];

            foreach ($headings as $heading) {
                [$required, $format, $description] = self::COLUMN_GUIDE[$heading];
                $rows[] = [$heading, $required, $format, $description];
            }

            $rows[] = ['', '', '', ''];
        }

        return [
            ...$rows,
            ['CARA MENGISI', '', '', ''],
            ['Kasus', '', '', 'Langkah'],
            ['Transaksi tanpa pembayaran', '', '', 'Satu baris dengan jenis_data = transaksi; kosongkan kolom kelompok PEMBAYARAN.'],
            ['Hutang/piutang diangsur', '', '', 'Satu baris transaksi (payable/receivable, tanpa terbayar), lalu satu baris jenis_data = pembayaran untuk setiap cicilan. Urutan baris bebas: transaksi diproses lebih dulu.'],
            ['Hutang sudah dibayar sebagian saat dicatat', '', '', 'Isi kolom terbayar pada baris transaksi. Cicilan berikutnya tetap ditulis sebagai baris pembayaran.'],
            ['Kolom kelompok lain', '', '', 'Kolom yang tidak dipakai jenis baris tersebut boleh dikosongkan; isinya diabaikan.'],
            ['Import ulang', '', '', 'kode_keuangan menjadi kunci upsert transaksi, no_referensi menjadi penanda anti-dobel pembayaran.'],
        ];
    }

    public function getImageColumnIndex(): int
    {
        return 1;
    }

    public function getExampleImagePath(): ?string
    {
        return FinanceExampleExport::paymentProofImagePath(1);
    }

    /**
     * Sheet buatan sendiri (bukan DescriptionSheet bawaan) karena penjelasan
     * kolom dibagi menjadi tiga kelompok.
     *
     * @return array<int, object>
     */
    public function sheets(): array
    {
        return [
            new FinanceTemplateSheet($this),
            new FinanceGuideSheet($this),
        ];
    }
}

