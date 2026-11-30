<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Promotion\Application\Excel;

use App\Domains\Catalog\Promotion\Infrastructure\Persistence\Models\PromotionModel;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeImport;

class PromotionImport extends BaseImport implements WithColumns, WithEvents
{
    protected string $modelClass = PromotionModel::class;
    protected string $uniqueKey = 'nama';
    protected bool $extractImages = true;
    protected string $imageStoragePath = 'promotions/imports';
    protected string $mobileImageStoragePath = 'promotions/imports/mobile';

    protected array $relationMappings = [];

    /** Workbook aktif; dibutuhkan untuk membaca gambar yang disematkan. */
    public $spreadsheet;

    public string $importMode = 'upsert';

    private SheetImageExtractor $desktopImages;
    private SheetImageExtractor $mobileImages;
    private ?string $workbookPath = null;
    private bool $imagesIndexed = false;
    private int $skippedCount = 0;

    public function __construct()
    {
        $this->desktopImages = new SheetImageExtractor;
        $this->mobileImages = new SheetImageExtractor;
    }

    public function model(): string
    {
        return PromotionModel::class;
    }

    public function uniqueKey(): string
    {
        return 'nama';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'name';
    }

    /**
     * Nama promosi unik tanpa memandang huruf besar/kecil, sama seperti
     * validasi di PromotionRepository::nameExists().
     */
    protected function findExisting(string $uniqueValue)
    {
        return PromotionModel::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($uniqueValue))])
            ->first();
    }

    /**
     * Deklarasi kolom gambar wajib ada agar reader memuat drawing, bukan mode
     * read-only yang membuang semua gambar tersemat.
     */
    public function columns(): array
    {
        return [
            'image_url' => ImageColumn::make('image_url'),
            'mobile_image_url' => ImageColumn::make('mobile_image_url'),
        ];
    }

    public function setWorkbookPath(string $workbookPath): void
    {
        $this->workbookPath = $workbookPath;
        $this->desktopImages->setWorkbookPath($workbookPath);
        $this->mobileImages->setWorkbookPath($workbookPath);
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

                if (! $import->spreadsheet) {
                    return;
                }

                $import->indexImages();
            },
        ];
    }

    private function indexImages(): void
    {
        if ($this->imagesIndexed || ! $this->spreadsheet) {
            return;
        }

        $sheet = $this->spreadsheet->getSheet(0);
        $this->desktopImages->indexColumn($sheet, 0);
        $this->mobileImages->indexColumn($sheet, 1);
        $this->imagesIndexed = true;
    }

    /**
     * Fallback bila event BeforeImport tidak memberi spreadsheet (mis. dipanggil
     * langsung dari test): muat workbook dari path yang diberikan controller.
     */
    private function ensureImagesIndexed(): void
    {
        if ($this->imagesIndexed) {
            return;
        }

        if (! $this->spreadsheet && $this->workbookPath && is_file($this->workbookPath)) {
            $this->spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($this->workbookPath);
        }

        $this->indexImages();
    }

    public function rules(): array
    {
        return [
            'image_url' => 'nullable|string',
            'mobile_image_url' => 'nullable|string',
            'nama' => 'required|string|max:150',
            'jenis_klik' => 'nullable|in:none,product,category,voucher,promotion,page,url',
            // Excel mengirim sel angka sebagai int, jadi jangan paksa string.
            'target_id' => 'nullable|numeric|min:0',
            'target_url' => 'nullable|string|max:500',
            'urutan' => 'nullable|integer|min:0',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
        ];
    }

    public function customValidation(array $row): array
    {
        return [];
    }

    protected function preparePayload(array $data, $existing = null): array
    {
        return [
            'name' => trim((string) ($data['nama'] ?? '')),
            'click_action' => $data['jenis_klik'] ?? 'none',
            'target_id' => ! empty($data['target_id']) ? (int) $data['target_id'] : null,
            'target_url' => $data['target_url'] ?? null,
            // image_url / mobile_image_url NOT NULL tanpa default → isi string
            // kosong saat create, tetapi jangan timpa gambar lama saat update.
            'image_url' => (string) ($data['image_url'] ?? ''),
            'mobile_image_url' => (string) ($data['mobile_image_url'] ?? ''),
            'sort_order' => (int) ($data['urutan'] ?? 0),
            'is_active' => $this->parseBoolean($data['aktif'] ?? true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ];
    }

    protected function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = strtolower(trim((string) $value));

        return in_array($value, ['ya', 'true', '1', 'yes'], true);
    }

    public function collection(Collection $rows): void
    {
        DB::transaction(function () use ($rows): void {
            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;

                try {
                    $data = $this->normalizeData($row->toArray());
                    $name = trim((string) ($data['nama'] ?? ''));

                    if ($name === '') {
                        throw new \InvalidArgumentException('Nama promosi wajib diisi.');
                    }

                    $existing = $this->findExisting($name);

                    if ($this->importMode === 'create' && $existing) {
                        throw new \InvalidArgumentException("Promosi '{$name}' sudah terdaftar.");
                    }

                    if ($this->importMode === 'update' && ! $existing) {
                        throw new \InvalidArgumentException("Promosi '{$name}' tidak ditemukan untuk diperbarui.");
                    }

                    if ($this->importMode === 'skip' && $existing) {
                        $this->skippedCount++;

                        continue;
                    }

                    $payload = $this->preparePayload($data, $existing);
                    $this->validateTarget($payload);

                    $imagePath = $this->resolveImage($rowNumber, $data, 'image_url', $this->desktopImages, 0, true);
                    if ($imagePath !== null) {
                        $payload['image_url'] = $imagePath;
                    }

                    $mobileImagePath = $this->resolveImage($rowNumber, $data, 'mobile_image_url', $this->mobileImages, 1, false);
                    if ($mobileImagePath !== null) {
                        $payload['mobile_image_url'] = $mobileImagePath;
                    }

                    if ($existing) {
                        // Jangan hapus gambar yang sudah ada kalau sel Excel kosong.
                        if ($payload['image_url'] === '') {
                            unset($payload['image_url']);
                        }
                        if ($payload['mobile_image_url'] === '') {
                            unset($payload['mobile_image_url']);
                        }

                        $existing->update($payload);
                    } else {
                        PromotionModel::create($payload);
                    }

                    $this->importedCount++;
                } catch (\Throwable $e) {
                    $this->failedCount++;
                    $this->errors[] = [
                        'row' => $rowNumber,
                        'data' => $row->toArray(),
                        'error' => $e->getMessage(),
                    ];
                    Log::error("Promotion import error at row {$rowNumber}: ".$e->getMessage());
                }
            }
        });
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /**
     * Ambil gambar dari drawing tersemat atau nilai sel. Nilai sel yang sudah
     * berupa URL/path dipertahankan agar export → import ulang tidak mengunduh
     * ulang gambar yang sama.
     */
    private function resolveImage(
        int $rowNumber,
        array $data,
        string $field,
        SheetImageExtractor $images,
        int $columnIndex,
        bool $allowRowFallback,
    ): ?string {
        if (! $this->extractImages) {
            return null;
        }

        $this->ensureImagesIndexed();
        $source = $images->embeddedSourceAt($rowNumber, $allowRowFallback);

        if ($source !== null) {
            try {
                $contents = $images->contentsFromEmbedded($source, $rowNumber, is_string($source));
                $directory = $columnIndex === 0 ? $this->imageStoragePath : $this->mobileImageStoragePath;

                return $images->store($contents, $directory, $rowNumber);
            } catch (\Throwable $exception) {
                Log::warning("Promotion {$field} image row {$rowNumber}: ".$exception->getMessage());

                // Jangan gagalkan seluruh baris hanya karena gambar rusak.
                return null;
            }
        }

        $cellValue = trim((string) ($data[$field] ?? ''));
        if ($cellValue === '') {
            return null;
        }

        // Gambar dalam sel WPS tidak bisa dibaca sebagai nilai biasa; biarkan
        // nilai sel dipertahankan agar tidak menghapus data lama.
        if ($images->isWpsCellImageFormula($cellValue)) {
            return null;
        }

        return $cellValue;
    }

    private function validateTarget(array $payload): void
    {
        $action = (string) ($payload['click_action'] ?? 'none');
        $targetId = (int) ($payload['target_id'] ?? 0);
        $targetUrl = trim((string) ($payload['target_url'] ?? ''));

        if (in_array($action, ['product', 'category', 'voucher', 'promotion'], true) && $targetId <= 0) {
            throw new \InvalidArgumentException(match ($action) {
                'product' => 'Produk target wajib dipilih.',
                'category' => 'Kategori target wajib dipilih.',
                'voucher' => 'Voucher target wajib dipilih.',
                default => 'Promosi target wajib dipilih.',
            });
        }

        if ($action === 'product' && $targetId > 0) {
            $exists = DB::table('products')->where('id', $targetId)->where('is_active', true)->whereNull('deleted_at')->exists();
            if (! $exists) {
                throw new \InvalidArgumentException('Produk target tidak valid.');
            }
        }

        if ($action === 'category' && $targetId > 0) {
            $exists = DB::table('categories')->where('id', $targetId)->where('is_active', true)->whereNull('deleted_at')->exists();
            if (! $exists) {
                throw new \InvalidArgumentException('Kategori target tidak valid.');
            }
        }

        if ($action === 'voucher' && $targetId > 0) {
            $exists = DB::table('vouchers')->where('id', $targetId)->where('is_active', true)->whereNull('deleted_at')->exists();
            if (! $exists) {
                throw new \InvalidArgumentException('Voucher target tidak valid atau tidak aktif.');
            }
        }

        if ($action === 'promotion' && $targetId > 0) {
            $exists = DB::table('promotions')->where('id', $targetId)->whereNull('deleted_at')->exists();
            if (! $exists) {
                throw new \InvalidArgumentException('Promosi target tidak valid.');
            }
        }

        if ($action === 'page' && ! $this->isInternalPath($targetUrl)) {
            throw new \InvalidArgumentException('Halaman target wajib berupa path internal, contoh /promotions.');
        }

        if ($action === 'url' && $targetUrl === '') {
            throw new \InvalidArgumentException('URL target wajib diisi.');
        }

        if ($action === 'url' && ! $this->isInternalPath($targetUrl) && filter_var($targetUrl, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('URL target harus berupa URL lengkap atau path internal.');
        }
    }

    private function isInternalPath(string $value): bool
    {
        return $value !== '' && str_starts_with($value, '/') && ! str_starts_with($value, '//');
    }
}
