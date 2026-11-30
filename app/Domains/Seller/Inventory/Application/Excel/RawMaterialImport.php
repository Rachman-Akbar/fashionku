<?php

declare(strict_types=1);

namespace App\Domains\Seller\Inventory\Application\Excel;

use App\Domains\Seller\Inventory\Infrastructure\Persistence\Models\RawMaterialModel;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use App\Domains\Shared\Excel\Application\Templates\BaseTemplateExport;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\BeforeImport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class RawMaterialImport extends BaseImport implements WithColumns, WithEvents
{
    use Importable;

    protected string $modelClass = RawMaterialModel::class;
    protected string $uniqueKey = 'kode_bahan';
    protected bool $extractImages = true;
    protected int $imageColumnIndex = 1;
    protected string $imagePathColumn = 'image';
    protected string $imageStoragePath = 'raw-materials/imports';

    public $spreadsheet;

    /** Pembaca gambar sheet (sama dengan modul Product). */
    private SheetImageExtractor $images;

    /** Peringatan non-fatal (mis. gambar gagal dibaca) yang tetap ditampilkan ke pengguna. */
    private array $warnings = [];

    public function __construct()
    {
        $this->images = new SheetImageExtractor;
    }

    public function model(): string
    {
        return RawMaterialModel::class;
    }

    public function uniqueKey(): string
    {
        return 'kode_bahan';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'code';
    }

    public function rules(): array
    {
        return [
            'kode_bahan' => 'nullable|string|max:100',
            'nama' => 'required|string|max:255',
            'satuan' => 'required|string|max:50',
            'stok_awal' => 'nullable|numeric|min:0',
            'biaya_satuan' => 'nullable|numeric|min:0',
            'stok_minimum' => 'nullable|numeric|min:0',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
        ];
    }

    public function customValidation(array $row): array
    {
        $errors = [];

        // kode_bahan opsional — dibuat otomatis oleh sistem jika kosong
        if (empty($row['nama'])) {
            $errors['nama'] = 'Nama bahan wajib diisi';
        }

        if (empty($row['satuan'])) {
            $errors['satuan'] = 'Satuan wajib diisi';
        }

        return $errors;
    }

    public function columns(): array
    {
        return ['image' => ImageColumn::make('image')];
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
                // No-op: rows processed via BaseImport::collection()
            },
        ];
    }

    public function setWorkbookPath(string $workbookPath): void
    {
        // Diperlukan agar gambar tersemat / gambar dalam sel WPS terbaca.
        $this->images->setWorkbookPath($workbookPath);
    }

    /**
     * Tentukan kolom gambar dari heading 'image' dan indeks gambar tersemat
     * (drawing) pada sheet yang diimpor. Tanpa ini reader memakai mode read-only
     * dan gambar hilang, atau gambar yang bergeser sedikit dari selnya diabaikan.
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
        \Illuminate\Support\Facades\Log::warning("Raw material import row {$rowNumber}: {$message}");
    }

    protected function processRow(Collection $row, int $rowNumber): void
    {
        $data = $row->toArray();
        $data = $this->normalizeData($data);

        // Kode bahan opsional — generate otomatis jika kosong
        $key = strtolower(trim($this->uniqueKey()));
        if (empty($data[$key] ?? null)) {
            $data[$key] = 'BHN-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4));
        }

        $uniqueValue = $this->getUniqueValue($data);
        if (! $uniqueValue) {
            throw new \InvalidArgumentException("Unique key '{$this->uniqueKey()}' is required");
        }

        $existing = $this->findExisting($uniqueValue);

        $payload = $this->preparePayload($data, $existing);

        if ($this->extractImages) {
            $this->extractAndSaveImage($rowNumber, $payload, $data);
        }

        $this->resolveRelations($payload);

        if ($existing) {
            $existing->update($payload);
        } else {
            $this->model()::create($payload);
        }
    }

    protected function preparePayload(array $data, $existing = null): array
    {
        $payload = parent::preparePayload($data, $existing);

        $payload['code'] = strtolower(trim($data['kode_bahan'] ?? ''));
        $payload['name'] = $data['nama'] ?? '';
        $payload['unit'] = $data['satuan'] ?? '';
        $payload['stock'] = (float) ($data['stok_awal'] ?? 0);
        $payload['average_cost'] = (float) ($data['biaya_satuan'] ?? 0);
        $payload['minimum_stock'] = (float) ($data['stok_minimum'] ?? 0);
        $payload['is_active'] = $this->parseBoolean($data['aktif'] ?? true);

        return $payload;
    }

    protected function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $value = strtolower(trim((string) $value));
        return in_array($value, ['ya', 'true', '1', 'yes'], true);
    }

    protected function extractAndSaveImage(int $rowNumber, array &$payload, array $data = []): void
    {
        $source = $this->images->embeddedSourceAt($rowNumber);
        $fromCellValue = false;

        // Tidak semua file menyematkan gambar sebagai drawing: hasil export dan
        // file buatan pengguna sering hanya berisi URL/path di kolom gambar.
        if ($source === null) {
            $cellValue = $data['image'] ?? null;
            if (! is_string($cellValue) || trim($cellValue) === '') {
                return;
            }
            $cellValue = trim($cellValue);
            if ($this->images->isWpsCellImageFormula($cellValue)) {
                $this->recordWarning($rowNumber, 'Gambar dalam sel (format WPS DISPIMG) tidak dapat dibaca dari file. Salin gambar sebagai gambar biasa atau isi URL/path gambar.');

                return;
            }
            $source = $cellValue;
            $fromCellValue = true;
        }

        try {
            $contents = $fromCellValue
                ? $this->images->contentsFromCellValue($source, $rowNumber)
                : $this->images->contentsFromEmbedded($source, $rowNumber, is_string($source));
            $payload['image'] = $this->images->store($contents, $this->imageStoragePath, $rowNumber);
        } catch (\Throwable $exception) {
            $this->recordWarning($rowNumber, 'Gambar tidak dapat diimpor: ' . $exception->getMessage());
        }
    }
}
