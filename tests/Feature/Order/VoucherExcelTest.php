<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductModel;
use App\Domains\Order\Voucher\Application\Excel\VoucherExport;
use App\Domains\Order\Voucher\Domain\Entities\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

class VoucherExcelTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private function makeProductWithSkus(): ProductModel
    {
        $product = ProductModel::query()->create([
            'name' => 'Kaos Polos',
            'slug' => 'kaos-polos',
            'status' => 'published',
            'is_active' => true,
        ]);

        foreach (['KAOS-M', 'KAOS-L'] as $index => $sku) {
            DB::table('product_variants')->insert([
                'product_id' => $product->id,
                'sku' => $sku,
                'name' => $sku,
                'price' => 100000,
                'is_default' => $index === 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $product;
    }

    public function test_export_memakai_path_gambar_dan_sku_varian(): void
    {
        $product = $this->makeProductWithSkus();

        $voucher = Voucher::query()->create([
            'code' => 'sku10',
            'name' => 'Diskon SKU',
            'image' => url('storage/vouchers/desktop.png'),
            'discount_target' => 'product',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'min_spend' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'usage_limit' => 0,
            'is_active' => true,
        ]);

        DB::table('voucher_products')->insert([
            'voucher_id' => $voucher->id,
            'product_id' => $product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $voucher->load('voucherProducts.variants');
        $rows = (new VoucherExport(collect([$voucher])))->map($voucher);

        $this->assertSame('vouchers/desktop.png', $rows[1]);
        $this->assertSame('KAOS-M;KAOS-L', $rows[16]);
    }

    public function test_import_membuat_voucher_dari_sku_varian_dan_menormalkan_gambar(): void
    {
        $this->actingAsRole('admin');
        $product = $this->makeProductWithSkus();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            [
                'kode_voucher', 'image', 'nama', 'target_diskon', 'tipe_diskon', 'nilai_diskon',
                'min_belanja', 'min_item', 'min_produk_berbeda', 'min_qty_produk_sama', 'maks_diskon',
                'mulai', 'berakhir', 'limit_pemakaian', 'limit_per_user', 'syarat_ketentuan',
                'produk_terkait', 'aktif',
            ],
            [
                'IMPORT10', url('storage/vouchers/imported.png'), 'Voucher Import', 'product',
                'percentage', 10, 50000, 1, 1, 0, 20000, '2026-01-01 00:00', '2026-12-31 23:59',
                100, 2, 'Syarat import', 'KAOS-M;KAOS-L', 'ya',
            ],
        ]);

        $path = tempnam(sys_get_temp_dir(), 'voucher-import-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $response = $this->post('/api/v1/excel/voucher/import', [
            'file' => new UploadedFile($path, 'voucher.xlsx', null, null, true),
            'import_mode' => 'upsert',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.success_count', 1);

        $voucher = Voucher::query()->where('code', 'import10')->firstOrFail();
        $this->assertSame('vouchers/imported.png', $voucher->image);
        $this->assertSame('Voucher Import', $voucher->name);
        $this->assertSame(
            [$product->id],
            DB::table('voucher_products')->where('voucher_id', $voucher->id)->pluck('product_id')->all()
        );
    }
}
