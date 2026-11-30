<?php

declare(strict_types=1);

namespace App\Domains\Order\Voucher\Application\Excel;

use App\Domains\Order\Voucher\Domain\Entities\Voucher;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Support\Collection;

class VoucherExport extends BaseExport
{
    protected int $imageColumnIndex = 1;

    protected string $imagePathColumn = 'image';

    protected int $imageWidth = 80;

    protected int $imageHeight = 80;

    private ?Collection $rowsCache = null;

    public function __construct(protected ?Collection $vouchers = null) {}

    public function collection(): Collection
    {
        return $this->rowsCache ??= ($this->vouchers ?? Voucher::with('voucherProducts.variants')->get());
    }

    public function headings(): array
    {
        return [
            'kode_voucher',
            'image',
            'nama',
            'target_diskon',
            'tipe_diskon',
            'nilai_diskon',
            'min_belanja',
            'min_item',
            'min_produk_berbeda',
            'min_qty_produk_sama',
            'maks_diskon',
            'mulai',
            'berakhir',
            'limit_pemakaian',
            'limit_per_user',
            'syarat_ketentuan',
            'produk_terkait',
            'aktif',
        ];
    }

    public function map($voucher): array
    {
        return [
            $voucher->code ?? '',
            $this->storedImagePath($voucher->image ?? null),
            $voucher->name ?? '',
            $voucher->discount_target ?? 'product',
            $voucher->discount_type ?? 'percentage',
            $voucher->discount_value ?? 0,
            $voucher->min_spend ?? 0,
            $voucher->min_items ?? 0,
            $voucher->min_distinct_products ?? 0,
            $voucher->min_same_product_qty ?? 0,
            $voucher->max_discount ?? 0,
            $voucher->starts_at ? \Carbon\Carbon::parse($voucher->starts_at)->format('Y-m-d H:i') : '',
            $voucher->ends_at ? \Carbon\Carbon::parse($voucher->ends_at)->format('Y-m-d H:i') : '',
            $voucher->usage_limit ?? 0,
            $voucher->usage_limit_per_user ?? 0,
            $voucher->terms ?? '',
            $this->productSkus($voucher),
            $voucher->is_active ? 'ya' : 'tidak',
        ];
    }

    /**
     * SKU produk terkait diambil dari varian karena tabel `products` tidak
     * menyimpan kolom SKU (SKU ada di `product_variants`).
     */
    private function productSkus(Voucher $voucher): string
    {
        if (! $voucher->relationLoaded('voucherProducts')) {
            $voucher->load('voucherProducts.variants');
        }

        return $voucher->voucherProducts
            ->flatMap(fn ($product) => $product->variants->pluck('sku'))
            ->filter(fn (mixed $sku): bool => trim((string) $sku) !== '')
            ->unique()
            ->implode(';');
    }

    /**
     * Data lama menyimpan URL absolut (http://host/storage/...). BaseExport
     * melewati URL http, jadi normalisasi ke path disk `public` agar gambar
     * tetap tersemat di file export.
     */
    protected function getImagePath($row): ?string
    {
        return $this->storedImagePath($row->image ?? null) ?: null;
    }

    private function storedImagePath(mixed $value): string
    {
        return (string) (StoredImagePath::toStoragePath($value) ?? '');
    }
}
