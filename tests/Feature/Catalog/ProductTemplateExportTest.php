<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Product\Application\Excel\ProductTemplateExport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ProductTemplateExportTest extends TestCase
{
    public function test_product_template_includes_product_costing_and_variant_recipe_columns(): void
    {
        $sheets = (new ProductTemplateExport)->sheets();
        $sheetNames = array_map(static fn ($sheet): string => $sheet->title(), $sheets);
        $productHeadings = $sheets[0]->array()[0];

        $this->assertSame('template_produk', $sheetNames[0]);
        $this->assertNotContains('template_resep_hpp', $sheetNames);
        $this->assertSame(['kode_bahan_hpp', 'qty_hpp', 'kode_bahan', 'qty_pakai'], array_slice($productHeadings, -4));
        $this->assertContains('unit', $productHeadings);
        $this->assertContains('atribut_produk', $productHeadings);
        $this->assertContains('stok_tersedia', $productHeadings);
        $this->assertContains('stok_minimum', $productHeadings);
        $this->assertContains('biaya_tenaga_kerja', $productHeadings);
        $this->assertContains('terapkan_harga_saran', $productHeadings);
    }

    public function test_hpp_examples_separate_product_costing_from_variant_recipes(): void
    {
        $sheets = (new ProductTemplateExport)->sheets();
        $examples = [];
        foreach ($sheets as $sheet) {
            $examples[$sheet->title()] = $sheet->array();
        }

        $this->assertSame($examples['template_produk'][0], $examples['contoh_produk_hpp'][0]);
        $this->assertSame('BHN-001; BHN-002', $examples['contoh_produk_hpp'][1][26]);
        $this->assertSame('0.25; 0.05', $examples['contoh_produk_hpp'][1][27]);
        $this->assertSame('KAOS-L-BLK', $examples['contoh_produk_varian_hpp'][1][4]);
        $this->assertSame('KAOS-L-BLK', $examples['contoh_produk_varian_hpp'][2][4]);
        $this->assertSame('BHN-002', $examples['contoh_produk_varian_hpp'][2][28]);

        $descriptions = collect($examples['penjelasan_kolom']);
        $materialDescription = $descriptions->firstWhere(0, 'kode_bahan');
        $this->assertStringContainsString('per SKU', $materialDescription[3]);
        $this->assertStringContainsString('tab HPP manual', $descriptions->firstWhere(0, 'kode_bahan_hpp')[3]);
        $this->assertStringContainsString('satuan bahan', $descriptions->firstWhere(0, 'qty_pakai')[3]);
    }

    public function test_product_example_and_description_sheets_have_readable_layouts(): void
    {
        $sheets = (new ProductTemplateExport)->sheets();

        $worksheet = (new Spreadsheet)->getActiveSheet();
        $sheets[3]->styles($worksheet);
        $this->assertSame('A1:AD2', $worksheet->getAutoFilter()->getRange());
        $this->assertSame('@', $worksheet->getStyle('A2')->getNumberFormat()->getFormatCode());
        $this->assertSame(30, $sheets[3]->columnWidths()['C']);

        $sheets[5]->styles($worksheet);
        $this->assertSame('A1:D36', $worksheet->getAutoFilter()->getRange());
        $this->assertSame(85, $sheets[5]->columnWidths()['D']);
    }
}
