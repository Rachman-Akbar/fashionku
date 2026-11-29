<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Category\Application\Excel;

use App\Domains\Catalog\Category\Application\Services\CategoryTreeService;
use App\Domains\Catalog\Category\Infrastructure\Persistence\Models\CategoryModel;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use Illuminate\Support\Collection;

class CategoryExport extends BaseExport
{
    protected int $imageColumnIndex = 3;

    protected string $imagePathColumn = 'image_path';

    protected int $imageWidth = 80;

    protected int $imageHeight = 80;

    private ?Collection $cachedRows = null;

    public function __construct(protected ?Collection $categories = null) {}

    public function collection(): Collection
    {
        if ($this->cachedRows !== null) {
            return $this->cachedRows;
        }

        $categories = $this->categories ?? CategoryModel::query()
            ->with(['parent.parent'])
            ->orderBy('level')
            ->orderBy('full_slug')
            ->get();

        $service = app(CategoryTreeService::class);
        $images = new SheetImageExtractor;
        $rows = collect();

        foreach ($categories as $category) {
            $path = $service->path($category);

            $rows->push([
                // Nama kategori dipakai apa adanya (tidak di-lowercase) supaya
                // export lalu import ulang tidak mengubah tampilan.
                'level_1' => $path[0] ?? '',
                'level_2' => $path[1] ?? '',
                'level_3' => $path[2] ?? '',
                // 'image_path' = path lokal mentah untuk WithDrawings,
                // 'image_cell' = nilai sel yang bisa dibaca ulang saat import.
                'image_path' => (string) ($category->image_url ?? ''),
                'image_cell' => $images->publicUrl($category->image_url),
                'sort_order' => (int) ($category->sort_order ?? 0),
                'aktif' => $category->is_active ? 'ya' : 'tidak',
                'visible_in_menu' => $category->is_visible_in_menu ? 'ya' : 'tidak',
            ]);
        }

        return $this->cachedRows = $rows;
    }

    public function headings(): array
    {
        return [
            'kategori_level_1',
            'kategori_level_2',
            'kategori_level_3',
            'image_url',
            'sort_order',
            'aktif',
            'visible_in_menu',
        ];
    }

    public function map($row): array
    {
        return [
            $row['level_1'],
            $row['level_2'],
            $row['level_3'],
            $row['image_cell'],
            $row['sort_order'],
            $row['aktif'],
            $row['visible_in_menu'],
        ];
    }
}
