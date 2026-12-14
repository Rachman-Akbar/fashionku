<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Domains\Catalog\Category\Application\Excel\CategoryTemplateExport;
use App\Domains\Shared\Excel\Application\Templates\TemplateExampleExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class ExcelTemplateStructureTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_template_contains_only_blank_template_and_column_explanation_sheets(): void
    {
        $sheets = (new CategoryTemplateExport)->sheets();

        $this->assertSame(
            ['template', 'penjelasan kolom'],
            array_map(fn ($sheet) => $sheet->title(), $sheets),
        );
        $this->assertCount(1, $sheets[0]->array());
    }

    public function test_example_case_is_available_as_a_separate_workbook(): void
    {
        $sheets = (new TemplateExampleExport(new CategoryTemplateExport))->sheets();

        $this->assertCount(1, $sheets);
        $this->assertSame('contoh import', $sheets[0]->title());
        $this->assertSame('kategori_level_1', $sheets[0]->array()[0][0]);
        $this->assertSame('pakaian', $sheets[0]->array()[1][0]);
    }

    public function test_non_product_example_download_route_returns_an_excel_file(): void
    {
        $this->actingAsSeller();

        $response = $this->get('/api/v1/excel/category/examples/default');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->assertHeader('content-disposition', 'attachment; filename=category-contoh-import-default.xlsx');
    }

    public function test_product_all_examples_download_as_one_excel_file(): void
    {
        $this->actingAsSeller();

        $response = $this->get('/api/v1/excel/product/examples/semua');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->assertHeader('content-disposition', 'attachment; filename=product-contoh-import-semua.xlsx');
    }
}
