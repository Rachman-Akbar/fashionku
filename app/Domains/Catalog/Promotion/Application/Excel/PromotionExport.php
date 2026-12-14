<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Promotion\Application\Excel;

use App\Domains\Catalog\Promotion\Infrastructure\Persistence\Models\PromotionModel;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PromotionExport extends BaseExport
{
    protected int $imageColumnIndex = 0;
    protected string $imagePathColumn = 'image_url';

    public function __construct(protected ?Collection $promotions = null) {}

    private ?Collection $rowsCache = null;

    public function collection(): Collection
    {
        return $this->rowsCache ??= ($this->promotions ?? PromotionModel::query()->get());
    }

    public function headings(): array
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

    public function map($promotion): array
    {
        return [
            $this->storedImagePath($promotion->image_url),
            $promotion->name ?? '',
            $promotion->click_action ?? 'none',
            $this->targetCode($promotion),
            $promotion->target_url ?? '',
            $promotion->sort_order ?? 0,
            $promotion->is_active ? 'ya' : 'tidak',
        ];
    }

    /**
     * Kolom target memakai kode yang dikenal admin, bukan ID database.
     */
    private function targetCode(PromotionModel $promotion): string
    {
        $action = (string) ($promotion->click_action ?? 'none');
        $targetId = (int) ($promotion->target_id ?? 0);

        if ($targetId <= 0) {
            return '';
        }

        return (string) (match ($action) {
            'product' => DB::table('product_variants')
                ->where('product_id', $targetId)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->value('sku'),
            'category' => DB::table('categories')->where('id', $targetId)->value('full_slug'),
            'voucher' => DB::table('vouchers')->where('id', $targetId)->value('code'),
            'promotion' => DB::table('promotions')->where('id', $targetId)->value('name'),
            default => null,
        } ?? '');
    }

    /**
     * Data lama menyimpan URL absolut (http://host/storage/...). BaseExport
     * melewati URL http, jadi normalisasi ke path disk `public` agar gambar
     * tetap tersemat di file export.
     */
    protected function getImagePath($row): ?string
    {
        return $this->storedImagePath($row->image_url ?? null);
    }

    private function storedImagePath(mixed $value): string
    {
        return (string) (StoredImagePath::toStoragePath($value) ?? '');
    }
}
