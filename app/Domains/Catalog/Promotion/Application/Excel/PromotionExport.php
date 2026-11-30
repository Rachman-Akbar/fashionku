<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Promotion\Application\Excel;

use App\Domains\Catalog\Promotion\Infrastructure\Persistence\Models\PromotionModel;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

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
            'mobile_image_url',
            'nama',
            'jenis_klik',
            'target_id',
            'target_url',
            'urutan',
            'aktif',
        ];
    }

    public function map($promotion): array
    {
        return [
            $promotion->image_url ?? '',
            $promotion->mobile_image_url ?? '',
            $promotion->name ?? '',
            $promotion->click_action ?? 'none',
            $promotion->target_id ?? '',
            $promotion->target_url ?? '',
            $promotion->sort_order ?? 0,
            $promotion->is_active ? 'ya' : 'tidak',
        ];
    }

    /**
     * BaseExport hanya menyematkan satu kolom gambar. Promosi punya dua
     * (desktop & mobile), jadi drawings dirakit sendiri.
     */
    public function drawings(): array
    {
        $drawings = [];

        foreach ($this->collection() as $rowIndex => $promotion) {
            $this->addDrawing($drawings, $promotion->image_url ?? '', 0, $rowIndex, 120, 60);
            $this->addDrawing($drawings, $promotion->mobile_image_url ?? '', 1, $rowIndex, 70, 60);
        }

        return $drawings;
    }

    private function addDrawing(array &$drawings, string $path, int $columnIndex, int $rowIndex, int $width, int $height): void
    {
        $path = trim($path);
        if ($path === '' || preg_match('#^https?://#i', $path) === 1) {
            return;
        }

        $storedPath = preg_replace('#^/?(storage/)?#', '', ltrim($path, '/'));
        if (! $storedPath || ! Storage::disk('public')->exists($storedPath)) {
            return;
        }

        $drawing = new Drawing;
        $drawing->setName('Promotion_Image_'.$columnIndex.'_'.($rowIndex + 1));
        $drawing->setDescription('Promotion image');
        $drawing->setPath(Storage::disk('public')->path($storedPath));
        $drawing->setHeight($height);
        $drawing->setWidth($width);
        $drawing->setCoordinates($this->getColumnLetter($columnIndex).($rowIndex + 2));
        $drawing->setOffsetX(5);
        $drawing->setOffsetY(5);

        $drawings[] = $drawing;
    }
}
