<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Category\Application\Excel;

use App\Domains\Catalog\Category\Application\Services\CategoryTreeService;
use App\Domains\Catalog\Category\Infrastructure\Persistence\Models\CategoryModel;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Events\BeforeImport;
use Throwable;

/**
 * Sheet pembaca data kategori. Dipisahkan dari CategoryImport supaya deklarasi
 * WithColumns (untuk memuat gambar) tidak mengubah cara heading row dibaca.
 */
final class CategoryTemplateSheet implements ToCollection, WithHeadingRow
{
    public function __construct(private CategoryImport $import) {}

    public function collection(Collection $rows): void
    {
        $this->import->collection($rows);
    }
}

class CategoryImport extends BaseImport implements SkipsUnknownSheets, WithColumns, WithEvents, WithMultipleSheets
{
    use Importable;

    protected string $modelClass = CategoryModel::class;

    protected string $uniqueKey = 'kategori_level_1';

    protected bool $extractImages = true;

    /** Fallback kolom gambar (D) bila heading 'image_url' tidak ditemukan. */
    protected int $imageColumnIndex = 3;

    protected string $imagePathColumn = 'image_url';

    protected string $imageStoragePath = 'categories/imports';

    /**
     * Mode import dari UI: create (hanya tambah), update (hanya perbarui yang
     * sudah ada), upsert (default), skip (pertahankan data lama).
     */
    public string $importMode = 'upsert';

    /** Baris yang sengaja dilewati karena mode import. */
    protected int $skippedCount = 0;

    public $spreadsheet;

    private SheetImageExtractor $images;

    /** Peringatan non-fatal, mis. gambar yang gagal dibaca. */
    private array $warnings = [];

    public function __construct()
    {
        $this->images = new SheetImageExtractor;
    }

    public function model(): string
    {
        return CategoryModel::class;
    }

    public function uniqueKey(): string
    {
        return 'kategori_level_1';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'id';
    }

    /**
     * Deklarasi kolom gambar wajib ada agar Maatwebsite memuat drawing
     * (di luar mode read-only). Nilai gambar sendiri dibaca langsung dari
     * PhpSpreadsheet melalui SheetImageExtractor.
     */
    public function columns(): array
    {
        return ['image_url' => ImageColumn::make('image_url')];
    }

    /**
     * Hanya sheet pertama (template) yang diproses; sheet contoh & penjelasan
     * diabaikan.
     */
    public function sheets(): array
    {
        return [0 => new CategoryTemplateSheet($this)];
    }

    public function onUnknownSheet(string|int $sheetName): void
    {
        // Abaikan sheet contoh import / penjelasan kolom.
    }

    public function setWorkbookPath(string $workbookPath): void
    {
        $this->images->setWorkbookPath($workbookPath);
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
        ];
    }

    public function indexDrawings(): void
    {
        if (! $this->spreadsheet) {
            return;
        }

        $sheet = $this->spreadsheet->getSheet(0);
        $this->imageColumnIndex = $this->images->index($sheet, $this->imageColumnIndex);
    }

    public function rules(): array
    {
        return [
            'kategori_level_1' => 'required|string|max:255',
            'kategori_level_2' => 'nullable|string|max:255',
            'kategori_level_3' => 'nullable|string|max:255',
            'image_url' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:0',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
            'visible_in_menu' => 'nullable|in:ya,tidak,true,false,1,0',
        ];
    }

    public function customValidation(array $row): array
    {
        return [];
    }

    public function collection(Collection $rows): void
    {
        $service = app(CategoryTreeService::class);

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $data = $this->normalizeRow($row->toArray());

            if ($this->isEmptyRow($data)) {
                continue;
            }

            try {
                $applied = DB::transaction(function () use ($data, $rowNumber, $service): bool {
                    $levels = $service->levelsFromRow($data);

                    if ($levels[0] === '') {
                        throw new \InvalidArgumentException('kategori_level_1 wajib diisi.');
                    }

                    if ($levels[2] !== '' && $levels[1] === '') {
                        throw new \InvalidArgumentException('kategori_level_3 diisi tetapi kategori_level_2 kosong.');
                    }

                    $payload = [
                        'sort_order' => (int) ($data['sort_order'] ?? 0),
                        'is_active' => $this->parseBoolean($data['aktif'] ?? true),
                        'is_visible_in_menu' => $this->parseBoolean($data['visible_in_menu'] ?? true),
                    ];

                    $imagePath = $this->resolveImage($rowNumber, $data, $service, $levels);
                    if ($imagePath !== null) {
                        $payload['image_url'] = $imagePath;
                    }

                    // Hormati mode import supaya "update" tidak membuat data
                    // baru dan "create" tidak menimpa data yang sudah ada.
                    $existing = $service->findPath($levels);

                    if ($this->importMode === 'update' && ! $existing) {
                        $this->skippedCount++;
                        $this->recordWarning($rowNumber, 'Kategori belum ada, dilewati karena mode import "update".');

                        return false;
                    }

                    if (in_array($this->importMode, ['create', 'skip'], true) && $existing) {
                        $this->skippedCount++;

                        return false;
                    }

                    $service->resolveOrCreate($levels, $this->importMode === 'skip' ? [] : $payload);

                    return true;
                });

                if ($applied) {
                    $this->importedCount++;
                }
            } catch (Throwable $exception) {
                $this->failedCount++;
                $this->errors[] = [
                    'row' => $rowNumber,
                    'data' => $data,
                    'error' => "Baris {$rowNumber}: ".$exception->getMessage(),
                ];
                Log::warning("Category import row {$rowNumber}: ".$exception->getMessage());
            }
        }
    }

    /**
     * Ambil gambar untuk satu baris: drawing tersemat, gambar dalam sel WPS,
     * atau nilai sel `image_url` (URL/path storage).
     */
    private function resolveImage(int $rowNumber, array $data, CategoryTreeService $service, array $levels): ?string
    {
        if (! $this->extractImages) {
            return null;
        }

        $source = $this->images->embeddedSourceAt($rowNumber);
        $fromCellValue = false;

        if ($source === null) {
            $cellValue = $data['image_url'] ?? null;
            if (! is_string($cellValue) || trim($cellValue) === '') {
                return null;
            }
            $cellValue = trim($cellValue);
            if ($this->images->isWpsCellImageFormula($cellValue)) {
                $this->recordWarning($rowNumber, 'Gambar dalam sel (format WPS DISPIMG) tidak dapat dibaca. Salin gambar sebagai gambar biasa atau isi URL/path gambar.');

                return null;
            }

            // Import ulang hasil export: kategori sudah memakai gambar itu.
            $existing = $service->findPath($levels);
            if ($existing && $this->isSameImage((string) $existing->image_url, $cellValue)) {
                return null;
            }

            $source = $cellValue;
            $fromCellValue = true;
        }

        try {
            $contents = $fromCellValue
                ? $this->images->contentsFromCellValue($source, $rowNumber)
                : $this->images->contentsFromEmbedded($source, $rowNumber, is_string($source));

            // Gambar yang isinya sama dengan gambar kategori saat ini tidak
            // perlu disimpan ulang (mis. export lalu import ulang).
            $existing = $service->findPath($levels);
            $current = $existing ? $this->images->storedContents((string) $existing->image_url) : null;
            if ($current !== null && hash_equals(hash('sha256', $current), hash('sha256', $contents))) {
                return null;
            }

            return $this->images->store($contents, $this->imageStoragePath, $rowNumber);
        } catch (Throwable $exception) {
            $this->recordWarning($rowNumber, 'Gambar tidak dapat diimpor: '.$exception->getMessage());

            return null;
        }
    }

    private function isSameImage(string $storedPath, string $cellValue): bool
    {
        $storedPath = trim($storedPath);
        if ($storedPath === '') {
            return false;
        }

        return $storedPath === $cellValue
            || url('storage/'.ltrim($storedPath, '/')) === $cellValue;
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    private function recordWarning(int $rowNumber, string $message): void
    {
        $this->warnings[] = [
            'row' => $rowNumber,
            'message' => "Baris {$rowNumber}: {$message}",
        ];
        Log::warning("Category import row {$rowNumber}: {$message}");
    }

    private function normalizeRow(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            $key = strtolower(trim((string) $key));
            $normalized[$key] = is_string($value) ? trim($value) : $value;
        }

        return $normalized;
    }

    private function isEmptyRow(array $data): bool
    {
        return trim((string) ($data['kategori_level_1'] ?? '')) === ''
            && trim((string) ($data['kategori_level_2'] ?? '')) === ''
            && trim((string) ($data['kategori_level_3'] ?? '')) === '';
    }

    private function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['ya', 'true', '1', 'yes'], true);
    }
}
