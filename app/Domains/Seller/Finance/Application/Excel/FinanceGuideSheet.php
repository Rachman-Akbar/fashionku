<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use App\Domains\Shared\Excel\Application\Exports\ExcelWorkbookStyles;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet penjelasan kolom keuangan: judul kelompok (A/B/C) diberi latar terang,
 * baris header tabel mengikuti gaya guide bersama.
 */
final class FinanceGuideSheet implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    public function __construct(private FinanceTemplateExport $parent) {}

    public function title(): string
    {
        return 'penjelasan kolom';
    }

    public function array(): array
    {
        return $this->parent->getColumnDescriptions();
    }

    public function styles(Worksheet $sheet): array
    {
        $rows = $this->array();
        ExcelWorkbookStyles::guide($sheet, $rows);

        foreach ($rows as $index => $row) {
            $first = trim((string) ($row[0] ?? ''));
            if (! preg_match('/^(BEDA |CARA MENGISI|[A-C]\.\s)/u', $first)) {
                continue;
            }

            $rowNumber = $index + 1;
            $sheet->getStyle("A{$rowNumber}:D{$rowNumber}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            ]);
        }

        return [];
    }

    public function columnWidths(): array
    {
        return ['A' => 30, 'B' => 22, 'C' => 28, 'D' => 80];
    }
}
