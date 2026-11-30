<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Pewarnaan sel header per kelompok kolom (UMUM / TRANSAKSI / PEMBAYARAN)
 * supaya batas kelompok langsung terlihat di sheet data, baik pada template
 * maupun pada file contoh kasus.
 */
final class FinanceHeadingColor
{
    /** @var array<string, string> warna latar per kelompok */
    private const PALETTE = [
        '0F172A' => FinanceTemplateExport::SHARED_HEADINGS,   // navy: UMUM
        '14532D' => FinanceTemplateExport::TRANSACTION_HEADINGS, // hijau: TRANSAKSI
        '7C2D12' => FinanceTemplateExport::PAYMENT_HEADINGS,  // oranye: PEMBAYARAN
    ];

    public static function apply(Worksheet $sheet, array $headings): void
    {
        foreach (self::PALETTE as $color => $groupHeadings) {
            foreach ($groupHeadings as $heading) {
                $index = array_search($heading, $headings, true);
                if ($index === false) {
                    continue;
                }

                $sheet->getStyle(self::columnLetter((int) $index).'1')->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                ]);
            }
        }
    }

    public static function columnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }
}
