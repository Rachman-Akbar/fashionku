<?php

declare(strict_types=1);

namespace App\Domains\Shared\Excel\Application\Templates;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithDrawings;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use App\Domains\Shared\Excel\Application\Exports\ExcelWorkbookStyles;

abstract class BaseTemplateExport implements WithMultipleSheets, FromArray, Export
{
    /**
     * Penanda `Export` untuk Excel::download(). Dengan WithMultipleSheets,
     * daftar sheet diambil dari sheets(), jadi isi array() tidak dipakai.
     */
    public function array(): array
    {
        return [];
    }

    abstract public function getSheetName(): string;
    abstract public function getHeadings(): array;
    abstract public function getExampleRows(): array;
    abstract public function getColumnDescriptions(): array;
    abstract public function getImageColumnIndex(): int;
    abstract public function getExampleImagePath(): ?string;

    public function sheets(): array
    {
        $sheets = [
            new TemplateSheet($this),
            new DescriptionSheet($this),
        ];

        return $sheets;
    }
}

class TemplateSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    private BaseTemplateExport $parent;

    public function __construct(BaseTemplateExport $parent)
    {
        $this->parent = $parent;
    }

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
        $columnCount = count($this->parent->getHeadings());
        $lastColumn = $this->getColumnLetter($columnCount - 1);
        ExcelWorkbookStyles::table($sheet, $lastColumn, 1);

        return [];
    }

    public function columnWidths(): array
    {
        $headings = $this->parent->getHeadings();
        $widths = [];

        foreach ($headings as $index => $heading) {
            $width = max(strlen($heading) * 1.5, 15);
            if ($index === $this->parent->getImageColumnIndex()) {
                $width = 15;
            }
            $widths[$this->getColumnLetter($index)] = min($width, 50);
        }

        return $widths;
    }

    private function getColumnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(65 + ($index % 26)) . $letter;
            $index = intdiv($index, 26) - 1;
        }
        return $letter;
    }
}

class ExampleSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths, WithDrawings
{
    private BaseTemplateExport $parent;

    public function __construct(BaseTemplateExport $parent)
    {
        $this->parent = $parent;
    }

    public function title(): string
    {
        return 'contoh import';
    }

    public function array(): array
    {
        $rows = [$this->parent->getHeadings()];
        $exampleRows = $this->parent->getExampleRows();

        foreach ($exampleRows as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $columnCount = count($this->parent->getHeadings());
        $lastColumn = $this->getColumnLetter($columnCount - 1);
        $rowCount = count($this->parent->getExampleRows()) + 1;
        ExcelWorkbookStyles::table($sheet, $lastColumn, $rowCount);

        $imageColumn = $this->parent->getImageColumnIndex();
        if ($imageColumn !== -1) {
            $columnLetter = $this->getColumnLetter($imageColumn);
            for ($row = 2; $row <= $rowCount; $row++) {
                $sheet->getRowDimension($row)->setRowHeight(80);
            }
        }

        $sheet->freezePane('A2');

        return [];
    }

    public function columnWidths(): array
    {
        $headings = $this->parent->getHeadings();
        $widths = [];

        foreach ($headings as $index => $heading) {
            $width = max(strlen($heading) * 1.5, 15);
            if ($index === $this->parent->getImageColumnIndex()) {
                $width = 15;
            }
            $widths[$this->getColumnLetter($index)] = min($width, 50);
        }

        return $widths;
    }

    public function drawings(): array
    {
        $imagePath = $this->parent->getExampleImagePath();
        $imageColumn = $this->parent->getImageColumnIndex();
        $exampleRows = $this->parent->getExampleRows();

        if (! $imagePath || $imageColumn === -1 || ! file_exists($imagePath) || empty($exampleRows)) {
            return [];
        }

        $drawings = [];
        foreach ($exampleRows as $index => $row) {
            $drawing = new Drawing();
            $drawing->setName('Example_Image_' . ($index + 1));
            $drawing->setDescription('Contoh Gambar ' . ($index + 1));
            $drawing->setPath($imagePath);
            $drawing->setHeight(60);
            $drawing->setWidth(60);
            $drawing->setCoordinates($this->getColumnLetter($imageColumn) . ($index + 2));
            $drawing->setOffsetX(5);
            $drawing->setOffsetY(5);

            $drawings[] = $drawing;
        }

        return $drawings;
    }

    private function getColumnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(65 + ($index % 26)) . $letter;
            $index = intdiv($index, 26) - 1;
        }
        return $letter;
    }
}

class DescriptionSheet implements FromArray, WithTitle, WithStyles
{
    private BaseTemplateExport $parent;

    public function __construct(BaseTemplateExport $parent)
    {
        $this->parent = $parent;
    }

    public function title(): string
    {
        return 'penjelasan kolom';
    }

    public function array(): array
    {
        $rows = [
            ['PANDUAN IMPORT ' . strtoupper(str_replace(['-', '_'], ' ', $this->parent->getSheetName())), '', '', ''],
            ['', '', '', 'Data pada template ini mengikuti kolom yang dijelaskan di bawah.'],
            ['PENJELASAN KOLOM', '', '', ''],
            ['Nama Kolom', 'Wajib / Opsional', 'Format Data', 'Keterangan & Aturan Relasi'],
        ];

        $descriptions = $this->parent->getColumnDescriptions();
        foreach ($descriptions as $desc) {
            // Template di aplikasi ini memakai bentuk posisi:
            // [nama_kolom, wajib/opsional, format, keterangan]. Bentuk assoc
            // tetap didukung supaya tidak ada kolom yang kosong di sheet ini.
            if (is_array($desc) && array_key_exists('column', $desc)) {
                $rows[] = [
                    (string) ($desc['column'] ?? ''),
                    (string) ($desc['required'] ?? 'Opsional'),
                    (string) ($desc['format'] ?? 'Teks'),
                    (string) ($desc['description'] ?? ''),
                ];

                continue;
            }

            $values = is_array($desc) ? array_values($desc) : [(string) $desc];
            $values = array_pad($values, 4, '');

            $rows[] = [
                (string) $values[0],
                (string) ($values[1] !== '' ? $values[1] : 'Opsional'),
                (string) ($values[2] !== '' ? $values[2] : 'Teks'),
                (string) $values[3],
            ];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        ExcelWorkbookStyles::guide($sheet, $this->array());

        return [];
    }
}