<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use App\Domains\Shared\Excel\Application\Exports\ExcelWorkbookStyles;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet berisi baris-baris data. Dipakai file contoh kasus, dengan gambar bukti
 * contoh disematkan di kolom `bukti_gambar` bila file gambar tersedia.
 */
final class FinanceExampleSheet implements FromArray, WithColumnWidths, WithDrawings, WithStyles, WithTitle
{
    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, string>  $imagePaths  gambar per indeks baris (0 = baris data pertama)
     */
    public function __construct(
        private string $title,
        private array $headings,
        private array $rows,
        private int $imageColumnIndex = -1,
        private array $imagePaths = [],
    ) {}

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        return [$this->headings, ...$this->rows];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = FinanceHeadingColor::columnLetter(count($this->headings) - 1);
        $lastRow = count($this->rows) + 1;

        ExcelWorkbookStyles::table($sheet, $lastColumn, $lastRow);
        FinanceHeadingColor::apply($sheet, $this->headings);

        if ($this->imageColumnIndex >= 0 && $lastRow > 1) {
            for ($row = 2; $row <= $lastRow; $row++) {
                $sheet->getRowDimension($row)->setRowHeight(80);
            }
        }

        return [];
    }

    public function columnWidths(): array
    {
        $widths = [];

        foreach ($this->headings as $index => $heading) {
            $widths[FinanceHeadingColor::columnLetter($index)] = $index === $this->imageColumnIndex
                ? 16
                : min(max(strlen((string) $heading) * 1.5, 15), 50);
        }

        return $widths;
    }

    public function drawings(): array
    {
        if ($this->imageColumnIndex < 0) {
            return [];
        }

        $drawings = [];

        foreach ($this->rows as $index => $row) {
            $path = $this->imagePaths[$index] ?? null;
            if ($path === null || ! file_exists($path)) {
                continue;
            }

            $drawing = new Drawing;
            $drawing->setName('Contoh_Bukti_'.($index + 1));
            $drawing->setDescription('Contoh bukti transaksi');
            $drawing->setPath($path);
            $drawing->setHeight(70);
            $drawing->setWidth(110);
            $drawing->setCoordinates(FinanceHeadingColor::columnLetter($this->imageColumnIndex).($index + 2));
            $drawing->setOffsetX(5);
            $drawing->setOffsetY(5);

            $drawings[] = $drawing;
        }

        return $drawings;
    }
}
