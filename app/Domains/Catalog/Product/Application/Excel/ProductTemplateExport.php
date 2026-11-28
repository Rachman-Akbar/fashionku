<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Product\Application\Excel;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductTemplateExport implements Export, WithMultipleSheets
{
    public const PRODUCT_HEADINGS = [
        'kode_produk',
        'gambar',
        'nama_produk',
        'kategori',
        'kode_sku_varian',
        'nama_varian',
        'atribut_varian',
        'harga',
        'harga_normal',
        'harga_promo',
        'brand',
        'unit',
        'deskripsi',
        'aktif',
        'atribut_produk',
        'stok_tersedia',
        'stok_po',
        'stok_minimum',
        'maks_pesanan',
        'biaya_tenaga_kerja',
        'biaya_overhead',
        'biaya_lain',
        'hasil_jadi',
        'margin_persen',
        'terapkan_harga_saran',
        'hapus_hpp',
        'kode_bahan_hpp',
        'qty_hpp',
        'kode_bahan',
        'qty_pakai',
    ];

    public function sheets(): array
    {
        return [
            new ProductTemplateArraySheet('template_produk', [self::PRODUCT_HEADINGS], 1),
            new ProductTemplateArraySheet('contoh_produk', $this->productExampleRows(), 1),
            new ProductTemplateArraySheet('contoh_produk_varian', $this->variantExampleRows(), 1),
            new ProductTemplateArraySheet('contoh_produk_hpp', $this->productWithHppExampleRows(), 1),
            new ProductTemplateArraySheet('contoh_produk_varian_hpp', $this->variantWithHppExampleRows(), 1),
            new ProductTemplateArraySheet('penjelasan_kolom', $this->descriptionRows(), -1),
        ];
    }

    /**
     * Contoh 1: produk tanpa varian dan tanpa HPP.
     * atribut_varian dibiarkan kosong = produk terdiri dari satu varian default.
     */
    private function productExampleRows(): array
    {
        return [
            self::PRODUCT_HEADINGS,
            ['PRD-001', '', 'kaos polos premium', 'kaos', 'KAOS-POLOS', 'Default', '', 150000, 175000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 25, 0, 5, 10, '', '', '', '', '', '', '', '', '', '', ''],
        ];
    }

    /**
     * Contoh 2: satu produk dengan beberapa varian, tanpa HPP.
     * Baris dengan kode_produk sama digabung menjadi varian produk induk.
     */
    private function variantExampleRows(): array
    {
        return [
            self::PRODUCT_HEADINGS,
            ['PRD-002', '', 'kaos polos premium', 'kaos', 'KAOS-L-BLK', 'Large - Hitam', 'ukuran:large, warna:hitam', 150000, 175000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 10, 0, 2, 5, '', '', '', '', '', '', '', '', '', '', ''],
            ['PRD-002', '', 'kaos polos premium', 'kaos', 'KAOS-M-BLK', 'Medium - Hitam', 'ukuran:medium, warna:hitam', 150000, 175000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 8, 0, 2, 5, '', '', '', '', '', '', '', '', '', '', ''],
            ['PRD-002', '', 'kaos polos premium', 'kaos', 'KAOS-L-WHT', 'Large - Putih', 'ukuran:large, warna:putih', 155000, 180000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 6, 0, 2, 5, '', '', '', '', '', '', '', '', '', '', ''],
        ];
    }

    /**
     * Contoh 3: resep dan biaya pada tab HPP tingkat produk.
     */
    private function productWithHppExampleRows(): array
    {
        return [
            self::PRODUCT_HEADINGS,
            ['PRD-003', '', 'kaos polos premium', 'kaos', 'KAOS-POLOS', 'Default', '', 150000, 175000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 25, 0, 5, 10, 5000, 2500, 0, 1, 30, 'tidak', 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
        ];
    }

    /**
     * Contoh 4: resep produk HPP dan resep bahan per SKU dapat diisi terpisah.
     */
    private function variantWithHppExampleRows(): array
    {
        return [
            self::PRODUCT_HEADINGS,
            ['PRD-004', '', 'kaos polos premium', 'kaos', 'KAOS-L-BLK', 'Large - Hitam', 'ukuran:large, warna:hitam', 150000, 175000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 10, 0, 2, 5, 5000, 2500, 0, 1, 30, 'tidak', 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', 'BHN-001', 0.25],
            ['PRD-004', '', 'kaos polos premium', 'kaos', 'KAOS-L-BLK', 'Large - Hitam', 'ukuran:large, warna:hitam', 150000, 175000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 10, 0, 2, 5, '', '', '', '', '', '', '', '', '', 'BHN-002', 0.05],
            ['PRD-004', '', 'kaos polos premium', 'kaos', 'KAOS-M-BLK', 'Medium - Hitam', 'ukuran:medium, warna:hitam', 150000, 175000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 8, 0, 2, 5, '', '', '', '', '', '', '', '', '', 'BHN-001', 0.22],
            ['PRD-004', '', 'kaos polos premium', 'kaos', 'KAOS-L-WHT', 'Large - Putih', 'ukuran:large, warna:putih', 155000, 180000, '', 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 6, 0, 2, 5, '', '', '', '', '', '', '', '', '', 'BHN-001', 0.25],
        ];
    }

    private function descriptionRows(): array
    {
        return [
            ['Nama Kolom', 'Wajib / Opsional', 'Format Data', 'Keterangan & Aturan Relasi'],
            ['kode_produk', 'Wajib', 'Teks', 'Kode pengelompokan produk. Baris dengan kode_produk sama digabung sebagai varian dari satu produk induk.'],
            ['gambar', 'Opsional', 'Gambar dalam sel', 'Sematkan satu gambar ke sel. Gambar pertama menjadi thumbnail; gambar pada baris produk berikutnya menjadi galeri. Jangan tempel URL.'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk induk.'],
            ['kategori', 'Wajib', 'Teks (nama daun)', 'Tulis nama kategori daun yang sudah ada. Sistem otomatis mencari path induknya.'],
            ['kode_sku_varian', 'Opsional', 'Teks unik', 'SKU custom unik per varian. Jika kosong, sistem membuat SKU otomatis (tidak berlaku untuk mode Update).'],
            ['nama_varian', 'Opsional', 'Teks', 'Nama tampilan varian. Jika kosong, sistem menyusun nama dari nama produk dan atribut varian.'],
            ['atribut_varian', 'Opsional', 'atribut:nilai, atribut:nilai', 'Contoh: ukuran:large, gula:normal. Satu atribut hanya boleh sekali per baris. Kosongkan jika produk tidak memiliki varian.'],
            ['harga', 'Opsional', 'Angka >= 0', 'Harga jual varian.'],
            ['harga_normal', 'Opsional', 'Angka >= 0', 'Harga normal/original varian.'],
            ['harga_promo', 'Opsional', 'Angka >= 0', 'Harga promo varian.'],
            ['brand', 'Opsional', 'Teks', 'Merek produk.'],
            ['unit', 'Opsional', 'Teks maks. 30 karakter', 'Satuan produk, misalnya pcs atau set.'],
            ['deskripsi', 'Opsional', 'Teks Panjang', 'Deskripsi produk.'],
            ['aktif', 'Opsional', 'ya/tidak', 'Status aktif produk. Default: ya.'],
            ['atribut_produk', 'Opsional', 'atribut:nilai, atribut:nilai', 'Atribut tingkat produk (bukan atribut pembeda varian), contoh: bahan:katun, motif:polos. Atribut dibuat otomatis jika belum ada.'],
            ['stok_tersedia', 'Opsional', 'Bilangan bulat >= 0', 'Jumlah stok fisik varian. Nilai ini menjadi saldo stok setelah penyesuaian dan tercatat pada riwayat stok. Kosongkan agar stok tidak berubah.'],
            ['stok_po', 'Opsional', 'Bilangan bulat >= 0', 'Stok pre-order produk. Kosongkan agar tidak berubah.'],
            ['stok_minimum', 'Opsional', 'Bilangan bulat >= 0', 'Batas stok minimum untuk peringatan restock.'],
            ['maks_pesanan', 'Opsional', 'Bilangan bulat >= 1', 'Batas jumlah maksimum pembelian per pesanan.'],
            ['biaya_tenaga_kerja', 'Opsional', 'Angka >= 0', 'Biaya tenaga kerja untuk satu kali produksi, seperti tab HPP pada form manual.'],
            ['biaya_overhead', 'Opsional', 'Angka >= 0', 'Biaya overhead untuk satu kali produksi.'],
            ['biaya_lain', 'Opsional', 'Angka >= 0', 'Biaya produksi lain untuk satu kali produksi.'],
            ['hasil_jadi', 'Opsional', 'Angka > 0', 'Jumlah unit yang dihasilkan per satu kali produksi. HPP per unit dihitung dari total biaya produksi dibagi hasil jadi.'],
            ['margin_persen', 'Opsional', 'Angka >= 0', 'Margin untuk menghitung harga jual saran. Default form manual: 30%.'],
            ['terapkan_harga_saran', 'Opsional', 'ya/tidak', 'Jika ya, harga saran dihitung dan diterapkan ke semua varian.'],
            ['hapus_hpp', 'Opsional', 'ya/tidak', 'Isi ya untuk mengosongkan resep dan biaya HPP produk yang sudah ada. Abaikan kolom HPP lainnya pada baris produk tersebut.'],
            ['kode_bahan_hpp', 'Opsional', 'Kode dipisahkan ;', 'Resep tingkat produk untuk tab HPP manual. Isi kode bahan dan qty_hpp dalam urutan sama; dapat berisi beberapa bahan. Untuk beberapa baris SKU, isi pada satu baris saja atau ulangi nilai yang sama.'],
            ['qty_hpp', 'Opsional', 'Jumlah dipisahkan ;', 'Kuantitas bahan untuk resep HPP tingkat produk. HPP bahan dihitung dari qty_hpp × biaya satuan bahan.'],
            ['kode_bahan', 'Opsional', 'Teks (satu kode)', 'Resep bahan per SKU untuk HPP produksi varian. Kode bahan baku harus sudah ada di master bahan. Jika satu varian memakai beberapa bahan, ulangi data produk dan SKU pada baris berikutnya.'],
            ['qty_pakai', 'Opsional', 'Angka > 0', 'Jumlah pemakaian bahan untuk satu unit varian, menggunakan satuan dari master bahan. HPP varian dihitung otomatis dari qty_pakai × biaya satuan bahan.'],
            ['— Daftar sheet contoh —', '', '', ''],
            ['contoh_produk', 'Contoh', '1 baris', 'Produk tanpa varian pembeda dan tanpa HPP.'],
            ['contoh_produk_varian', 'Contoh', 'Beberapa baris', 'Produk dengan beberapa varian (kode_produk sama digabung), tanpa HPP.'],
            ['contoh_produk_hpp', 'Contoh', 'Produk + HPP', 'Resep HPP tingkat produk dan biaya lainnya seperti pada tab HPP form manual.'],
            ['contoh_produk_varian_hpp', 'Contoh', 'Produk + varian + HPP', 'Kolom kode_bahan_hpp/qty_hpp mengisi resep HPP produk; kode_bahan/qty_pakai mengisi resep per SKU.'],
        ];
    }
}

final class ProductTemplateArraySheet implements FromArray, WithColumnWidths, WithDrawings, WithStyles, WithTitle
{
    public function __construct(
        private string $title,
        private array $rows,
        private int $imageColumnIndex = -1,
    ) {}

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = $this->columnLetter(max(0, count($this->rows[0] ?? []) - 1));
        $lastRow = max(1, count($this->rows));

        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 12],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
        ]);

        if ($lastRow > 1) {
            $sheet->getStyle("A2:{$lastColumn}{$lastRow}")->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            ]);
        }

        if ($this->imageColumnIndex >= 0) {
            for ($row = 2; $row <= max(2, $lastRow); $row++) {
                $sheet->getRowDimension($row)->setRowHeight(80);
            }
        }

        $sheet->getRowDimension(1)->setRowHeight(32);
        $sheet->freezePane('A2');
        if ($lastRow > 1) {
            $sheet->setAutoFilter("A1:{$lastColumn}{$lastRow}");

            foreach (['A', 'E', 'AA', 'AC'] as $column) {
                $sheet->getStyle("{$column}2:{$column}{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('@');
            }
        }

        return [];
    }

    public function columnWidths(): array
    {
        $widths = [18, 14, 30, 20, 22, 26, 34, 15, 15, 15, 20, 14, 42, 12, 32, 16, 12, 16, 16, 18, 18, 18, 14, 14, 20, 14, 22, 18, 18, 16];
        if ($this->title === 'penjelasan_kolom') {
            $widths = [28, 20, 28, 85];
        }
        $columns = [];

        foreach ($this->rows[0] ?? [] as $index => $_heading) {
            $columns[$this->columnLetter($index)] = $index === $this->imageColumnIndex
                ? 14
                : ($widths[$index] ?? 20);
        }

        return $columns;
    }

    public function drawings(): array
    {
        if ($this->imageColumnIndex < 0) {
            return [];
        }

        $path = public_path('images/placeholder-product.png');
        if (! file_exists($path)) {
            return [];
        }

        $drawing = new Drawing;
        $drawing->setName('Contoh Gambar');
        $drawing->setDescription('Contoh Gambar');
        $drawing->setPath($path);
        $drawing->setHeight(60);
        $drawing->setWidth(60);
        $drawing->setCoordinates($this->columnLetter($this->imageColumnIndex).'2');
        $drawing->setOffsetX(5);
        $drawing->setOffsetY(5);

        return [$drawing];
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
