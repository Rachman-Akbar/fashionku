<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Promotion\Application\Excel;

use App\Domains\Catalog\Promotion\Infrastructure\Persistence\Models\PromotionModel;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Templates\BaseTemplateExport;
use Illuminate\Support\Collection;

class PromotionTemplateExport extends BaseTemplateExport
{
    public function getSheetName(): string
    {
        return 'promotion';
    }

    public function getHeadings(): array
    {
        return [
            'image_url',
            'nama',
            'jenis_klik',
            'target_kode',
            'target_url',
            'urutan',
            'aktif',
        ];
    }

    public function getExampleRows(): array
    {
        return [
            [
                '',
                'promo akhir tahun',
                'product',
                'SKU-CONTOH-001',
                '',
                1,
                'ya',
            ],
            [
                '',
                'banner kategori pakaian',
                'category',
                'pria',
                '',
                2,
                'ya',
            ],
            [
                '',
                'iklan url',
                'url',
                '',
                'https://fashionku.com/promo',
                3,
                'ya',
            ],
            [
                '',
                'promo voucher gratis ongkir',
                'voucher',
                'VOUCHER10',
                '',
                4,
                'ya',
            ],
            [
                '',
                'lihat semua promosi',
                'page',
                '',
                '/promotions',
                5,
                'ya',
            ],
        ];
    }

    public function getColumnDescriptions(): array
    {
        return [
            ['image_url', 'Opsional', 'Gambar', 'Gambar promosi disematkan di dalam sel ini (dipakai untuk desktop dan mobile).'],
            ['nama', 'Wajib', 'Teks (lowercase)', 'Nama promosi. WAJIB lowercase. Contoh: promo akhir tahun. Sistem otomatis lowercase.'],
            ['jenis_klik', 'Opsional', 'Enum: none/product/category/voucher/promotion/page/url', 'Aksi saat diklik: none=tidak ada aksi, product=ke produk, category=ke kategori, voucher=ke voucher, promotion=ke promosi lain, page=ke halaman marketplace internal, url=ke URL bebas. Semua target product/category/voucher/promotion memakai target_kode.'],
            ['target_kode', 'Opsional', 'SKU / kode / nama', 'Kode target, bukan ID. product=SKU varian produk (contoh: SKU-CONTOH-001), category=full_slug kategori (contoh: pria), voucher=kode voucher (contoh: VOUCHER10), promotion=nama promosi target.'],
            ['target_url', 'Opsional', 'URL / path', 'Wajib untuk jenis_klik=url atau page. Untuk page gunakan halaman marketplace pembeli seperti /promotions, /promotions?tab=voucher, /cart?tab=order, /profile/vouchers, /category/pria. Untuk url boleh https://... atau path internal. Halaman /admin dan /seller tidak diizinkan. Cara mendapat URL: buka halaman di browser, lalu salin path dari address bar.'],
            ['urutan', 'Opsional', 'Angka', 'Urutan tampil. Default: 0.'],
            ['aktif', 'Opsional', 'ya/tidak', 'Status aktif. Default: ya.'],
        ];
    }

    public function getImageColumnIndex(): int
    {
        return 0;
    }

    public function getExampleImagePath(): ?string
    {
        $path = public_path('images/placeholder-promotion.png');
        return file_exists($path) ? $path : null;
    }
}
