<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use App\Domains\Shared\Excel\Application\Exports\ExcelWorkbookStyles;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet data kosong berisi satu baris header template keuangan.
 */
final class FinanceTemplateSheet implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    public function __construct(private FinanceTemplateExport $parent) {}

    public function title(): string
    {
        return 'template';
    }

    public function array(): array
    {
        return [$this->parent->getHeadings()];
    }

    public function styles(Worksheet $sheet): array
    {
        $headings = $this->parent->getHeadings();
        ExcelWorkbookStyles::table($sheet, FinanceHeadingColor::columnLetter(count($headings) - 1), 1);
        FinanceHeadingColor::apply($sheet, $headings);

        return [];
    }

    public function columnWidths(): array
    {
        $widths = [];

        foreach ($this->parent->getHeadings() as $index => $heading) {
            $widths[FinanceHeadingColor::columnLetter($index)] = $index === $this->parent->getImageColumnIndex()
                ? 15
                : min(max(strlen($heading) * 1.5, 15), 50);
        }

        return $widths;
    }
}
