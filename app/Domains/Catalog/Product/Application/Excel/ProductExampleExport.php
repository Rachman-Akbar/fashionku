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

class ProductExampleExport implements Export, WithMultipleSheets
{
    public const CASE_UMUM = 'umum';

    public const CASE_STOK_HPP = 'stok-hpp';

    public const CASE_STOK_HPP_VARIAN = 'stok-hpp-varian';

    public const CASE_HPP_PRODUK = 'hpp-produk';

    public const CASE_HPP_VARIAN = 'hpp-varian';

    public const CASE_HPP_KEDUANYA = 'hpp-keduanya';

    public const CASE_SEMUA = 'semua';

    public function __construct(private string $case = self::CASE_SEMUA) {}

    public function sheets(): array
    {
        return match ($this->case) {
            self::CASE_UMUM => $this->umumSheets(),
            self::CASE_STOK_HPP => $this->stokHppSheets(),
            self::CASE_STOK_HPP_VARIAN => $this->stokHppVarianSheets(),
            self::CASE_HPP_PRODUK => $this->hppProdukSheets(),
            self::CASE_HPP_VARIAN => $this->hppVarianSheets(),
            self::CASE_HPP_KEDUANYA => $this->hppKeduanyaSheets(),
            default => $this->allCasesSheets(),
        };
    }

    private function umumSheets(): array
    {
        return [
            new ProductExampleArraySheet('template_produk_umum', $this->umumRows(), 1),
            new ProductExampleArraySheet('penjelasan_kolom', $this->umumDescriptionRows(), -1),
        ];
    }

    private function stokHppSheets(): array
    {
        return [
            new ProductExampleArraySheet('template_produk_umum', $this->umumRows(), 1),
            new ProductExampleArraySheet('template_stok', $this->stokSingleVariantRows(), -1),
            new ProductExampleArraySheet('template_hpp', $this->hppProductLevelRows(), -1),
            new ProductExampleArraySheet('penjelasan_kolom', $this->stokHppDescriptionRows(), -1),
        ];
    }

    private function stokHppVarianSheets(): array
    {
        return [
            new ProductExampleArraySheet('template_produk_umum', $this->umumRows(), 1),
            new ProductExampleArraySheet('template_stok', $this->stokMultiVariantRows(), -1),
            new ProductExampleArraySheet('template_hpp', $this->hppWithVariantRecipeRows(), -1),
            new ProductExampleArraySheet('penjelasan_kolom', $this->stokHppVarianDescriptionRows(), -1),
        ];
    }

    private function hppProdukSheets(): array
    {
        return [
            new ProductExampleArraySheet('template_produk_umum', $this->umumRows(), 1),
            new ProductExampleArraySheet('template_stok', $this->stokSingleVariantRows(), -1),
            new ProductExampleArraySheet('template_hpp', $this->hppProductLevelOnlyRows(), -1),
            new ProductExampleArraySheet('penjelasan_kolom', $this->hppProdukDescriptionRows(), -1),
        ];
    }

    private function hppVarianSheets(): array
    {
        return [
            new ProductExampleArraySheet('template_produk_umum', $this->umumRows(), 1),
            new ProductExampleArraySheet('template_stok', $this->stokMultiVariantRows(), -1),
            new ProductExampleArraySheet('template_hpp', $this->hppVarianLevelOnlyRows(), -1),
            new ProductExampleArraySheet('penjelasan_kolom', $this->hppVarianDescriptionRows(), -1),
        ];
    }

    private function hppKeduanyaSheets(): array
    {
        return [
            new ProductExampleArraySheet('template_produk_umum', $this->umumRows(), 1),
            new ProductExampleArraySheet('template_stok', $this->stokMultiVariantRows(), -1),
            new ProductExampleArraySheet('template_hpp', $this->hppBothLevelsRows(), -1),
            new ProductExampleArraySheet('penjelasan_kolom', $this->hppKeduanyaDescriptionRows(), -1),
        ];
    }

    private function allCasesSheets(): array
    {
        return [
            new ProductExampleArraySheet('01_produk_umum', $this->caseRows('Product umum', [[]]), 1),
            new ProductExampleArraySheet('02_umum_stock', $this->caseRows('Product umum + stock', [
                ['stok_tersedia' => 10],
            ]), 1),
            new ProductExampleArraySheet('03_umum_stock_hpp', $this->caseRows('Product umum + stock + HPP', [
                [
                    'stok_tersedia' => 8,
                    'biaya_tenaga_kerja' => 5000,
                    'biaya_overhead' => 2500,
                    'hasil_jadi' => 1,
                    'margin_persen' => 30,
                    'kode_bahan_hpp' => 'BHN-001; BHN-002',
                    'qty_hpp' => '0.25; 0.05',
                ],
            ]), 1),
            new ProductExampleArraySheet('04_umum_stock_hpp_harga', $this->caseRows('Product umum + stock + HPP + harga jual', [
                [
                    'harga' => 150000,
                    'stok_tersedia' => 8,
                    'biaya_tenaga_kerja' => 5000,
                    'biaya_overhead' => 2500,
                    'hasil_jadi' => 1,
                    'margin_persen' => 30,
                    'kode_bahan_hpp' => 'BHN-001; BHN-002',
                    'qty_hpp' => '0.25; 0.05',
                ],
            ]), 1),
            new ProductExampleArraySheet('05_produk_variant', $this->caseRows('Product + variant', [
                ['kode_sku_varian' => 'CASE05-S', 'nama_varian' => 'Small', 'atribut_varian' => 'ukuran:small'],
                ['kode_sku_varian' => 'CASE05-M', 'nama_varian' => 'Medium', 'atribut_varian' => 'ukuran:medium'],
            ]), 1),
            new ProductExampleArraySheet('06_variant_stock', $this->caseRows('Product + variant + stock', [
                ['kode_sku_varian' => 'CASE06-S', 'nama_varian' => 'Small', 'atribut_varian' => 'ukuran:small', 'stok_tersedia' => 5],
                ['kode_sku_varian' => 'CASE06-M', 'nama_varian' => 'Medium', 'atribut_varian' => 'ukuran:medium', 'stok_tersedia' => 3],
            ]), 1),
            new ProductExampleArraySheet('07_variant_stock_hpp', $this->caseRows('Product + variant + stock + HPP', [
                ['kode_sku_varian' => 'CASE07-S', 'nama_varian' => 'Small', 'atribut_varian' => 'ukuran:small', 'stok_tersedia' => 5, 'kode_bahan' => 'BHN-001', 'qty_pakai' => 0.25],
                ['kode_sku_varian' => 'CASE07-M', 'nama_varian' => 'Medium', 'atribut_varian' => 'ukuran:medium', 'stok_tersedia' => 3, 'kode_bahan' => 'BHN-002', 'qty_pakai' => 0.22],
            ]), 1),
            new ProductExampleArraySheet('08_variant_stock_hpp_harga', $this->caseRows('Product + variant + stock + HPP + harga jual', [
                ['kode_sku_varian' => 'CASE08-S', 'nama_varian' => 'Small', 'atribut_varian' => 'ukuran:small', 'harga' => 120000, 'stok_tersedia' => 8, 'kode_bahan' => 'BHN-001', 'qty_pakai' => 0.25],
                ['kode_sku_varian' => 'CASE08-M', 'nama_varian' => 'Medium', 'atribut_varian' => 'ukuran:medium', 'harga' => 125000, 'stok_tersedia' => 7, 'kode_bahan' => 'BHN-002', 'qty_pakai' => 0.22],
            ]), 1),
            new ProductExampleArraySheet('penjelasan_tiap_kasus', $this->allCasesDescriptionRows(), -1),
        ];
    }

    private function caseRows(string $productName, array $variantRows): array
    {
        $headings = ProductTemplateExport::PRODUCT_HEADINGS;
        $baseData = array_fill_keys($headings, '');
        $baseData = array_replace($baseData, [
            'nama_produk' => $productName,
            'kategori' => 'kaos',
            'brand' => 'fashionku',
            'unit' => 'pcs',
            'deskripsi' => "Contoh import: {$productName}",
            'aktif' => 'ya',
        ]);
        $rows = [$headings];

        foreach ($variantRows as $variantRow) {
            $rows[] = array_values(array_replace($baseData, $variantRow));
        }

        return $rows;
    }

    private function allCasesDescriptionRows(): array
    {
        return [
            ['PENJELASAN TIAP KASUS IMPORT PRODUK', '', '', ''],
            ['', '', '', 'Setiap sheet berisi satu skenario contoh. Salin data ke sheet template resmi yang sesuai sebelum import.'],
            ['Kasus', 'Nama sheet contoh', 'Data yang dicontohkan', 'Catatan'],
            ['1. Product umum', '01_produk_umum', 'Data umum produk.', 'Tanpa stock, HPP, dan harga jual. SKU varian default dibuat otomatis dari nama produk.'],
            ['2. Product umum + stock', '02_umum_stock', 'Produk umum dan stock default.', 'Harga jual dan HPP dikosongkan; SKU varian default dibuat otomatis.'],
            ['3. Product umum + stock + HPP', '03_umum_stock_hpp', 'Produk umum, stock, dan HPP.', 'Harga jual dikosongkan; HPP tingkat produk; SKU varian default dibuat otomatis.'],
            ['4. Product umum + stock + HPP + harga jual', '04_umum_stock_hpp_harga', 'Produk umum, stock, HPP, dan harga jual.', 'HPP tingkat produk; harga jual Rp150.000; SKU varian default dibuat otomatis.'],
            ['5. Product + variant', '05_produk_variant', 'Produk dengan varian Small dan Medium.', 'Stock, HPP, dan harga jual dikosongkan.'],
            ['6. Product + variant + stock', '06_variant_stock', 'Produk, dua varian, dan stock.', 'HPP dan harga jual dikosongkan.'],
            ['7. Product + variant + stock + HPP', '07_variant_stock_hpp', 'Produk, varian, stock, dan HPP.', 'HPP resep dicontohkan per varian; harga jual dikosongkan.'],
            ['8. Product + variant + stock + HPP + harga jual', '08_variant_stock_hpp_harga', 'Produk, varian, stock, HPP, dan harga jual.', 'HPP resep dan harga jual dicontohkan per varian.'],
        ];
    }

    private function umumRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_UMUM_HEADINGS,
            ['kaos polos premium', '', 'kaos', 'fashionku', 'pcs', 'Kaos katun premium', 'bahan:katun, motif:polos', 'ya'],
        ];
    }

    private function stokSingleVariantRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_STOK_HEADINGS,
            ['KAOS-POLOS', 'kaos polos premium', 'Default', '', 150000, 25, 0, 5, 10],
        ];
    }

    private function stokMultiVariantRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_STOK_HEADINGS,
            ['KAOS-L-BLK', 'kaos polos premium', 'Large - Hitam', 'ukuran:large, warna:hitam', 150000, 10, 0, 2, 5],
            ['KAOS-M-BLK', 'kaos polos premium', 'Medium - Hitam', 'ukuran:medium, warna:hitam', 150000, 8, 0, 2, 5],
            ['KAOS-L-WHT', 'kaos polos premium', 'Large - Putih', 'ukuran:large, warna:putih', 160000, 4, 0, 2, 5],
        ];
    }

    private function hppProductLevelRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_HPP_HEADINGS,
            ['', 'kaos polos premium', 5000, 2500, 0, 1, 30, 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
        ];
    }

    private function hppWithVariantRecipeRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_HPP_HEADINGS,
            ['', 'kaos polos premium', 5000, 2500, 0, 1, 30, 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
            ['KAOS-L-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-001', 0.25],
            ['KAOS-L-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-002', 0.05],
            ['KAOS-M-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-001', 0.22],
        ];
    }

    private function hppProductLevelOnlyRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_HPP_HEADINGS,
            ['', 'kaos polos premium', 5000, 2500, 0, 1, 30, 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
        ];
    }

    private function hppVarianLevelOnlyRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_HPP_HEADINGS,
            ['KAOS-L-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-001', 0.25],
            ['KAOS-L-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-002', 0.05],
            ['KAOS-M-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-001', 0.22],
            ['KAOS-L-WHT', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-001', 0.25],
        ];
    }

    private function hppBothLevelsRows(): array
    {
        return [
            ProductTemplateExport::PRODUCT_HPP_HEADINGS,
            ['', 'kaos polos premium', 5000, 2500, 0, 1, 30, 'tidak', 'BHN-001; BHN-002', '0.25; 0.05', '', ''],
            ['KAOS-L-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-003', 0.10],
            ['KAOS-M-BLK', 'kaos polos premium', '', '', '', '', '', '', '', '', 'BHN-003', 0.08],
        ];
    }

    private function umumDescriptionRows(): array
    {
        return [
            ['=== KASUS 1: PRODUK UMUM SAJA ===', '', '', ''],
            ['', '', '', 'Hanya data master produk tanpa stok dan tanpa HPP. Cocok untuk katalog awal.'],
            ['', '', '', 'Sheet yang diisi: template_produk_umum'],
            ['', '', '', ''],
            ['Nama Kolom', 'Wajib / Opsional', 'Format Data', 'Keterangan'],
            ['nama_produk', 'Wajib', 'Teks unik', 'Nama produk, mis. kaos polos premium. Baris dengan nama sama menjadi satu produk.'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk induk.'],
            ['kategori', 'Wajib', 'Teks (nama daun)', 'Nama kategori yang sudah ada di database.'],
            ['brand', 'Opsional', 'Teks', 'Merek produk.'],
            ['unit', 'Opsional', 'Teks maks 30', 'Satuan, mis. pcs atau set.'],
            ['deskripsi', 'Opsional', 'Teks panjang', 'Deskripsi produk.'],
            ['atribut_produk', 'Opsional', 'atribut:nilai, ...', 'Atribut tingkat produk, mis. bahan:katun, motif:polos.'],
            ['aktif', 'Opsional', 'ya/tidak', 'Status aktif. Default: ya.'],
            ['gambar', 'Opsional', 'Gambar dalam sel', 'Tempel gambar langsung ke sel.'],
        ];
    }

    private function stokHppDescriptionRows(): array
    {
        return [
            ['=== KASUS 2: STOK + HPP (TANPA VARIAN) ===', '', '', ''],
            ['', '', '', 'Produk dengan 1 varian default, stok diisi, dan HPP tingkat produk.'],
            ['', '', '', 'Sheet yang diisi: template_produk_umum, template_stok, template_hpp'],
            ['', '', '', 'Semua sheet dihubungkan oleh kode_sku_varian yang sama; nama_produk dipakai untuk mengelompokkan varian.'],
            ['', '', '', ''],
            ['=== template_produk_umum ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — nama produk induk.'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk.'],
            ['kategori', 'Wajib', 'Teks', 'Nama kategori daun.'],
            ['', '', '', ''],
            ['=== template_stok ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama dengan sheet umum.'],
            ['kode_sku_varian', 'Opsional', 'Teks', 'Kosongkan untuk varian default (hanya 1 baris); isi untuk varian tertentu.'],
            ['harga', 'Opsional', 'Angka >= 0', 'Harga jual.'],
            ['stok_tersedia', 'Opsional', 'Bulat >= 0', 'Stok fisik.'],
            ['', '', '', ''],
            ['=== template_hpp ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama dengan sheet umum.'],
            ['kode_sku_varian', 'Opsional', 'Teks', 'Kosongkan untuk HPP tingkat produk (semua varian).'],
            ['biaya_tenaga_kerja', 'Opsional', 'Angka >= 0', 'Biaya tenaga kerja per produksi.'],
            ['biaya_overhead', 'Opsional', 'Angka >= 0', 'Biaya overhead per produksi.'],
            ['biaya_lain', 'Opsional', 'Angka >= 0', 'Biaya produksi lain.'],
            ['hasil_jadi', 'Opsional', 'Angka > 0', 'Jumlah unit hasil produksi.'],
            ['margin_persen', 'Opsional', 'Angka >= 0', 'Margin untuk harga saran.'],
            ['kode_bahan_hpp', 'Opsional', 'Kode dipisah ;', 'Resep bahan tingkat produk, mis. BHN-001; BHN-002.'],
            ['qty_hpp', 'Opsional', 'Jumlah dipisah ;', 'Kuantitas bahan, mis. 0.25; 0.05.'],
        ];
    }

    private function stokHppVarianDescriptionRows(): array
    {
        return [
            ['=== KASUS 3: STOK + HPP + VARIAN ===', '', '', ''],
            ['', '', '', 'Produk dengan beberapa varian, stok per varian, dan resep HPP per varian.'],
            ['', '', '', 'Sheet yang diisi: template_produk_umum, template_stok, template_hpp'],
            ['', '', '', 'Semua sheet dihubungkan oleh kode_sku_varian yang sama; nama_produk dipakai untuk mengelompokkan varian.'],
            ['', '', '', 'Varian dibedakan oleh kode_sku_varian dan atribut_varian.'],
            ['', '', '', ''],
            ['=== template_produk_umum ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — satu baris header, varian dibedakan oleh kode_sku_varian.'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk induk.'],
            ['kategori', 'Wajib', 'Teks', 'Nama kategori daun.'],
            ['', '', '', ''],
            ['=== template_stok ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama di semua baris varian.'],
            ['kode_sku_varian', 'Opsional', 'Teks unik', 'SKU per varian, mis. KAOS-L-BLK, KAOS-M-BLK.'],
            ['nama_varian', 'Opsional', 'Teks', 'Nama tampilan varian.'],
            ['atribut_varian', 'Opsional', 'atribut:nilai, ...', 'ukuran:large, warna:hitam.'],
            ['harga', 'Opsional', 'Angka >= 0', 'Harga jual per varian.'],
            ['stok_tersedia', 'Opsional', 'Bulat >= 0', 'Stok fisik per varian.'],
            ['', '', '', ''],
            ['=== template_hpp ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama di semua baris.'],
            ['kode_sku_varian', 'Opsional', 'Teks', 'Isi untuk resep khusus per SKU, kosongkan untuk resep tingkat produk.'],
            ['biaya_tenaga_kerja', 'Opsional', 'Angka >= 0', 'Biaya tenaga kerja tingkat produk.'],
            ['kode_bahan', 'Opsional', 'Teks (satu kode)', 'Resep bahan khusus per SKU, mis. BHN-001.'],
            ['qty_pakai', 'Opsional', 'Angka > 0', 'Kuantitas pemakaian bahan per unit varian.'],
        ];
    }

    private function hppProdukDescriptionRows(): array
    {
        return [
            ['=== KASUS: HPP TINGKAT PRODUK SAJA ===', '', '', ''],
            ['', '', '', 'Biaya produksi dan resep bahan diterapkan pada tingkat produk (semua varian condivaikan HPP yang sama).'],
            ['', '', '', 'Sheet yang diisi: template_produk_umum, template_stok, template_hpp'],
            ['', '', '', 'Pada sheet template_hpp, kolom kode_sku_varian dikosongkan karena HPP berlaku untuk seluruh varian.'],
            ['', '', '', ''],
            ['=== template_produk_umum ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — nama produk induk.'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk.'],
            ['kategori', 'Wajib', 'Teks', 'Nama kategori daun.'],
            ['', '', '', ''],
            ['=== template_stok ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama dengan sheet umum.'],
            ['kode_sku_varian', 'Opsional', 'Teks', 'Kosongkan untuk varian default (hanya 1 baris); isi untuk varian tertentu.'],
            ['harga', 'Opsional', 'Angka >= 0', 'Harga jual.'],
            ['stok_tersedia', 'Opsional', 'Bulat >= 0', 'Stok fisik.'],
            ['', '', '', ''],
            ['=== template_hpp (tingkat produk) ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama dengan sheet umum.'],
            ['kode_sku_varian', 'Kosongkan', 'Teks', 'Kosongkan karena HPP berlaku tingkat produk, bukan per varian.'],
            ['biaya_tenaga_kerja', 'Opsional', 'Angka >= 0', 'Biaya tenaga kerja per produksi.'],
            ['biaya_overhead', 'Opsional', 'Angka >= 0', 'Biaya overhead per produksi.'],
            ['biaya_lain', 'Opsional', 'Angka >= 0', 'Biaya produksi lain.'],
            ['hasil_jadi', 'Opsional', 'Angka > 0', 'Jumlah unit hasil produksi.'],
            ['margin_persen', 'Opsional', 'Angka >= 0', 'Margin untuk harga saran.'],
            ['kode_bahan_hpp', 'Opsional', 'Kode dipisah ;', 'Resep bahan tingkat produk, mis. BHN-001; BHN-002.'],
            ['qty_hpp', 'Opsional', 'Jumlah dipisah ;', 'Kuantitas bahan, mis. 0.25; 0.05.'],
            ['kode_bahan', 'Kosongkan', 'Teks', 'Kosongkan (tidak dipakai untuk HPP tingkat produk).'],
            ['qty_pakai', 'Kosongkan', 'Angka', 'Kosongkan (tidak dipakai untuk HPP tingkat produk).'],
        ];
    }

    private function hppVarianDescriptionRows(): array
    {
        return [
            ['=== KASUS: HPP TINGKAT VARIAN SAJA ===', '', '', ''],
            ['', '', '', 'Resep bahan khusus diterapkan pada tingkat varian (setiap varian punya resep bahan sendiri).'],
            ['', '', '', 'Sheet yang diisi: template_produk_umum, template_stok, template_hpp'],
            ['', '', '', 'Pada sheet template_hpp, kolom kode_sku_varian diisi untuk setiap varian. Biaya produksi tingkat produk (biaya_tenaga_kerja, dll.) dikosongkan.'],
            ['', '', '', ''],
            ['=== template_produk_umum ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — nama produk induk.'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk.'],
            ['kategori', 'Wajib', 'Teks', 'Nama kategori daun.'],
            ['', '', '', ''],
            ['=== template_stok ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama di semua baris varian.'],
            ['kode_sku_varian', 'Opsional', 'Teks unik', 'SKU per varian, mis. KAOS-L-BLK, KAOS-M-BLK, KAOS-L-WHT.'],
            ['nama_varian', 'Opsional', 'Teks', 'Nama tampilan varian.'],
            ['atribut_varian', 'Opsional', 'atribut:nilai, ...', 'ukuran:large, warna:hitam.'],
            ['harga', 'Opsional', 'Angka >= 0', 'Harga jual per varian.'],
            ['stok_tersedia', 'Opsional', 'Bulat >= 0', 'Stok fisik per varian.'],
            ['', '', '', ''],
            ['=== template_hpp (tingkat varian) ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama di semua baris.'],
            ['kode_sku_varian', 'Wajib', 'Teks', 'Isi SKU varian, mis. KAOS-L-BLK. Resep khusus per varian.'],
            ['biaya_tenaga_kerja', 'Kosongkan', 'Angka', 'Kosongkan (tidak ada biaya produksi tingkat produk).'],
            ['biaya_overhead', 'Kosongkan', 'Angka', 'Kosongkan.'],
            ['biaya_lain', 'Kosongkan', 'Angka', 'Kosongkan.'],
            ['hasil_jadi', 'Kosongkan', 'Angka', 'Kosongkan.'],
            ['margin_persen', 'Kosongkan', 'Angka', 'Kosongkan.'],
            ['kode_bahan_hpp', 'Kosongkan', 'Teks', 'Kosongkan (tidak ada resep tingkat produk).'],
            ['qty_hpp', 'Kosongkan', 'Jumlah', 'Kosongkan.'],
            ['kode_bahan', 'Opsional', 'Teks (satu kode)', 'Resep bahan khusus per SKU, mis. BHN-001, BHN-002, BHN-003.'],
            ['qty_pakai', 'Opsional', 'Angka > 0', 'Kuantitas pemakaian bahan per unit varian.'],
        ];
    }

    private function hppKeduanyaDescriptionRows(): array
    {
        return [
            ['=== KASUS: HPP TINGKAT PRODUK DAN VARIAN BERSAMAAN ===', '', '', ''],
            ['', '', '', 'Biaya produksi tingkat produk diterapkan pada semua varian, ditambah resep bahan khusus per varian.'],
            ['', '', '', 'Sheet yang diisi: template_produk_umum, template_stok, template_hpp'],
            ['', '', '', 'Sheet template_hpp berisi 2 jenis baris: baris tanpa kode_sku_varian (HPP tingkat produk) dan baris dengan kode_sku_varian (resep khusus per varian).'],
            ['', '', '', ''],
            ['=== template_produk_umum ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — nama produk induk.'],
            ['nama_produk', 'Wajib', 'Teks', 'Nama produk.'],
            ['kategori', 'Wajib', 'Teks', 'Nama kategori daun.'],
            ['', '', '', ''],
            ['=== template_stok ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama di semua baris varian.'],
            ['kode_sku_varian', 'Opsional', 'Teks unik', 'SKU per varian, mis. KAOS-L-BLK, KAOS-M-BLK.'],
            ['nama_varian', 'Opsional', 'Teks', 'Nama tampilan varian.'],
            ['atribut_varian', 'Opsional', 'atribut:nilai, ...', 'ukuran:large, warna:hitam.'],
            ['harga', 'Opsional', 'Angka >= 0', 'Harga jual per varian.'],
            ['stok_tersedia', 'Opsional', 'Bulat >= 0', 'Stok fisik per varian.'],
            ['', '', '', ''],
            ['=== template_hpp (produk + varian) ===', '', '', ''],
            ['nama_produk', 'Wajib', 'Teks', 'kaos polos premium — sama di semua baris.'],
            ['kode_sku_varian', 'Opsional', 'Teks', 'Kosongkan = HPP tingkat produk. Isi SKU = resep khusus per varian.'],
            ['biaya_tenaga_kerja', 'Opsional', 'Angka >= 0', 'Diisi hanya pada baris HPP tingkat produk (tanpa kode_sku_varian).'],
            ['kode_bahan_hpp', 'Opsional', 'Kode dipisah ;', 'Resep bahan tingkat produk, diisi hanya pada baris tanpa kode_sku_varian.'],
            ['qty_hpp', 'Opsional', 'Jumlah dipisah ;', 'Kuantitas bahan tingkat produk, diisi hanya pada baris tanpa kode_sku_varian.'],
            ['kode_bahan', 'Opsional', 'Teks (satu kode)', 'Resep bahan khusus per SKU, diisi pada baris dengan kode_sku_varian.'],
            ['qty_pakai', 'Opsional', 'Angka > 0', 'Kuantitas pemakaian bahan per unit varian.'],
        ];
    }
}

final class ProductExampleArraySheet implements FromArray, WithColumnWidths, WithDrawings, WithStyles, WithTitle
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
        $widths = [18, 14, 30, 20, 22, 26, 34, 15, 20, 14, 42, 12, 32, 16, 12, 16, 16, 18, 18, 18, 14, 14, 20, 14, 22, 18, 18, 16];
        if (str_starts_with($this->title, 'penjelasan')) {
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
