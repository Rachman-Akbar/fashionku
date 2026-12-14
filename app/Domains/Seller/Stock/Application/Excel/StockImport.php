<?php

declare(strict_types=1);

namespace App\Domains\Seller\Stock\Application\Excel;

use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use App\Domains\Shared\Excel\Application\Templates\BaseTemplateExport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\BeforeImport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class StockImport extends BaseImport implements WithColumns, WithEvents
{
    use Importable;

    protected string $modelClass = ProductVariantModel::class;
    protected string $uniqueKey = 'sku';
    protected bool $extractImages = true;
    protected int $imageColumnIndex = 9;
    protected string $imagePathColumn = 'thumbnail';
    protected string $imageStoragePath = 'stock/imports';

    public $spreadsheet;

    private SheetImageExtractor $images;
    private array $warnings = [];
    private array $pendingImages = [];

    public function __construct()
    {
        $this->images = new SheetImageExtractor;
    }

    public function model(): string
    {
        return ProductVariantModel::class;
    }

    public function uniqueKey(): string
    {
        return 'sku';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'sku';
    }

    public function rules(): array
    {
        return [
            'sku' => 'required|string|max:100|exists:product_variants,sku',
            'stok_tersedia' => 'required|numeric|min:0',
            'stok_reserved' => 'nullable|numeric|min:0',
            'stok_booked' => 'nullable|numeric|min:0',
            'stok_preorder' => 'nullable|numeric|min:0',
            'stok_minimum' => 'nullable|numeric|min:0',
            'alasan_penyesuaian' => 'nullable|string',
            'gambar' => 'nullable|string',
        ];
    }

    public function customValidation(array $row): array
    {
        $errors = [];

        if (empty($row['sku'])) {
            $errors['sku'] = 'SKU varian wajib diisi';
        }

        if (! isset($row['stok_tersedia']) || $row['stok_tersedia'] === '') {
            $errors['stok_tersedia'] = 'Stok tersedia wajib diisi';
        }

        return $errors;
    }

    public function columns(): array
    {
        return ['gambar' => ImageColumn::make('gambar')];
    }

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => function (BeforeImport $event): void {
                $import = $event->getConcernable();
                if ($import instanceof self) {
                    $import->spreadsheet = $event->getReader()->getDelegate();
                    $import->indexDrawings();
                }
            },
            AfterImport::class => function (): void {
                // Baris diproses melalui BaseImport::collection().
            },
        ];
    }

    public function setWorkbookPath(string $workbookPath): void
    {
        // Diperlukan agar gambar tersemat / gambar dalam sel WPS terbaca.
        $this->images->setWorkbookPath($workbookPath);
    }

    /**
     * Tentukan kolom gambar dari heading 'gambar' dan indeks gambar tersemat
     * (drawing) pada sheet yang diimpor.
     */
    public function indexDrawings(): void
    {
        if (! $this->spreadsheet instanceof Spreadsheet) {
            return;
        }

        $sheet = $this->spreadsheet->getSheet(0) ?? $this->spreadsheet->getActiveSheet();
        $this->imageColumnIndex = $this->images->index($sheet, $this->imageColumnIndex);
    }

    /**
     * Peringatan non-fatal (mis. gambar gagal dibaca) agar baris tetap masuk
     * tetapi pengguna tahu apa yang perlu diperbaiki.
     *
     * @return array<int, array{row: int, message: string}>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    private function recordWarning(int $rowNumber, string $message): void
    {
        $this->warnings[] = [
            'row' => $rowNumber,
            'message' => "Baris {$rowNumber}: {$message}",
        ];
        \Illuminate\Support\Facades\Log::warning("Stock import row {$rowNumber}: {$message}");
    }

    protected function processRow(Collection $row, int $rowNumber): void
    {
        $data = $row->toArray();
        $data = $this->normalizeData($data);

        $sku = trim((string) ($data['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('SKU varian wajib diisi');
        }

        $existing = $this->findExisting($sku);
        if (! $existing) {
            throw new \InvalidArgumentException('SKU tidak ditemukan: ' . $sku);
        }

        $payload = [
            'stock' => (int) ($data['stok_tersedia'] ?? 0),
            'reserved_stock' => (int) ($data['stok_reserved'] ?? 0),
            'booked_stock' => (int) ($data['stok_booked'] ?? 0),
            'preorder_stock' => (int) ($data['stok_preorder'] ?? 0),
            'min_stock' => (int) ($data['stok_minimum'] ?? 0),
            'updated_by' => auth()->id(),
        ];

        if ($this->extractImages) {
            $this->extractAndSaveImage($rowNumber, $payload, $data);
        }

        $existing->update($payload);

        // Terapkan gambar yang diimpor ke thumbnail produk induk varian.
        if (! empty($this->pendingImages[$sku] ?? null)) {
            $product = $existing->product;
            if ($product) {
                $product->forceFill(['thumbnail' => $this->pendingImages[$sku]])->save();
            }
            unset($this->pendingImages[$sku]);
        }
    }

    protected function extractAndSaveImage(int $rowNumber, array &$payload, array $data = []): void
    {
        $source = $this->images->embeddedSourceAt($rowNumber);
        $fromCellValue = false;

        // Tidak semua file menyematkan gambar sebagai drawing: hasil export dan
        // file buatan pengguna sering hanya berisi URL/path di kolom gambar.
        if ($source === null) {
            $cellValue = $data['gambar'] ?? null;
            if (! is_string($cellValue) || trim($cellValue) === '') {
                return;
            }
            $cellValue = trim($cellValue);
            if ($this->images->isWpsCellImageFormula($cellValue)) {
                $this->recordWarning($rowNumber, 'Gambar dalam sel (format WPS DISPIMG) tidak dapat dibaca dari file. Isi URL/path gambar.');

                return;
            }
            $source = $cellValue;
            $fromCellValue = true;
        }

        try {
            $contents = $fromCellValue
                ? $this->images->contentsFromCellValue($source, $rowNumber)
                : $this->images->contentsFromEmbedded($source, $rowNumber, is_string($source));
            $path = $this->images->store($contents, $this->imageStoragePath, $rowNumber);
            $sku = trim((string) ($data['sku'] ?? ''));
            $this->pendingImages[$sku] = $path;
        } catch (\Throwable $exception) {
            $this->recordWarning($rowNumber, 'Gambar tidak dapat diimpor: ' . $exception->getMessage());
        }
    }
}
