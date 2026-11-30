<?php

declare(strict_types=1);

namespace App\Domains\Shared\Excel\Application\Imports\Concerns;

use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Events\BeforeImport;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

/**
 * Dukungan import gambar (avatar/profil/foto) untuk importer berbasis
 * BaseImport (mis. user & pelanggan).
 *
 * Sumber gambar yang didukung:
 *  - gambar tersemat biasa (drawing) pada sel kolom gambar,
 *  - gambar "dalam sel" WPS (DISPIMG / xl/cellimages.xml),
 *  - nilai sel berisi URL http(s), path storage, atau data URI.
 *
 * Importer yang memakai trait ini harus mengimplementasikan interface
 * Maatwebsite `WithColumns` dan `WithEvents`; method-nya disediakan trait.
 */
trait ImportsSheetImages
{
    public $spreadsheet;

    protected ?string $workbookPath = null;

    private ?SheetImageExtractor $sheetImageExtractor = null;

    /** Peringatan non-fatal (mis. gambar gagal dibaca). */
    protected array $imageWarnings = [];

    public function setWorkbookPath(string $workbookPath): void
    {
        $this->workbookPath = $workbookPath;
        $this->sheetImages()->setWorkbookPath($workbookPath);
    }

    /**
     * Deklarasi kolom gambar wajib ada agar Maatwebsite memuat drawing
     * (tanpa deklarasi ini reader memakai mode read-only dan gambar hilang).
     */
    public function columns(): array
    {
        if (! $this->extractImages || $this->imagePathColumn === '') {
            return [];
        }

        return [$this->imagePathColumn => ImageColumn::make($this->imagePathColumn)];
    }

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => function (BeforeImport $event): void {
                $import = $event->getConcernable();

                if (! $import instanceof self) {
                    return;
                }

                $import->spreadsheet = $event->getReader()->getDelegate();
                $import->indexDrawings();
            },
        ];
    }

    public function indexDrawings(): void
    {
        $sheet = null;

        if ($this->spreadsheet instanceof Spreadsheet && $this->spreadsheet->getSheetCount() > 0) {
            $sheet = $this->spreadsheet->getSheet(0);
        } elseif ($this->workbookPath !== null && is_file($this->workbookPath)) {
            try {
                $reader = IOFactory::createReaderForFile($this->workbookPath);
                $reader->setReadDataOnly(false);
                $sheet = $reader->load($this->workbookPath)->getSheet(0);
            } catch (Throwable) {
                $sheet = null;
            }
        }

        if ($sheet === null) {
            return;
        }

        $this->imageColumnIndex = $this->sheetImages()->index($sheet, $this->imageColumnIndex);
    }

    /**
     * Isi $payload[$this->imagePathColumn] dengan path gambar yang tersimpan.
     */
    protected function extractAndSaveImage(int $rowNumber, array &$payload): void
    {
        if (! $this->extractImages || $this->imagePathColumn === '') {
            return;
        }

        $extractor = $this->sheetImages();
        $cellValue = $payload[$this->imagePathColumn] ?? null;
        $cellValue = is_string($cellValue) ? trim($cellValue) : '';

        try {
            $source = $extractor->embeddedSourceAt($rowNumber);

            if ($source !== null) {
                $contents = $extractor->contentsFromEmbedded($source, $rowNumber, is_string($source));
                $payload[$this->imagePathColumn] = $extractor->store($contents, $this->imageStoragePath, $rowNumber);

                return;
            }

            if ($cellValue === '') {
                return;
            }

            if ($extractor->isWpsCellImageFormula($cellValue)) {
                $this->recordImageWarning($rowNumber, 'Gambar dalam sel (format WPS DISPIMG) tidak terbaca. Salin sebagai gambar biasa atau isi URL/path gambar.');

                return;
            }

            // Import ulang hasil export: gambar sudah tersimpan di disk.
            if ($extractor->isStoredImageValue($cellValue)) {
                return;
            }

            $contents = $extractor->contentsFromCellValue($cellValue, $rowNumber);
            $payload[$this->imagePathColumn] = $extractor->store($contents, $this->imageStoragePath, $rowNumber);
        } catch (Throwable $exception) {
            $this->recordImageWarning($rowNumber, $exception->getMessage());
        }
    }

    public function getWarnings(): array
    {
        return $this->imageWarnings;
    }

    private function recordImageWarning(int $rowNumber, string $message): void
    {
        $this->imageWarnings[] = [
            'row' => $rowNumber,
            'message' => "Baris {$rowNumber}: gambar tidak dapat diimpor. {$message}",
        ];
    }

    private function sheetImages(): SheetImageExtractor
    {
        return $this->sheetImageExtractor ??= new SheetImageExtractor;
    }
}
