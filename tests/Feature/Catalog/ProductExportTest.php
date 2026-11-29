<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Product\Application\Excel\ProductExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ProductExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_uses_sku_only_and_a_readable_image_value(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/AF/9k1wAAAAAElFTkSuQmCC');
        Storage::disk('public')->put('products/lokal.png', $png);

        $categoryId = $this->createCategory();
        $localId = $this->createProduct($categoryId, 'Produk Lokal', 'products/lokal.png', 'SKU-LOKAL');
        $remoteId = $this->createProduct($categoryId, 'Produk Remote', 'https://cdn.example.com/foto.png', 'SKU-REMOTE');

        $path = storage_path('app/export-test.xlsx');
        @unlink($path);
        file_put_contents($path, Excel::raw(new ProductExport, \Maatwebsite\Excel\Excel::XLSX));

        try {
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getSheetByName('produk');
            $rows = $sheet->toArray(null, true, true, false);
            $headings = $rows[0];

            $this->assertNotContains('kode_produk', $headings);
            $this->assertSame('nama_produk', $headings[0]);
            $this->assertSame('kode_sku_varian', $headings[3]);

            $byName = [];
            foreach (array_slice($rows, 1) as $row) {
                $byName[(string) $row[0]] = $row;
            }

            $this->assertSame('https://cdn.example.com/foto.png', $byName['Produk Remote'][1]);
            $this->assertStringEndsWith('/storage/products/lokal.png', (string) $byName['Produk Lokal'][1]);
            $this->assertStringStartsWith('http', (string) $byName['Produk Lokal'][1]);
            $this->assertSame('SKU-LOKAL', $byName['Produk Lokal'][3]);

            $anchors = [];
            foreach ($sheet->getDrawingCollection() as $drawing) {
                $anchors[] = $drawing->getCoordinates();
            }
            $this->assertContains('B2', $anchors);
            $this->assertNotContains('B3', $anchors);
        } finally {
            @unlink($path);
        }
    }

    private function createCategory(): int
    {
        return (int) DB::table('categories')->insertGetId([
            'parent_scope_id' => 0,
            'level' => 1,
            'name' => 'Kaos',
            'slug' => 'kaos',
            'full_slug' => 'kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createProduct(int $categoryId, string $name, ?string $thumbnail, string $sku): int
    {
        $productId = (int) DB::table('products')->insertGetId([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)),
            'primary_category_id' => $categoryId,
            'thumbnail' => $thumbnail,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('product_variants')->insert([
            'product_id' => $productId,
            'sku' => $sku,
            'name' => 'Default',
            'is_default' => true,
            'price' => 10000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $productId;
    }
}
