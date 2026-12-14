<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Product\Application\Excel\ProductExampleExport;
use App\Domains\Catalog\Product\Application\Excel\ProductImport;
use App\Domains\Catalog\Product\Application\Excel\ProductTemplateExport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ProductTemplateExportTest extends TestCase
{
    public function test_all_product_examples_are_available_in_one_multi_sheet_workbook(): void
    {
        $sheets = (new ProductExampleExport(ProductExampleExport::CASE_SEMUA))->sheets();
        $sheetNames = array_map(static fn ($sheet): string => $sheet->title(), $sheets);

        $this->assertSame([
            '01_produk_umum',
            '02_umum_stock',
            '03_umum_stock_hpp',
            '04_umum_stock_hpp_harga',
            '05_produk_variant',
            '06_variant_stock',
            '07_variant_stock_hpp',
            '08_variant_stock_hpp_harga',
            'penjelasan_tiap_kasus',
        ], $sheetNames);
        $this->assertCount(9, $sheets);

        foreach (array_slice($sheets, 0, 8) as $sheet) {
            $this->assertSame(ProductTemplateExport::PRODUCT_HEADINGS, $sheet->array()[0]);
        }

        $explanation = implode(' ', array_map(
            static fn (array $row): string => implode(' ', $row),
            $sheets[8]->array(),
        ));
        $this->assertStringContainsString('8. Product + variant + stock + HPP + harga jual', $explanation);
    }

    public function test_product_template_matches_example_case_columns_in_one_import_sheet(): void
    {
        $sheets = (new ProductTemplateExport)->sheets();
        $sheetNames = array_map(static fn ($sheet): string => $sheet->title(), $sheets);

        $this->assertSame([
            'template_impor',
            'penjelasan_kolom',
        ], $sheetNames);
        $headings = $sheets[0]->array()[0];
        $this->assertSame(ProductTemplateExport::PRODUCT_HEADINGS, $headings);
        $this->assertContains('terapkan_harga_saran', $headings);
        $this->assertContains('hapus_hpp', $headings);

        foreach (array_slice((new ProductExampleExport(ProductExampleExport::CASE_SEMUA))->sheets(), 0, 8) as $exampleSheet) {
            $this->assertSame($headings, $exampleSheet->array()[0]);
        }

        $import = new ProductImport;
        $this->assertSame(['template_impor'], $import->selectImportSheets(['template_impor', 'penjelasan_kolom']));
    }

    public function test_penjelasan_kolom_describes_the_combined_template(): void
    {
        $sheets = (new ProductTemplateExport)->sheets();
        $descriptions = collect($sheets[1]->array());
        $descriptionText = implode(' ', array_map(fn ($row) => implode(' ', $row), $descriptions->toArray()));

        $this->assertStringContainsString('SATU SHEET', $descriptions->first()[0]);
        $this->assertStringContainsString('template_impor', $descriptionText);
        $this->assertStringContainsString('terapkan_harga_saran', $descriptionText);
        $this->assertStringContainsString('hapus_hpp', $descriptionText);
        $this->assertStringContainsString('satu-satunya kode identitas', $descriptionText);
    }

    public function test_example_rows_align_with_headings(): void
    {
        $sheets = (new ProductTemplateExport)->sheets();

        foreach ($sheets as $sheet) {
            $rows = $sheet->array();
            $headings = $rows[0];
            foreach (array_slice($rows, 1) as $row) {
                $this->assertCount(count($headings), $row, "Data rows in {$sheet->title()} must align with headings.");
            }
        }
    }

    public function test_penjelasan_kolom_has_readable_layout(): void
    {
        $sheets = (new ProductTemplateExport)->sheets();

        $worksheet = (new Spreadsheet)->getActiveSheet();
        $sheets[1]->styles($worksheet);
        $this->assertContains('A1:D1', $worksheet->getMergeCells());
        $this->assertSame(85, $sheets[1]->columnWidths()['D']);
    }
}
