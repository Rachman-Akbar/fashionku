<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Product\Application\Excel;

use App\Domains\Shared\Excel\Application\Exports\ExcelWorkbookStyles;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductTemplateExport implements Export, WithMultipleSheets
{
    /**
     * Satu kunci identitas saja: kode_sku_varian untuk varian, nama_produk
     * untuk mengelompokkan beberapa varian ke produk yang sama.
     */
    public const PRODUCT_HEADINGS = [
        'nama_produk',
        'gambar',
        'kategori',
        'kode_sku_varian',
        'nama_varian',
        'atribut_varian',
        'harga',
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

    public const PRODUCT_UMUM_HEADINGS = [
        'nama_produk',
        'gambar',
        'kategori',
        'brand',
        'unit',
        'deskripsi',
        'atribut_produk',
        'aktif',
    ];

    public const PRODUCT_STOK_HEADINGS = [
        'kode_sku_varian',
        'nama_produk',
        'nama_varian',
        'atribut_varian',
        'harga',
        'stok_tersedia',
        'stok_po',
        'stok_minimum',
        'maks_pesanan',
    ];

    public const PRODUCT_HPP_HEADINGS = [
        'kode_sku_varian',
        'nama_produk',
        'biaya_tenaga_kerja',
        'biaya_overhead',
        'biaya_lain',
        'hasil_jadi',
        'margin_persen',
        'hapus_hpp',
        'kode_bahan_hpp',
        'qty_hpp',
        'kode_bahan',
        'qty_pakai',
    ];

    public const PRODUCT_IMPOR_HEADINGS = self::PRODUCT_HEADINGS;

    public function sheets(): array
    {
        return [
            new ProductTemplateArraySheet('template_impor', [self::PRODUCT_HEADINGS], 1),
            new ProductTemplateArraySheet('penjelasan_kolom', $this->descriptionRows(), -1),
        ];
    }

    /**
     * Contoh data untuk sheet template_impor (hanya dipakai dalam file contoh terpisah).
     */
    private function imporExampleRows(): array
    {
        return [
            self::PRODUCT_IMPOR_HEADINGS,
            ['kaos polos premium', '', 'kaos', 'KAOS-L-BLK', 'Large - Hitam', 'ukuran:large, warna:hitam', 150000, 'fashionku', 'pcs', 'Kaos katun premium', 'ya', 'bahan:katun, motif:polos', 10, 0, 2, 5, 5000, 2500, 0, 1, 30, 'tidak', 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
        ];
    }

    /**
     * Contoh data untuk sheet template_produk_umum (hanya dipakai dalam file contoh terpisah).
     */
    private function umumExampleRows(): array
    {
        return [
            self::PRODUCT_UMUM_HEADINGS,
            ['kaos polos premium', '', 'kaos', 'fashionku', 'pcs', 'Kaos katun premium', 'bahan:katun, motif:polos', 'ya'],
        ];
    }

    /**
     * Contoh data untuk sheet template_stok (hanya dipakai dalam file contoh terpisah).
     */
    private function stokExampleRows(): array
    {
        return [
            self::PRODUCT_STOK_HEADINGS,
            ['KAOS-L-BLK', 'kaos polos premium', 'Large - Hitam', 'ukuran:large, warna:hitam', 150000, 10, 0, 2, 5],
            ['KAOS-M-BLK', 'kaos polos premium', 'Medium - Hitam', 'ukuran:medium, warna:hitam', 150000, 8, 0, 2, 5],
        ];
    }

    /**
     * Contoh data untuk sheet template_hpp (hanya dipakai dalam file contoh terpisah).
     */
    private function hppExampleRows(): array
    {
        return [
            self::PRODUCT_HPP_HEADINGS,
            ['', 'kaos polos premium', 5000, 2500, 0, 1, 30, 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
        ];
    }

    private function umumDetailedExample(): array
    {
        return [
            self::PRODUCT_UMUM_HEADINGS,
            ['kaos polos premium', '', 'kaos', 'fashionku', 'pcs', 'Kaos katun premium', 'bahan:katun, motif:polos', 'ya'],
        ];
    }

    private function stokDetailedExample(): array
    {
        return [
            self::PRODUCT_STOK_HEADINGS,
            ['KAOS-L-BLK', 'kaos polos premium', 'Large - Hitam', 'ukuran:large, warna:hitam', 150000, 10, 0, 2, 5],
            ['KAOS-M-BLK', 'kaos polos premium', 'Medium - Hitam', 'ukuran:medium, warna:hitam', 155000, 6, 0, 2, 5],
            ['KAOS-L-WHT', 'kaos polos premium', 'Large - Putih', 'ukuran:large, warna:putih', 160000, 4, 0, 2, 5],
        ];
    }

    private function hppDetailedExample(): array
    {
        return [
            self::PRODUCT_HPP_HEADINGS,
            ['', 'kaos polos premium', 5000, 2500, 0, 1, 30, 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
            ['KAOS-L-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-001', 0.25],
            ['KAOS-L-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-002', 0.05],
            ['KAOS-M-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-001', 0.22],
        ];
    }

    private function descriptionRows(): array
    {
        return [
            ['PANDUAN IMPORT PRODUK (SATU SHEET)', '', '', ''],
            ['', '', '', 'Template dan contoh kasus menggunakan susunan kolom yang sama. Isi data pada sheet template_impor.'],
            ['Nama Kolom', 'Wajib / Opsional', 'Format Data', 'Keterangan'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk induk. Baris dengan nama_produk sama digabung menjadi satu produk (satu produk boleh punya beberapa varian).'],
            ['gambar', 'Opsional', 'Gambar dalam sel / URL', 'Tempel gambar ke sel atau isi URL/path gambar. Gambar pertama menjadi thumbnail produk.'],
            ['kategori', 'Wajib', 'Teks (nama daun)', 'Nama kategori daun yang sudah tersedia.'],
            ['kode_sku_varian', 'Wajib', 'Teks unik', 'SKU unik tiap varian. Inilah satu-satunya kode identitas: dipakai untuk mencocokkan data antar sheet dan memperbarui varian yang sudah ada.'],
            ['nama_varian', 'Opsional', 'Teks', 'Nama tampilan varian.'],
            ['atribut_varian', 'Opsional', 'atribut:nilai, ...', 'Atribut pembeda varian, mis. ukuran:large, warna:hitam.'],
            ['harga', 'Opsional', 'Angka >= 0', 'Harga jual varian.'],
            ['brand', 'Opsional', 'Teks', 'Merek produk.'],
            ['unit', 'Opsional', 'Teks maks 30', 'Satuan produk, mis. pcs atau set.'],
            ['deskripsi', 'Opsional', 'Teks panjang', 'Deskripsi produk.'],
            ['aktif', 'Opsional', 'ya/tidak', 'Status aktif produk. Default: ya.'],
            ['atribut_produk', 'Opsional', 'atribut:nilai, ...', 'Atribut tingkat produk, mis. bahan:katun, motif:polos.'],
            ['stok_tersedia', 'Opsional', 'Bulat >= 0', 'Stok fisik varian.'],
            ['stok_po', 'Opsional', 'Bulat >= 0', 'Stok pre-order varian.'],
            ['stok_minimum', 'Opsional', 'Bulat >= 0', 'Batas stok minimum untuk peringatan restock.'],
            ['maks_pesanan', 'Opsional', 'Bulat >= 1', 'Batas maksimum pembelian per pesanan.'],
            ['biaya_tenaga_kerja', 'Opsional', 'Angka >= 0', 'Biaya tenaga kerja per produksi.'],
            ['biaya_overhead', 'Opsional', 'Angka >= 0', 'Biaya overhead per produksi.'],
            ['biaya_lain', 'Opsional', 'Angka >= 0', 'Biaya produksi lain per produksi.'],
            ['hasil_jadi', 'Opsional', 'Angka > 0', 'Jumlah unit hasil produksi. HPP per unit dihitung dari total biaya dibagi hasil jadi.'],
            ['margin_persen', 'Opsional', 'Angka >= 0', 'Margin untuk harga jual saran.'],
            ['terapkan_harga_saran', 'Opsional', 'ya/tidak', 'Isi ya untuk menerapkan harga jual saran ke varian.'],
            ['hapus_hpp', 'Opsional', 'ya/tidak', 'Isi ya untuk menghapus resep dan biaya HPP yang sudah tersimpan.'],
            ['kode_bahan_hpp', 'Opsional', 'Kode dipisah ;', 'Resep bahan tingkat produk. Pasangkan urutannya dengan qty_hpp.'],
            ['qty_hpp', 'Opsional', 'Jumlah dipisah ;', 'Kuantitas resep bahan tingkat produk, dipisahkan dengan titik koma (;).'],
            ['kode_bahan', 'Opsional', 'Teks (satu kode)', 'Kode bahan untuk resep khusus varian. Harus ada di master bahan baku.'],
            ['qty_pakai', 'Opsional', 'Angka >= 0', 'Jumlah bahan yang dipakai untuk satu unit varian.'],
            ['', '', '', ''],
            ['CARA MENGISI', '', '', ''],
            ['Satu produk dengan beberapa varian', '', '', 'Ulangi nama_produk dan data umum produk pada setiap baris, lalu isi SKU dan data masing-masing variannya.'],
            ['HPP tingkat produk', '', '', 'Isi kolom biaya dan resep produk; kosongkan kode_sku_varian pada baris resep HPP.'],
            ['HPP tingkat varian', '', '', 'Isi kode_sku_varian, kode_bahan, dan qty_pakai untuk resep khusus varian.'],
            ['Contoh import', '', '', 'Gunakan sheet kasus sebagai referensi; salin baris data ke template_impor tanpa mengubah nama kolom.'],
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

        if (str_starts_with($this->title, 'penjelasan')) {
            ExcelWorkbookStyles::guide($sheet, $this->rows);

            return [];
        }

        ExcelWorkbookStyles::table($sheet, $lastColumn, $lastRow);

        if ($this->imageColumnIndex >= 0 && $lastRow > 1) {
            for ($row = 2; $row <= $lastRow; $row++) {
                $sheet->getRowDimension($row)->setRowHeight(80);
            }
        }

        if ($lastRow > 1) {
            foreach ($this->rows[0] as $index => $heading) {
                if (! in_array($heading, ['kode_sku_varian', 'kode_bahan_hpp', 'kode_bahan'], true)) {
                    continue;
                }

                $column = $this->columnLetter($index);
                $sheet->getStyle("{$column}2:{$column}{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('@');
            }
        }

        return [];
    }

    public function columnWidths(): array
    {
        if (str_starts_with($this->title, 'penjelasan')) {
            return ['A' => 28, 'B' => 20, 'C' => 28, 'D' => 85];
        }

        $widths = [
            'nama_produk' => 30,
            'gambar' => 14,
            'kategori' => 20,
            'kode_sku_varian' => 22,
            'nama_varian' => 26,
            'atribut_varian' => 34,
            'harga' => 15,
            'brand' => 20,
            'unit' => 14,
            'deskripsi' => 42,
            'aktif' => 12,
            'atribut_produk' => 32,
            'stok_tersedia' => 16,
            'stok_po' => 12,
            'stok_minimum' => 16,
            'maks_pesanan' => 16,
            'biaya_tenaga_kerja' => 18,
            'biaya_overhead' => 18,
            'biaya_lain' => 18,
            'hasil_jadi' => 14,
            'margin_persen' => 14,
            'terapkan_harga_saran' => 20,
            'hapus_hpp' => 14,
            'kode_bahan_hpp' => 22,
            'qty_hpp' => 18,
            'kode_bahan' => 18,
            'qty_pakai' => 16,
        ];

        $columns = [];

        foreach ($this->rows[0] ?? [] as $index => $heading) {
            $columns[$this->columnLetter($index)] = $index === $this->imageColumnIndex
                ? 14
                : ($widths[(string) $heading] ?? 20);
        }

        return $columns;
    }

    public function drawings(): array
    {
        if ($this->imageColumnIndex < 0 || count($this->rows) <= 1) {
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
