<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Category\Application\Excel\CategoryExport;
use App\Domains\Catalog\Category\Application\Excel\CategoryImport;
use App\Domains\Catalog\Category\Application\Excel\CategoryTemplateExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class CategoryExcelTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private string $png;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/AF/9k1wAAAAAElFTkSuQmCC');
    }

    public function test_category_import_creates_hierarchy_and_attaches_embedded_image(): void
    {
        $workbook = $this->makeWorkbook([
            ['pakaian', '', '', '', 1, 'ya', 'ya'],
            ['pakaian', 'atasan', 'kaos', '', 1, 'ya', 'ya'],
        ], [
            // Gambar disematkan pada baris 2 (kategori level 1) dan baris 3 (level 3).
            2 => $this->png,
            3 => $this->png,
        ]);

        $import = $this->importWorkbook($workbook);

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));

        $root = DB::table('categories')->where('name', 'pakaian')->whereNull('parent_id')->first();
        $child = DB::table('categories')->where('name', 'kaos')->first();

        $this->assertNotNull($root);
        $this->assertNotNull($child);
        $this->assertSame((int) $root->id, (int) $child->parent_id === 0 ? null : (int) DB::table('categories')->where('name', 'atasan')->value('parent_id'));
        $this->assertSame(3, (int) $child->level);
        $this->assertNotEmpty($root->image_url, 'Gambar kategori level 1 harus tersimpan.');
        $this->assertNotEmpty($child->image_url, 'Gambar kategori level 3 harus tersimpan.');
        Storage::disk('public')->assertExists($root->image_url);
        Storage::disk('public')->assertExists($child->image_url);
    }

    public function test_category_import_reads_image_url_cell(): void
    {
        $remote = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Http::fake([
            'cdn.example.com/*' => Http::response($remote, 200, ['Content-Type' => 'image/png']),
        ]);

        $workbook = $this->makeWorkbook([
            ['elektronik', 'audio', 'headphone', 'https://cdn.example.com/headphone.png', 1, 'ya', 'ya'],
        ]);

        $import = $this->importWorkbook($workbook);

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
        $this->assertSame([], $import->getWarnings());

        $category = DB::table('categories')->where('name', 'headphone')->first();
        $this->assertNotNull($category);
        Storage::disk('public')->assertExists($category->image_url);
    }

    public function test_category_import_keeps_row_when_image_cannot_be_read(): void
    {
        Http::fake(['cdn.example.com/*' => Http::response('', 404)]);

        $workbook = $this->makeWorkbook([
            ['elektronik', '', '', 'https://cdn.example.com/hilang.png', 1, 'ya', 'ya'],
        ]);

        $import = $this->importWorkbook($workbook);

        $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
        $this->assertDatabaseHas('categories', ['name' => 'elektronik']);
        $this->assertCount(1, $import->getWarnings());
        $this->assertStringContainsString('Gambar tidak dapat diimpor', $import->getWarnings()[0]['message']);
    }

    public function test_category_export_preserves_name_case_and_writes_readable_image_value(): void
    {
        Storage::disk('public')->put('categories/lokal.png', $this->png);

        $rootId = $this->createCategory('Pakaian', null, 1, 'categories/lokal.png');
        $this->createCategory('Atasan', $rootId, 2);

        $path = storage_path('app/category-export-test.xlsx');
        @unlink($path);
        file_put_contents($path, Excel::raw(new CategoryExport, \Maatwebsite\Excel\Excel::XLSX));

        try {
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getSheet(0);
            $rows = $sheet->toArray(null, true, true, false);

            $this->assertSame(CategoryTemplateExport::class ? [
                'kategori_level_1',
                'kategori_level_2',
                'kategori_level_3',
                'image_url',
                'sort_order',
                'aktif',
                'visible_in_menu',
            ] : [], $rows[0]);

            $byName = [];
            foreach (array_slice($rows, 1) as $row) {
                $byName[(string) ($row[2] ?: ($row[1] ?: $row[0]))] = $row;
            }

            $this->assertArrayHasKey('Pakaian', $byName, 'Nama kategori tidak boleh di-lowercase saat export.');
            $this->assertStringEndsWith('/storage/categories/lokal.png', (string) $byName['Pakaian'][3]);

            $anchors = [];
            foreach ($sheet->getDrawingCollection() as $drawing) {
                $anchors[] = $drawing->getCoordinates();
            }
            $this->assertContains('D2', $anchors);
        } finally {
            @unlink($path);
        }
    }

    public function test_category_export_then_import_round_trip_keeps_image(): void
    {
        Storage::disk('public')->put('categories/rt.png', $this->png);
        $rootId = $this->createCategory('Pakaian', null, 1, 'categories/rt.png');
        $this->createCategory('Atasan', $rootId, 2);

        $path = storage_path('app/category-roundtrip.xlsx');
        @unlink($path);
        file_put_contents($path, Excel::raw(new CategoryExport, \Maatwebsite\Excel\Excel::XLSX));

        try {
            $import = $this->importWorkbook($path);
            $this->assertSame(0, $import->getFailedCount(), json_encode($import->getErrors()));
            $this->assertSame([], $import->getWarnings());

            $root = DB::table('categories')->where('name', 'Pakaian')->whereNull('parent_id')->first();
            $this->assertSame('categories/rt.png', $root->image_url);
            $this->assertSame(1, DB::table('categories')->where('name', 'Pakaian')->count());
        } finally {
            @unlink($path);
        }
    }

    public function test_category_import_and_export_work_through_http_endpoints(): void
    {
        $this->actingAsSeller();

        $workbook = $this->makeWorkbook([
            ['pakaian', 'atasan', 'kaos'],
        ]);

        $response = $this->postJson('/api/v1/excel/category/import', [
            'file' => new UploadedFile($workbook, 'kategori.xlsx', null, null, true),
            'import_mode' => 'upsert',
        ]);

        $response->assertOk();
        $this->assertSame(1, $response->json('data.success_count'), json_encode($response->json('data.errors')));
        $this->assertSame(0, $response->json('data.error_count'));
        $this->assertDatabaseHas('categories', ['name' => 'kaos', 'level' => 3]);

        $export = $this->postJson('/api/v1/excel/category/export');
        $export->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $export->headers->get('content-type'));
    }

    public function test_category_store_accepts_image_url(): void
    {
        $this->actingAsSeller();
        Storage::disk('public')->put('marketplace/categories/kaos.png', $this->png);
        $image = '/storage/marketplace/categories/kaos.png';

        $response = $this->postJson('/api/v1/catalog/categories', [
            'name' => 'Kaos Bergambar',
            'image_url' => $image,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('categories', ['name' => 'Kaos Bergambar', 'image_url' => $image]);
    }

    public function test_sheet_penjelasan_kolom_template_tidak_kosong(): void
    {
        $this->actingAsSeller();

        $response = $this->get('/api/v1/excel/category/template');
        $response->assertOk();

        $path = $response->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getSheetByName('penjelasan kolom');
        $this->assertNotNull($sheet, 'Sheet penjelasan kolom harus ada di template.');

        $found = [];
        foreach ($sheet->toArray(null, false, true, true) as $row) {
            $name = trim((string) ($row['A'] ?? ''));
            if (in_array($name, ['', 'Nama Kolom'], true) || str_starts_with($name, 'PANDUAN') || str_starts_with($name, 'PENJELASAN')) {
                continue;
            }
            $found[$name] = trim((string) ($row['D'] ?? ''));
        }

        foreach (['kategori_level_1', 'kategori_level_2', 'kategori_level_3', 'image_url', 'sort_order', 'aktif', 'visible_in_menu'] as $expected) {
            $this->assertArrayHasKey($expected, $found, "Kolom {$expected} harus tercantum di sheet penjelasan kolom.");
            $this->assertNotSame('', $found[$expected], "Keterangan kolom {$expected} tidak boleh kosong.");
        }
    }

    public function test_import_membuang_cache_daftar_kategori(): void
    {
        $this->actingAsSeller();

        // Panaskan cache daftar lebih dulu (kondisi nyata saat admin membuka halaman).
        $this->getJson('/api/v1/catalog/categories/manage')->assertOk();

        $workbook = $this->makeWorkbook([
            ['kategori import cache', '', '', '', 1, 'ya', 'ya'],
        ]);

        $this->postJson('/api/v1/excel/category/import', [
            'file' => new UploadedFile($workbook, 'kategori.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertOk();

        $names = [];
        $walk = function (array $nodes) use (&$walk, &$names): void {
            foreach ($nodes as $node) {
                $names[] = $node['name'];
                $walk($node['children'] ?? []);
            }
        };
        $walk($this->getJson('/api/v1/catalog/categories/manage')->json('data') ?? []);

        $this->assertContains('kategori import cache', $names, 'Hasil import harus langsung muncul tanpa menunggu cache kedaluwarsa.');
    }

    public function test_imported_categories_langsung_muncul_di_daftar_manage(): void
    {
        $this->actingAsSeller();

        $workbook = $this->makeWorkbook([
            ['gaya hidup', '', '', '', 1, 'ya', 'ya'],
            ['gaya hidup', 'aksesori', 'emas', '', 1, 'ya', 'ya'],
        ]);

        $this->importWorkbook($workbook);

        $response = $this->getJson('/api/v1/catalog/categories/manage')->assertOk();

        $paths = [];
        $walk = function (array $nodes, array $prefix = []) use (&$walk, &$paths): void {
            foreach ($nodes as $node) {
                $path = [...$prefix, $node['name']];
                $paths[] = implode('/', $path);
                $walk($node['children'] ?? [], $path);
            }
        };
        $walk($response->json('data') ?? []);

        $this->assertContains('gaya hidup', $paths, 'Kategori level 1 hasil import harus muncul.');
        $this->assertContains('gaya hidup/aksesori/emas', $paths, 'Kategori level 3 hasil import harus muncul.');
    }

    public function test_mode_update_tidak_menambah_kategori_baru(): void
    {
        $this->actingAsSeller();

        $workbook = $this->makeWorkbook([
            ['kategori belum ada', '', '', '', 1, 'ya', 'ya'],
        ]);

        $response = $this->postJson('/api/v1/excel/category/import', [
            'file' => new UploadedFile($workbook, 'kategori.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'import_mode' => 'update',
        ])->assertOk();

        $this->assertSame(0, (int) $response->json('data.success_count'), 'Mode update tidak boleh membuat data baru.');
        $this->assertDatabaseMissing('categories', ['name' => 'kategori belum ada']);
    }

    private function importWorkbook(string $path): CategoryImport
    {
        $import = new CategoryImport;
        $import->setWorkbookPath($path);
        Excel::import($import, $path);

        return $import;
    }

    /**
     * @param  array<int, array<int, mixed>>  $dataRows
     * @param  array<int, string>  $imagesByRow  nomor baris => isi file gambar
     */
    private function makeWorkbook(array $dataRows, array $imagesByRow = []): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('template');
        $sheet->fromArray([
            ['kategori_level_1', 'kategori_level_2', 'kategori_level_3', 'image_url', 'sort_order', 'aktif', 'visible_in_menu'],
            ...$dataRows,
        ], null, 'A1');

        foreach ($imagesByRow as $rowNumber => $contents) {
            $tmp = tempnam(sys_get_temp_dir(), 'cat-img-');
            $imagePath = $tmp.'.png';
            rename($tmp, $imagePath);
            file_put_contents($imagePath, $contents);

            $drawing = new Drawing;
            $drawing->setName('Gambar Kategori');
            $drawing->setPath($imagePath);
            $drawing->setCoordinates('D'.$rowNumber);
            $drawing->setWorksheet($sheet);
        }

        $path = tempnam(sys_get_temp_dir(), 'cat-workbook-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $this->temporaryWorkbooks[] = $path;

        return $path;
    }

    /** @var array<int, string> */
    private array $temporaryWorkbooks = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryWorkbooks as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function createCategory(string $name, ?int $parentId, int $sortOrder, ?string $image = null): int
    {
        $parent = $parentId ? DB::table('categories')->find($parentId) : null;
        $slug = strtolower(str_replace(' ', '-', $name));

        return (int) DB::table('categories')->insertGetId([
            'parent_id' => $parentId,
            'parent_scope_id' => $parentId ?? 0,
            'level' => $parent ? ((int) $parent->level + 1) : 1,
            'sort_order' => $sortOrder,
            'is_active' => true,
            'is_visible_in_menu' => true,
            'name' => $name,
            'slug' => $slug,
            'full_slug' => $parent ? $parent->full_slug.'/'.$slug : $slug,
            'image_url' => $image,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
