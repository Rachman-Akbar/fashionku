<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi data Stok PO (po_stock), Kiriman Terjadwal (stock_booked), dan
 * Stok Terpesan (stock_reserved) pada varian produk yang sudah ada, untuk
 * menguji kolom/grafik stok di halaman Persediaan. Tidak menghapus data apa pun
 * dan hanya menyentuh kolom terkait.
 */
final class StockPoScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $variants = DB::table('product_variants')->orderBy('id')->get(['id']);

        $poCycle = [120, 60, 0, 240, 30, 90];
        $bookedCycle = [15, 0, 8, 25, 5, 12];
        $reservedCycle = [5, 3, 0, 12, 2, 7];

        $now = now();
        $count = 0;
        foreach ($variants as $index => $variant) {
            DB::table('product_variants')->where('id', $variant->id)->update([
                'po_stock' => $poCycle[$index % count($poCycle)],
                'stock_booked' => $bookedCycle[$index % count($bookedCycle)],
                'stock_reserved' => $reservedCycle[$index % count($reservedCycle)],
                'updated_at' => $now,
            ]);
            $count++;
        }

        $this->command?->info("StockPoScheduleSeeder: {$count} varian produk diisi data PO/terjadwal/terpesan.");
    }
}