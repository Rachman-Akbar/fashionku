<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domains\Catalog\Promotion\Infrastructure\Persistence\Models\PromotionModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
            ['image_url', 'nama', 'jenis_klik', 'target_kode', 'target_url', 'urutan', 'aktif'],
            ['', 'promo gambar halaman', 'page', '', '/promotions?tab=voucher', 2, 'ya'],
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

    public function test_export_menyertakan_satu_gambar_promosi(): void
    {
        Storage::fake('public');
        $this->actingAsSeller();

        Storage::disk('public')->put('promotions/desktop.png', $this->pngContents());

        $promotion = PromotionModel::query()->create([
            'name' => 'promo export gambar',
            // Data lama tersimpan sebagai URL absolut; export harus tetap
            // menyematkan gambarnya dengan path disk `public`.
            'image_url' => url('storage/promotions/desktop.png'),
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

        $this->assertSame('promo export gambar', $rows[1][1]);
        $this->assertSame('promotions/desktop.png', $rows[1][0]);
        $this->assertCount(1, $sheet->getDrawingCollection());

        @unlink($path);
    }

    public function test_import_menormalkan_url_gambar_menjadi_path_storage(): void
    {
        Storage::fake('public');
        $this->actingAsSeller();

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['image_url', 'nama', 'jenis_klik', 'target_kode', 'target_url', 'urutan', 'aktif'],
            [url('storage/promotions/imported.png'), 'promo url gambar', 'page', '', '/promotions', 1, 'ya'],
        ]);

        $response = $this->post('/api/v1/excel/promotion/import', [
            'file' => $this->makeUpload($spreadsheet),
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.success_count', 1);

        $promotion = PromotionModel::query()->where('name', 'promo url gambar')->firstOrFail();

        $this->assertSame('promotions/imported.png', $promotion->image_url);
    }

    public function test_import_target_memakai_sku_dan_kode_bukan_id(): void
    {
        $this->actingAsSeller();

        $categoryId = DB::table('categories')->insertGetId([
            'level' => 1,
            'name' => 'Atasan Target',
            'slug' => 'atasan-target',
            'full_slug' => 'pria-atasan-target',
            'is_active' => true,
        ]);

        $productId = DB::table('products')->insertGetId([
            'name' => 'Kemeja Target',
            'slug' => 'kemeja-target',
            'is_active' => true,
        ]);

        DB::table('product_variants')->insert([
            'product_id' => $productId,
            'sku' => 'SKU-TARGET-01',
            'name' => 'Default',
            'is_default' => true,
        ]);

        $voucherId = DB::table('vouchers')->insertGetId([
            'code' => 'TARGET10',
            'name' => 'Voucher Target',
            'discount_target' => 'product',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ]);

        $targetPromotionId = DB::table('promotions')->insertGetId([
            'name' => 'promo tujuan target',
            'image_url' => 'promotions/target.png',
            'click_action' => 'none',
            'is_active' => true,
        ]);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['image_url', 'nama', 'jenis_klik', 'target_kode', 'target_url', 'urutan', 'aktif'],
            ['', 'promo target sku', 'product', 'sku-target-01', '', 1, 'ya'],
            ['', 'promo target kategori', 'category', 'pria-atasan-target', '', 2, 'ya'],
            ['', 'promo target voucher', 'voucher', 'target10', '', 3, 'ya'],
            ['', 'promo target promosi', 'promotion', 'promo tujuan target', '', 4, 'ya'],
        ]);

        $response = $this->post('/api/v1/excel/promotion/import', [
            'file' => $this->makeUpload($spreadsheet),
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.success_count', 4);

        $this->assertSame($productId, PromotionModel::where('name', 'promo target sku')->value('target_id'));
        $this->assertSame($categoryId, PromotionModel::where('name', 'promo target kategori')->value('target_id'));
        $this->assertSame($voucherId, PromotionModel::where('name', 'promo target voucher')->value('target_id'));
        $this->assertSame($targetPromotionId, PromotionModel::where('name', 'promo target promosi')->value('target_id'));
    }

    public function test_export_target_memakai_kode_bukan_id(): void
    {
        Storage::fake('public');
        $this->actingAsSeller();

        $categoryId = DB::table('categories')->insertGetId([
            'level' => 1,
            'name' => 'Atasan Export',
            'slug' => 'atasan-export',
            'full_slug' => 'pria-atasan-export',
            'is_active' => true,
        ]);

        $promotion = PromotionModel::query()->create([
            'name' => 'promo export kode',
            'image_url' => 'promotions/export.png',
            'click_action' => 'category',
            'target_id' => $categoryId,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $response = $this->post('/api/v1/excel/promotion/export', [
            'ids' => [$promotion->id],
        ]);

        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'promotion-export-').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, false, true, false);

        $this->assertSame('target_kode', $rows[0][3]);
        $this->assertSame('pria-atasan-export', $rows[1][3]);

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

    public function test_target_voucher_dan_promosi_diarahkan_ke_url_pembeli(): void
    {
        $this->actingAsSeller();

        $voucherId = DB::table('vouchers')->insertGetId([
            'code' => 'PROMO10',
            'name' => 'Voucher Promo',
            'discount_target' => 'product',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ]);

        $targetPromotionId = DB::table('promotions')->insertGetId([
            'name' => 'promo tujuan url',
            'image_url' => 'promotions/tujuan.png',
            'click_action' => 'none',
            'is_active' => true,
        ]);

        $toVoucher = $this->postJson('/api/v1/catalog/promotions', [
            'name' => 'promo buka voucher',
            'image_url' => '/storage/promotions/desktop.png',
            'click_action' => 'voucher',
            'target_id' => $voucherId,
            'is_active' => true,
        ]);

        $toVoucher->assertCreated();
        $toVoucher->assertJsonPath('data.resolved_url', '/promotions?tab=voucher&code=PROMO10');

        $toPromotion = $this->postJson('/api/v1/catalog/promotions', [
            'name' => 'promo buka promosi lain',
            'image_url' => '/storage/promotions/desktop.png',
            'click_action' => 'promotion',
            'target_id' => $targetPromotionId,
            'is_active' => true,
        ]);

        $toPromotion->assertCreated();
        $toPromotion->assertJsonPath('data.resolved_url', '/promotions?promotion='.$targetPromotionId);
    }

    public function test_halaman_admin_ditolak_sebagai_target_promosi(): void
    {
        $this->actingAsSeller();

        $response = $this->postJson('/api/v1/catalog/promotions', [
            'name' => 'promo ke halaman admin',
            'image_url' => '/storage/promotions/desktop.png',
            'click_action' => 'page',
            'target_url' => '/admin/orders',
            'is_active' => true,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Halaman target harus halaman marketplace pembeli, bukan halaman admin/seller.');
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
