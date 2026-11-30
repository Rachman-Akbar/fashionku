<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Promotion\Infrastructure\Persistence\Models\PromotionModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

final class PromotionExcelTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_import_membaca_gambar_tersemat_dan_target_halaman(): void
    {
        Storage::fake('public');
        $this->actingAsSeller();

        $imagePath = $this->makePngFile();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['image_url', 'mobile_image_url', 'nama', 'jenis_klik', 'target_id', 'target_url', 'urutan', 'aktif'],
            ['', '', 'promo gambar halaman', 'page', '', '/promotions?tab=voucher', 2, 'ya'],
        ]);

        $drawing = new Drawing;
        $drawing->setPath($imagePath);
        $drawing->setCoordinates('A2');
        $drawing->setWorksheet($sheet);

        $response = $this->post('/api/v1/excel/promotion/import', [
            'file' => $this->makeUpload($spreadsheet),
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.success_count', 1);

        $promotion = PromotionModel::query()->where('name', 'promo gambar halaman')->firstOrFail();

        $this->assertSame('page', $promotion->click_action);
        $this->assertSame('/promotions?tab=voucher', $promotion->target_url);
        $this->assertNotSame('', $promotion->image_url);
        Storage::disk('public')->assertExists($promotion->image_url);
    }

    public function test_export_menyertakan_gambar_desktop_dan_mobile(): void
    {
        Storage::fake('public');
        $this->actingAsSeller();

        Storage::disk('public')->put('promotions/desktop.png', $this->pngContents());
        Storage::disk('public')->put('promotions/mobile.png', $this->pngContents());

        $promotion = PromotionModel::query()->create([
            'name' => 'promo export gambar',
            'image_url' => 'promotions/desktop.png',
            'mobile_image_url' => 'promotions/mobile.png',
            'click_action' => 'page',
            'target_url' => '/promotions',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $response = $this->post('/api/v1/excel/promotion/export', [
            'ids' => [$promotion->id],
        ]);

        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'promotion-export-').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        $sheet = IOFactory::load($path)->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        $this->assertSame('promo export gambar', $rows[1][2]);
        $this->assertCount(2, $sheet->getDrawingCollection());

        @unlink($path);
    }

    public function test_promosi_bisa_diarahkan_ke_halaman_marketplace(): void
    {
        $this->actingAsSeller();

        $response = $this->postJson('/api/v1/catalog/promotions', [
            'name' => 'promo ke halaman voucher',
            'image_url' => '/storage/promotions/desktop.png',
            'click_action' => 'page',
            'target_url' => '/promotions?tab=voucher',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.click_action', 'page');
        $response->assertJsonPath('data.resolved_url', '/promotions?tab=voucher');
    }

    private function makeUpload(Spreadsheet $spreadsheet): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'promotion-import-').'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return new UploadedFile(
            $path,
            'promotion.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    private function makePngFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'promotion-image-').'.png';
        file_put_contents($path, $this->pngContents());

        return $path;
    }

    private function pngContents(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
            true,
        );
    }
}
