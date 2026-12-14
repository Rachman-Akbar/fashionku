<?php

declare(strict_types=1);

namespace App\Domains\Order\Voucher\Application\Excel;

use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Domains\Order\Voucher\Domain\Entities\Voucher;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeImport;

class VoucherImport extends BaseImport implements WithEvents
{
    protected string $modelClass = Voucher::class;

    protected string $uniqueKey = 'kode_voucher';

    protected bool $extractImages = true;

    protected int $imageColumnIndex = 1;

    protected string $imageStoragePath = 'vouchers/imports';

    /** Workbook aktif; dibutuhkan untuk membaca gambar yang disematkan. */
    public $spreadsheet;

    public string $importMode = 'upsert';

    private SheetImageExtractor $images;

    private ?string $workbookPath = null;

    private bool $imagesIndexed = false;

    private int $skippedCount = 0;

    public function __construct()
    {
        $this->images = new SheetImageExtractor;
    }

    public function model(): string
    {
        return Voucher::class;
    }

    public function uniqueKey(): string
    {
        return 'kode_voucher';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'code';
    }

    /**
     * Kode voucher disimpan lowercase, jadi pencarian existing juga harus
     * case-insensitive agar import ulang memperbarui baris yang sama.
     */
    protected function findExisting(string $uniqueValue)
    {
        return Voucher::query()
            ->whereRaw('LOWER(TRIM(code)) = ?', [mb_strtolower(trim($uniqueValue))])
            ->first();
    }

    public function setWorkbookPath(string $workbookPath): void
    {
        $this->workbookPath = $workbookPath;
        $this->images->setWorkbookPath($workbookPath);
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
        $this->images->indexColumn($sheet, $this->imageColumnIndex);
        $this->imagesIndexed = true;
    }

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
            'kode_voucher' => 'required|string|max:50',
            'image' => 'nullable',
            'nama' => 'required|string|max:100',
            'target_diskon' => 'nullable|in:product,shipping',
            'tipe_diskon' => 'nullable|in:fixed,percentage',
            'nilai_diskon' => 'required|numeric|min:0.01',
            'min_belanja' => 'nullable|numeric|min:0',
            'min_item' => 'nullable|integer|min:0',
            'min_produk_berbeda' => 'nullable|integer|min:0',
            'min_qty_produk_sama' => 'nullable|integer|min:0',
            'maks_diskon' => 'nullable|numeric|min:0',
            'mulai' => 'nullable',
            'berakhir' => 'nullable',
            'limit_pemakaian' => 'nullable|integer|min:0',
            'limit_per_user' => 'nullable|integer|min:0',
            'syarat_ketentuan' => 'nullable|string',
            'produk_terkait' => 'nullable|string',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
        ];
    }

    public function customValidation(array $row): array
    {
        $errors = [];

        if (($row['tipe_diskon'] ?? '') === 'percentage' && ($row['nilai_diskon'] ?? 0) > 100) {
            $errors['nilai_diskon'] = 'Diskon persen max 100%';
        }

        return $errors;
    }

    public function collection(Collection $rows): void
    {
        DB::transaction(function () use ($rows): void {
            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;

                try {
                    $data = $this->normalizeData($row->toArray());
                    $code = strtolower(trim((string) ($data['kode_voucher'] ?? '')));

                    if ($code === '') {
                        throw new \InvalidArgumentException('Kode voucher wajib diisi.');
                    }

                    $name = trim((string) ($data['nama'] ?? ''));
                    if ($name === '') {
                        throw new \InvalidArgumentException('Nama voucher wajib diisi.');
                    }

                    $existing = $this->findExisting($code);

                    if ($this->importMode === 'create' && $existing) {
                        throw new \InvalidArgumentException("Voucher '{$code}' sudah terdaftar.");
                    }

                    if ($this->importMode === 'update' && ! $existing) {
                        throw new \InvalidArgumentException("Voucher '{$code}' tidak ditemukan untuk diperbarui.");
                    }

                    if ($this->importMode === 'skip' && $existing) {
                        $this->skippedCount++;

                        continue;
                    }

                    $payload = $this->preparePayload($data, $existing);

                    $imagePath = $this->resolveImage($rowNumber, $data);
                    if ($imagePath !== null) {
                        $payload['image'] = $imagePath;
                    }

                    $productIds = $this->resolveProductIds($data['produk_terkait'] ?? '');

                    if ($existing) {
                        if (($payload['image'] ?? null) === '') {
                            unset($payload['image']);
                        }

                        $existing->update($payload);
                        $voucherId = $existing->id;
                    } else {
                        $voucher = Voucher::create($payload);
                        $voucherId = $voucher->id;
                    }

                    $this->syncProducts($voucherId, $productIds);
                    $this->importedCount++;
                } catch (\Throwable $e) {
                    $this->failedCount++;
                    $this->errors[] = [
                        'row' => $rowNumber,
                        'data' => $row->toArray(),
                        'error' => $e->getMessage(),
                    ];
                    Log::error("Voucher import error at row {$rowNumber}: ".$e->getMessage());
                }
            }
        });
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    protected function preparePayload(array $data, $existing = null): array
    {
        $discountType = (string) ($data['tipe_diskon'] ?? 'percentage');
        $discountValue = (float) ($data['nilai_diskon'] ?? 0);

        if ($discountValue <= 0) {
            throw new \InvalidArgumentException('Nilai diskon harus lebih besar dari 0.');
        }

        if ($discountType === 'percentage' && $discountValue > 100) {
            throw new \InvalidArgumentException('Diskon persentase tidak boleh melebihi 100%.');
        }

        $startsAt = $this->parseDate($data['mulai'] ?? null) ?? $existing?->starts_at ?? now();
        $endsAt = $this->parseDate($data['berakhir'] ?? null) ?? $existing?->ends_at ?? now()->addDays(7);

        if (Carbon::parse($endsAt)->isBefore(Carbon::parse($startsAt))) {
            throw new \InvalidArgumentException('Tanggal berakhir harus setelah tanggal mulai.');
        }

        $payload = [
            'code' => strtolower(trim((string) ($data['kode_voucher'] ?? ''))),
            'name' => trim((string) ($data['nama'] ?? '')),
            'discount_target' => (string) ($data['target_diskon'] ?? 'product'),
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'min_spend' => (float) ($data['min_belanja'] ?? 0),
            'min_items' => (int) ($data['min_item'] ?? 0),
            'min_distinct_products' => (int) ($data['min_produk_berbeda'] ?? 0),
            'min_same_product_qty' => (int) ($data['min_qty_produk_sama'] ?? 0),
            'max_discount' => (float) ($data['maks_diskon'] ?? 0),
            'terms' => trim((string) ($data['syarat_ketentuan'] ?? '')) ?: null,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'usage_limit' => (int) ($data['limit_pemakaian'] ?? 0),
            'usage_limit_per_user' => (int) ($data['limit_per_user'] ?? 0),
            'is_active' => $this->parseBoolean($data['aktif'] ?? true),
            'updated_by' => auth()->id(),
        ];

        if (! $existing) {
            $payload['created_by'] = auth()->id();
            $payload['used_count'] = 0;
        }

        return $payload;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value));
        }

        return Carbon::parse((string) $value);
    }

    /**
     * Nilai `produk_terkait` berisi SKU varian (dipisah titik koma). SKU
     * dipetakan ke produk induk karena voucher_products menyimpan product_id.
     *
     * @return array<int, int>
     */
    private function resolveProductIds(mixed $value): array
    {
        $codes = array_values(array_filter(array_map(
            'trim',
            explode(';', (string) $value)
        )));

        if ($codes === []) {
            return [];
        }

        $normalized = array_values(array_unique(array_map('mb_strtolower', $codes)));

        $variants = ProductVariantModel::query()
            ->where(function ($query) use ($normalized): void {
                foreach ($normalized as $code) {
                    $query->orWhereRaw('LOWER(TRIM(sku)) = ?', [$code]);
                }
            })
            ->get(['sku', 'product_id']);

        $rows = $variants
            ->pluck('product_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $found = $variants
            ->pluck('sku')
            ->map(fn (mixed $sku): string => mb_strtolower((string) $sku))
            ->all();

        $missing = array_values(array_diff($normalized, $found));
        if ($missing !== []) {
            throw new \InvalidArgumentException('SKU produk tidak ditemukan: '.implode(', ', $missing).'.');
        }

        return $rows;
    }

    /**
     * @param  array<int, int>  $productIds
     */
    private function syncProducts(int $voucherId, array $productIds): void
    {
        $validIds = ProductModel::query()
            ->whereIn('id', $productIds)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        DB::table('voucher_products')->where('voucher_id', $voucherId)->delete();

        foreach ($validIds as $productId) {
            DB::table('voucher_products')->insert([
                'voucher_id' => $voucherId,
                'product_id' => $productId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function resolveImage(int $rowNumber, array $data): ?string
    {
        if (! $this->extractImages) {
            return null;
        }

        $this->ensureImagesIndexed();
        $source = $this->images->embeddedSourceAt($rowNumber);

        if ($source !== null) {
            try {
                $contents = $this->images->contentsFromEmbedded($source, $rowNumber, is_string($source));

                return $this->images->store($contents, $this->imageStoragePath, $rowNumber);
            } catch (\Throwable $exception) {
                Log::warning("Voucher image row {$rowNumber}: ".$exception->getMessage());

                // Jangan gagalkan seluruh baris hanya karena gambar rusak.
                return null;
            }
        }

        $cellValue = trim((string) ($data['image'] ?? ''));
        if ($cellValue === '' || $this->images->isWpsCellImageFormula($cellValue)) {
            return null;
        }

        // Normalisasi URL absolut (/storage/...) hasil export menjadi path
        // relatif disk `public` agar konsisten dengan data dari form.
        return (string) (StoredImagePath::toStoragePath($cellValue) ?? $cellValue);
    }

    protected function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = strtolower(trim((string) $value));

        return in_array($value, ['ya', 'true', '1', 'yes'], true);
    }
}
