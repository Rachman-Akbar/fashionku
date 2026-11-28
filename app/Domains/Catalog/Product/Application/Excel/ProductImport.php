<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Product\Application\Excel;

use App\Domains\Catalog\Category\Application\Services\CategoryTreeService;
use App\Domains\Catalog\Category\Infrastructure\Persistence\Models\CategoryModel;
use App\Domains\Catalog\Product\Costing\Application\Services\ProductCostingService;
use App\Domains\Catalog\Product\Costing\Infrastructure\Persistence\Models\ProductCostingModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductAttributeModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductAttributeValueModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductImageModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantMaterialModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantValueModel;
use App\Domains\Seller\Inventory\Infrastructure\Persistence\Models\RawMaterialModel;
use App\Domains\Shared\Codes\Application\Services\CodePatternService;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Events\BeforeImport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use Throwable;

final class ProductRowSheet implements ToCollection, WithHeadingRow
{
    public function __construct(private ProductImport $import) {}

    public function collection(Collection $rows): void
    {
        $this->import->importProductRows($rows);
    }
}

final class ProductMaterialSheet implements ToCollection, WithHeadingRow
{
    public function __construct(private ProductImport $import) {}

    public function collection(Collection $rows): void
    {
        $this->import->importMaterialRows($rows);
    }
}

class ProductImport extends BaseImport implements SkipsUnknownSheets, WithColumns, WithEvents, WithMultipleSheets
{
    use Importable;

    protected string $modelClass = ProductModel::class;

    protected string $uniqueKey = 'kode_produk';

    protected bool $extractImages = true;

    protected int $imageColumnIndex = 1;

    protected string $imagePathColumn = 'thumbnail';

    protected string $imageStoragePath = 'products/imports';

    public $spreadsheet;

    /** Peta koordinat sel => drawing, dibangun sekali sebelum import. */
    public array $drawingsByCoordinate = [];

    /** Mode import: 'upsert' (perbarui/data baru) atau 'skip' (lewati duplikat). */
    public string $importMode = 'upsert';

    /** Jumlah baris yang dilewati pada mode skip. */
    private int $skippedCount = 0;

    /** Produk yang dibuat oleh baris sebelumnya pada workbook yang sama. */
    private array $createdProductCodes = [];

    /** SKU yang dibuat oleh baris sebelumnya (mis. baris resep berulang). */
    private array $createdVariantSkus = [];

    public function model(): string
    {
        return ProductModel::class;
    }

    public function uniqueKey(): string
    {
        return 'kode_produk';
    }

    public function columns(): array
    {
        return ['gambar' => ImageColumn::make('gambar')];
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'id';
    }

    public function sheets(): array
    {
        return [
            'template_produk' => new ProductRowSheet($this),
            'template_resep_hpp' => new ProductMaterialSheet($this),
            // Tetap dukung workbook lama yang memakai nama sheet sebelumnya.
            'template_bahan_baku' => new ProductMaterialSheet($this),
            'produk' => new ProductRowSheet($this),
            'bahan_baku' => new ProductMaterialSheet($this),
        ];
    }

    public function onUnknownSheet(string|int $sheetName): void
    {
        // Abaikan sheet contoh import / penjelasan kolom.
    }

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => function (BeforeImport $event): void {
                $import = $event->getConcernable();
                if ($import instanceof self) {
                    $import->spreadsheet = $event->getReader()->getDelegate();
                    $import->assertKnownSheetExists();
                    $import->indexDrawings();
                }
            },
        ];
    }

    public function rules(): array
    {
        return [
            'kode_produk' => 'required|string|max:100',
            'nama_produk' => 'required|string|max:255',
            // Format ringkas: satu kolom "kategori" (nama daun). Format lama
            // 3 kolom tetap didukung, jadi semua kategori dibuat nullable di
            // validasi bawaan dan diwajibkan manual di persistProductRow.
            'kategori' => 'nullable|string|max:255',
            'kategori_level_1' => 'nullable|string|max:255',
            'kategori_level_2' => 'nullable|string|max:255',
            'kategori_level_3' => 'nullable|string|max:255',
            'kode_sku_varian' => 'nullable|string|max:100',
            'nama_varian' => 'nullable|string|max:255',
            'atribut_varian' => 'nullable|string',
            'atribut_produk' => 'nullable|string',
            'harga' => 'nullable|numeric|min:0',
            'harga_normal' => 'nullable|numeric|min:0',
            'harga_promo' => 'nullable|numeric|min:0',
            'brand' => 'nullable|string|max:100',
            'unit' => 'nullable|string|max:30',
            'deskripsi' => 'nullable|string',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
            'stok_tersedia' => 'nullable|integer|min:0',
            'stok_po' => 'nullable|integer|min:0',
            'stok_minimum' => 'nullable|integer|min:0',
            'maks_pesanan' => 'nullable|integer|min:1',
            'biaya_tenaga_kerja' => 'nullable|numeric|min:0',
            'biaya_overhead' => 'nullable|numeric|min:0',
            'biaya_lain' => 'nullable|numeric|min:0',
            'hasil_jadi' => 'nullable|numeric|gt:0',
            'margin_persen' => 'nullable|numeric|min:0',
            'terapkan_harga_saran' => 'nullable|in:ya,tidak,true,false,1,0',
            'hapus_hpp' => 'nullable|in:ya,tidak,true,false,1,0',
            'kode_bahan_hpp' => 'nullable|string',
            'qty_hpp' => 'nullable|string',
        ];
    }

    /** Cache resolusi kategori per nama agar tidak query berulang. */
    private array $categoryCache = [];

    /**
     * Resolusi kategori dari baris import. Mendukung format ringkas (satu kolom
     * "kategori" berisi nama daun) maupun format lama (kategori_level_1..3).
     */
    private function resolveCategory(array $data, CategoryTreeService $service): ?CategoryModel
    {
        $single = trim((string) ($data['kategori'] ?? ''));

        if ($single !== '') {
            $key = $service->normalize($single);
            if (array_key_exists($key, $this->categoryCache)) {
                return $this->categoryCache[$key];
            }

            return $this->categoryCache[$key] = $service->findByName($single);
        }

        $levels = $service->levelsFromRow($data);
        if ($levels[0] === '') {
            return null;
        }

        return $service->findPath($levels);
    }

    public function customValidation(array $row): array
    {
        return [];
    }

    /**
     * Kalau file tidak punya sheet yang dikenali, semua baris akan diabaikan tanpa pesan
     * apa pun. Beri error supaya user tahu file-nya salah, bukan "import sukses 0 baris".
     */
    public function assertKnownSheetExists(): void
    {
        if (! $this->spreadsheet instanceof Spreadsheet) {
            return;
        }

        $titles = [];
        foreach ($this->spreadsheet->getAllSheets() as $sheet) {
            $titles[] = $sheet->getTitle();
        }

        if (array_intersect($titles, array_keys($this->sheets())) !== []) {
            return;
        }

        $this->recordError(1, 'Sheet "template_produk" tidak ditemukan. Unduh template produk lalu isi sheet tersebut, jangan mengganti nama sheet.');
    }

    public function importProductRows(Collection $rows): void
    {
        $groups = [];
        $recipeRows = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $data = $this->normalizeRow($row->toArray());

            if ($this->isEmptyRow($data)) {
                continue;
            }

            $code = trim((string) ($data['kode_produk'] ?? ''));
            if ($code === '') {
                $this->recordError($rowNumber, 'kode_produk wajib diisi.', $data);

                continue;
            }

            $groups[Str::lower($code)][] = ['row' => $rowNumber, 'data' => $data];

        }

        foreach ($groups as $items) {
            $groupRecipeRows = [];
            $groupCostingRows = [];
            try {
                DB::transaction(function () use ($items, &$groupRecipeRows, &$groupCostingRows): void {
                    foreach ($items as $item) {
                        try {
                            $persisted = DB::transaction(fn (): ?array => $this->persistProductRow($item['data'], $item['row']));
                            if (! $persisted) {
                                continue;
                            }

                            $materialCodes = $this->splitRecipeValues($item['data']['kode_bahan'] ?? '');
                            $quantities = $this->splitRecipeValues($item['data']['qty_pakai'] ?? '');
                            $hasRecipeValues = $materialCodes !== [] || $quantities !== [];
                            if ($hasRecipeValues && (count($materialCodes) !== count($quantities)
                                || in_array('', $materialCodes, true)
                                || in_array('', $quantities, true))) {
                                $this->recordError($item['row'], 'Setiap kode_bahan harus memiliki qty_pakai yang berpasangan dan dipisahkan dengan titik koma (;).', $item['data']);

                                continue;
                            }

                            $variantMaterials = [];
                            foreach ($materialCodes as $materialIndex => $materialCode) {
                                $quantity = $quantities[$materialIndex];
                                $variantMaterials[] = ['kode_bahan' => $materialCode, 'qty_pakai' => $quantity];
                                $groupRecipeRows[] = [
                                    'kode_sku_varian' => $persisted['sku'],
                                    'kode_bahan' => $materialCode,
                                    'qty_pakai' => $quantity,
                                    '__source_row' => $item['row'],
                                ];
                            }

                            $hppCodes = $this->splitRecipeValues($item['data']['kode_bahan_hpp'] ?? '');
                            $hppQuantities = $this->splitRecipeValues($item['data']['qty_hpp'] ?? '');
                            $hasHppValues = $hppCodes !== [] || $hppQuantities !== [];
                            if ($hasHppValues && (count($hppCodes) !== count($hppQuantities)
                                || in_array('', $hppCodes, true)
                                || in_array('', $hppQuantities, true))) {
                                $this->recordError($item['row'], 'Setiap kode_bahan_hpp harus memiliki qty_hpp yang berpasangan dan dipisahkan dengan titik koma (;).', $item['data']);

                                continue;
                            }

                            $costingMaterials = [];
                            foreach ($hppCodes as $materialIndex => $materialCode) {
                                $costingMaterials[] = [
                                    'kode_bahan' => $materialCode,
                                    'qty_pakai' => $hppQuantities[$materialIndex],
                                ];
                            }
                            if (! $hasHppValues) {
                                $costingMaterials = $variantMaterials;
                            }

                            if ($costingMaterials !== [] || $this->hasCostingInput($item['data'])) {
                                $groupCostingRows[] = [
                                    'row' => $item['row'],
                                    'product_id' => $persisted['product_id'],
                                    'materials' => $costingMaterials,
                                    'explicit_hpp_materials' => $hasHppValues,
                                    'data' => $item['data'],
                                ];
                            }
                        } catch (Throwable $exception) {
                            $this->recordError($item['row'], $this->friendlyError($exception), $item['data']);
                        }
                    }
                });

                $recipeRows = [...$recipeRows, ...$groupRecipeRows];
                $this->syncProductCosting($groupCostingRows);
            } catch (Throwable $exception) {
                foreach ($items as $item) {
                    $this->recordError($item['row'], $this->friendlyError($exception), $item['data']);
                }
            }
        }

        if ($recipeRows !== []) {
            $this->importMaterialRows(collect($recipeRows));
        }
    }

    public function importMaterialRows(Collection $rows): void
    {
        $grouped = [];

        foreach ($rows as $index => $row) {
            $rowData = $row instanceof Collection ? $row->toArray() : (is_array($row) ? $row : $row->toArray());
            $data = $this->normalizeRow($rowData);
            $rowNumber = (int) ($data['__source_row'] ?? ($index + 2));

            if (trim((string) ($data['kode_sku_varian'] ?? '')) === ''
                && trim((string) ($data['kode_bahan'] ?? '')) === ''
                && trim((string) ($data['qty_pakai'] ?? '')) === '') {
                continue;
            }

            $sku = trim((string) ($data['kode_sku_varian'] ?? ''));
            $materialCode = trim((string) ($data['kode_bahan'] ?? ''));
            $quantity = (float) ($data['qty_pakai'] ?? 0);

            if ($sku === '') {
                $this->recordError($rowNumber, 'kode_sku_varian wajib diisi.', $data);

                continue;
            }

            $variant = ProductVariantModel::query()
                ->whereRaw('LOWER(TRIM(sku)) = ?', [Str::lower($sku)])
                ->first();

            if (! $variant) {
                $this->recordError($rowNumber, "Kode SKU varian {$sku} tidak ditemukan.", $data);

                continue;
            }

            if ($materialCode === '') {
                $this->recordError($rowNumber, 'kode_bahan wajib diisi.', $data);

                continue;
            }

            $material = RawMaterialModel::query()
                ->whereRaw('LOWER(TRIM(code)) = ?', [Str::lower($materialCode)])
                ->first();

            if (! $material || ! $material->is_active) {
                $this->recordError($rowNumber, "Kode bahan {$materialCode} tidak ditemukan atau tidak aktif.", $data);

                continue;
            }

            if ($quantity <= 0) {
                $this->recordError($rowNumber, 'qty_pakai harus lebih besar dari 0.', $data);

                continue;
            }

            $key = (int) $variant->id.':'.(int) $material->id;
            $alreadyGrouped = collect($grouped[(int) $variant->id] ?? [])->contains(
                fn (array $item): bool => $item['raw_material_id'] === (int) $material->id
            );

            if ($alreadyGrouped) {
                $this->recordError($rowNumber, "Bahan {$materialCode} duplikat untuk SKU {$sku}.", $data);

                continue;
            }

            $grouped[(int) $variant->id][] = [
                'row' => $rowNumber,
                'raw_material_id' => (int) $material->id,
                'quantity' => $quantity,
                'unit_cost' => max(0, (float) $material->average_cost),
                'data' => $data,
            ];
        }

        foreach ($grouped as $variantId => $materials) {
            try {
                DB::transaction(function () use ($variantId, $materials): void {
                    ProductVariantMaterialModel::query()->where('variant_id', $variantId)->delete();

                    $hpp = 0.0;
                    foreach ($materials as $material) {
                        $totalCost = $material['quantity'] * $material['unit_cost'];
                        $hpp += $totalCost;

                        ProductVariantMaterialModel::query()->create([
                            'variant_id' => $variantId,
                            'raw_material_id' => $material['raw_material_id'],
                            'quantity' => $material['quantity'],
                            'unit_cost' => $material['unit_cost'],
                            'total_cost' => $totalCost,
                        ]);
                    }

                    ProductVariantModel::query()->whereKey($variantId)->update([
                        'hpp' => $hpp,
                        'updated_at' => now(),
                    ]);
                });

                $this->importedCount += count($materials);
            } catch (Throwable $exception) {
                foreach ($materials as $material) {
                    $this->recordError($material['row'], $this->friendlyError($exception), $material['data']);
                }
            }
        }
    }

    private function persistProductRow(array $data, int $rowNumber): ?array
    {
        $code = trim((string) ($data['kode_produk'] ?? ''));
        $name = trim((string) ($data['nama_produk'] ?? ''));
        $sku = trim((string) ($data['kode_sku_varian'] ?? ''));
        $productAttributes = $this->parseAttributes($data['atribut_produk'] ?? '');
        $attributes = $this->parseAttributes($data['atribut_varian'] ?? '');

        if ($code === '') {
            throw new \InvalidArgumentException('kode_produk wajib diisi.');
        }
        if ($name === '') {
            throw new \InvalidArgumentException('nama_produk wajib diisi.');
        }
        if ($this->importMode === 'update' && $sku === '') {
            throw new \InvalidArgumentException('kode_sku_varian wajib diisi pada mode Update.');
        }
        foreach (['harga', 'harga_normal', 'harga_promo'] as $column) {
            if ($this->hasValue($data[$column] ?? null)
                && (! is_numeric($data[$column]) || (float) $data[$column] < 0)) {
                throw new \InvalidArgumentException("{$column} harus berupa angka nol atau lebih.");
            }
        }
        foreach (['biaya_tenaga_kerja', 'biaya_overhead', 'biaya_lain', 'margin_persen'] as $column) {
            if ($this->hasValue($data[$column] ?? null)
                && (! is_numeric($data[$column]) || (float) $data[$column] < 0)) {
                throw new \InvalidArgumentException("{$column} harus berupa angka nol atau lebih.");
            }
        }
        if ($this->hasValue($data['hasil_jadi'] ?? null)
            && (! is_numeric($data['hasil_jadi']) || (float) $data['hasil_jadi'] <= 0)) {
            throw new \InvalidArgumentException('hasil_jadi harus berupa angka lebih besar dari 0.');
        }
        foreach (['stok_tersedia', 'stok_po', 'stok_minimum', 'maks_pesanan'] as $column) {
            if (! $this->hasValue($data[$column] ?? null)) {
                continue;
            }

            $minimum = $column === 'maks_pesanan' ? 1 : 0;
            if (! is_numeric($data[$column])
                || (float) $data[$column] < $minimum
                || floor((float) $data[$column]) !== (float) $data[$column]) {
                throw new \InvalidArgumentException("{$column} harus berupa bilangan bulat minimal {$minimum}.");
            }
        }
        foreach (['aktif', 'terapkan_harga_saran', 'hapus_hpp'] as $booleanColumn) {
            if ($this->hasValue($data[$booleanColumn] ?? null)
                && ! in_array(strtolower((string) $data[$booleanColumn]), ['ya', 'tidak', 'true', 'false', '1', '0'], true)) {
                throw new \InvalidArgumentException("{$booleanColumn} hanya boleh berisi ya/tidak, true/false, atau 1/0.");
            }
        }
        foreach ([
            'kode_produk' => 100,
            'nama_produk' => 255,
            'kode_sku_varian' => 100,
            'nama_varian' => 255,
            'brand' => 100,
            'unit' => 30,
        ] as $column => $maxLength) {
            if ($this->hasValue($data[$column] ?? null)
                && mb_strlen((string) $data[$column]) > $maxLength) {
                throw new \InvalidArgumentException("{$column} maksimal {$maxLength} karakter.");
            }
        }

        $service = app(CategoryTreeService::class);

        $category = $this->resolveCategory($data, $service);
        if (! $category) {
            $label = trim((string) ($data['kategori'] ?? ''));
            if ($label === '') {
                $levels = $service->levelsFromRow($data);
                $label = implode(' > ', array_filter($levels));
            }

            throw new \InvalidArgumentException("Kategori '{$label}' tidak ditemukan di database.");
        }

        // Cocokkan berdasarkan kode produk (kunci utama, lebih aman).
        $product = ProductModel::query()
            ->whereRaw('LOWER(TRIM(code)) = ?', [Str::lower($code)])
            ->first();
        $codeKey = Str::lower($code);
        $createdInThisImport = isset($this->createdProductCodes[$codeKey]);

        // Produk lain yang sudah memakai nama yang sama (kolom name unik).
        $nameOwner = ProductModel::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower($name)])
            ->when($product, fn ($query) => $query->where('id', '!=', $product->id))
            ->first();

        if ($this->importMode === 'skip') {
            if ($product || $nameOwner) {
                $this->skippedCount++;

                return null;
            }
        } elseif ($this->importMode === 'create') {
            if (($product && ! $createdInThisImport) || $nameOwner) {
                throw new \InvalidArgumentException("Produk '{$code}' atau nama '{$name}' sudah terdaftar.");
            }
        } elseif ($this->importMode === 'update') {
            if (! $product) {
                throw new \InvalidArgumentException("Produk dengan kode '{$code}' tidak ditemukan untuk diperbarui.");
            }
        } else {
            // Mode upsert: rekonsiliasi agar tidak melempar error duplikat.
            if (! $product && $nameOwner) {
                // Kode belum ada tetapi nama sudah dipakai → perbarui produk itu.
                $product = $nameOwner;
            } elseif ($product && $nameOwner) {
                // Kode cocok ke produk A, tetapi nama dipakai produk B → konflik.
                throw new \InvalidArgumentException("Nama produk '{$name}' sudah dipakai produk lain dengan kode berbeda. Gunakan kode yang sesuai atau ubah nama.");
            }
        }

        $payload = [
            'code' => $code,
            'name' => $name,
            'primary_category_id' => $category->id,
            'updated_by' => auth()->id(),
        ];

        foreach (['brand' => 'brand', 'description' => 'deskripsi', 'unit' => 'unit'] as $field => $column) {
            if ($this->hasValue($data[$column] ?? null) || ! $product) {
                $payload[$field] = $this->nullableString($data[$column] ?? null);
            }
        }
        if ($this->hasValue($data['aktif'] ?? null) || ! $product) {
            $payload['is_active'] = $this->parseBoolean($data['aktif'] ?? true);
        }

        if ($product) {
            $payload['slug'] = $this->uniqueSlug($name, (int) $product->id);
            $product->forceFill($payload)->save();
        } else {
            $payload['slug'] = $this->uniqueSlug($name);
            $payload['created_by'] = auth()->id();
            $product = ProductModel::query()->create($payload);
        }

        if ($productAttributes !== []) {
            $this->syncProductAttributes($product, $productAttributes);
        }

        $this->syncProductCategories($product, $category);

        if ($sku === '') {
            $sku = $this->generateSku($product, $data);
        }

        $skuKey = Str::lower($sku);
        $variantCreatedInThisImport = isset($this->createdVariantSkus[$skuKey]);
        $variant = ProductVariantModel::query()
            ->whereRaw('LOWER(TRIM(sku)) = ?', [Str::lower($sku)])
            ->first();

        if ($variant && (int) $variant->product_id !== (int) $product->id) {
            throw new \InvalidArgumentException("SKU varian '{$sku}' sudah dipakai produk lain.");
        }
        if ($this->importMode === 'create' && $variant && ! $variantCreatedInThisImport) {
            throw new \InvalidArgumentException("SKU varian '{$sku}' sudah terdaftar.");
        }
        if ($this->importMode === 'update' && ! $variant) {
            throw new \InvalidArgumentException("SKU varian '{$sku}' tidak ditemukan untuk diperbarui.");
        }

        $variantName = trim((string) ($data['nama_varian'] ?? ''));
        if ($variantName === '') {
            $variantName = $variant?->name ?? $this->deriveVariantName($name, $attributes);
        }
        $variantName = $this->uniqueVariantName((int) $product->id, $variantName, $sku, $variant?->id);

        $isFirstVariant = ! ProductVariantModel::query()->where('product_id', $product->id)->exists();

        $variantPayload = [
            'product_id' => $product->id,
            'sku' => $sku,
            'name' => $variantName,
            'is_default' => $variant ? (bool) $variant->is_default : $isFirstVariant,
        ];

        foreach ([
            'price' => 'harga',
            'price_original' => 'harga_normal',
            'price_sale' => 'harga_promo',
            'po_stock' => 'stok_po',
            'min_stock' => 'stok_minimum',
            'max_order_qty' => 'maks_pesanan',
        ] as $field => $column) {
            if ($this->hasValue($data[$column] ?? null) || ! $variant) {
                $default = match ($field) {
                    'price' => 0,
                    'price_original', 'price_sale' => null,
                    'max_order_qty' => 999999,
                    default => 0,
                };
                $variantPayload[$field] = $this->hasValue($data[$column] ?? null)
                    ? (float) $data[$column]
                    : $default;
            }
        }

        if ($variant) {
            $variant->forceFill($variantPayload)->save();
        } else {
            $variant = ProductVariantModel::query()->create($variantPayload);
        }

        if ($attributes !== []) {
            $this->syncVariantAttributes($variant, $attributes);
        }
        $this->applyStock($variant, $data, $rowNumber);
        if ($this->extractImages) {
            $this->applyImage($rowNumber, $product);
        }
        if ($variantCreatedInThisImport || $variant->wasRecentlyCreated) {
            $this->createdVariantSkus[$skuKey] = true;
        }
        if ($createdInThisImport || $product->wasRecentlyCreated) {
            $this->createdProductCodes[$codeKey] = true;
        }

        $this->importedCount++;

        return [
            'product_id' => (int) $product->id,
            'sku' => $sku,
        ];
    }

    private function recordError(int $rowNumber, string $message, array $data = []): void
    {
        $this->failedCount++;
        $this->errors[] = [
            'row' => $rowNumber,
            'data' => $data,
            'error' => "Baris {$rowNumber}: {$message}",
        ];
        Log::warning("Product import row {$rowNumber}: {$message}");
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /**
     * Terjemahkan exception (terutama error database) menjadi teks awam yang
     * mudah dipahami pengguna, bukan dump SQL mentah.
     */
    private function friendlyError(Throwable $exception): string
    {
        $message = $exception->getMessage();

        if ($exception instanceof QueryException) {
            $code = (int) ($exception->errorInfo[1] ?? 0);

            if ($code === 1062) {
                if (preg_match("/Duplicate entry '([^']*)' for key '([^']+)'/", $message, $matches)) {
                    $value = $matches[1];
                    $key = $matches[2];
                    $column = preg_replace('/^.*\./', '', $key);
                    $column = preg_replace('/^(products|product_variants|product_materials)_/', '', $column);

                    return "Data duplikat: '{$value}' sudah dipakai pada kolom {$column}. Gunakan nilai berbeda atau perbarui data yang sudah ada.";
                }

                return "Data duplikat: nilai yang sama sudah ada. Perbarui data yang sudah ada atau gunakan nilai berbeda.";
            }

            if ($code === 1452) {
                return "Data rujukan tidak ditemukan. Pastikan kategori atau bahan terkait sudah ada di database.";
            }

            return "Gagal menyimpan ke database. Periksa kembali isian pada baris ini.";
        }

        // Sembunyikan detail teknis SQL bila bocor lewat exception non-standar.
        if (stripos($message, 'SQLSTATE') !== false || stripos($message, 'insert into') !== false) {
            return "Gagal menyimpan data. Periksa kembali isian pada baris ini.";
        }

        return $message;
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

    private function splitRecipeValues(mixed $value): array
    {
        $value = trim((string) $value);

        return $value === '' ? [] : array_map('trim', explode(';', $value));
    }

    private function isEmptyRow(array $data): bool
    {
        foreach ($data as $value) {
            if (is_string($value) && trim($value) !== '') {
                return false;
            }
            if (is_numeric($value)) {
                return false;
            }
        }

        return true;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function hasValue(mixed $value): bool
    {
        return $value !== null && (! is_string($value) || trim($value) !== '');
    }

    private function syncProductAttributes(ProductModel $product, array $attributes): void
    {
        ProductAttributeValueModel::query()->where('product_id', $product->id)->delete();

        foreach ($attributes as $attributeData) {
            $attribute = $this->resolveAttribute($attributeData['name']);
            ProductAttributeValueModel::query()->create([
                'product_id' => $product->id,
                'attribute_id' => $attribute->id,
                'value' => $attributeData['value'],
            ]);
        }
    }

    private function hasCostingInput(array $data): bool
    {
        foreach ([
            'kode_bahan_hpp',
            'qty_hpp',
            'biaya_tenaga_kerja',
            'biaya_overhead',
            'biaya_lain',
            'hasil_jadi',
            'margin_persen',
        ] as $column) {
            if ($this->hasValue($data[$column] ?? null)) {
                return true;
            }
        }

        return ($this->hasValue($data['terapkan_harga_saran'] ?? null)
                && $this->parseBoolean($data['terapkan_harga_saran']))
            || ($this->hasValue($data['hapus_hpp'] ?? null)
                && $this->parseBoolean($data['hapus_hpp']));
    }

    /**
     * Simpan resep tingkat produk dan HPP melalui service yang sama dengan form
     * manual. Bahan yang sama pada beberapa baris SKU digabung selama jumlahnya
     * konsisten, karena tab HPP manual menyimpan satu resep per produk.
     */
    private function syncProductCosting(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        try {
            $productId = (int) $rows[0]['product_id'];
            $existingCosting = ProductCostingModel::query()->where('product_id', $productId)->first();
            $reset = collect($rows)->contains(fn (array $row): bool => $this->parseBoolean($row['data']['hapus_hpp'] ?? false));

            if ($reset) {
                app(ProductCostingService::class)->save($productId, [
                    'materials' => [],
                    'labor_cost' => 0,
                    'overhead_cost' => 0,
                    'other_cost' => 0,
                    'yield_quantity' => 1,
                    'margin_percent' => 30,
                    'selling_price' => null,
                    'apply_to_variants' => false,
                ]);

                return;
            }

            $hasExplicitHppMaterials = collect($rows)->contains(
                fn (array $row): bool => $row['explicit_hpp_materials']
            );
            $recipeRows = $hasExplicitHppMaterials
                ? array_filter($rows, fn (array $row): bool => $row['explicit_hpp_materials'])
                : $rows;
            $recipeProvided = collect($recipeRows)->contains(fn (array $row): bool => $row['materials'] !== []);
            $materials = [];
            if ($recipeProvided) {
                $materialsById = [];
                foreach ($recipeRows as $row) {
                    foreach ($row['materials'] as $recipeMaterial) {
                        $material = RawMaterialModel::query()
                            ->whereRaw('LOWER(TRIM(code)) = ?', [Str::lower($recipeMaterial['kode_bahan'])])
                            ->first();

                        if (! $material || ! $material->is_active) {
                            throw new \InvalidArgumentException("Bahan baku {$recipeMaterial['kode_bahan']} tidak ditemukan atau tidak aktif.");
                        }

                        $materialId = (int) $material->id;
                        $quantity = (float) $recipeMaterial['qty_pakai'];
                        if ($quantity <= 0) {
                            throw new \InvalidArgumentException("qty_pakai bahan {$recipeMaterial['kode_bahan']} harus lebih besar dari 0.");
                        }
                        if (isset($materialsById[$materialId])
                            && abs($materialsById[$materialId]['quantity'] - $quantity) > 0.0001) {
                            throw new \InvalidArgumentException("Jumlah bahan {$recipeMaterial['kode_bahan']} harus sama di semua varian. Tab HPP menyimpan satu resep per produk.");
                        }

                        $materialsById[$materialId] = [
                            'raw_material_id' => $materialId,
                            'quantity' => $quantity,
                        ];
                    }
                }
                $materials = array_values($materialsById);
            } elseif ($existingCosting) {
                $materials = DB::table('product_materials')
                    ->where('product_id', $productId)
                    ->get(['raw_material_id', 'quantity'])
                    ->map(fn (object $row): array => [
                        'raw_material_id' => (int) $row->raw_material_id,
                        'quantity' => (float) $row->quantity,
                    ])
                    ->all();
            }

            $costColumns = [
                'biaya_tenaga_kerja' => 'labor_cost',
                'biaya_overhead' => 'overhead_cost',
                'biaya_lain' => 'other_cost',
                'hasil_jadi' => 'yield_quantity',
                'margin_persen' => 'margin_percent',
            ];
            $costing = [
                'labor_cost' => (float) ($existingCosting?->labor_cost ?? 0),
                'overhead_cost' => (float) ($existingCosting?->overhead_cost ?? 0),
                'other_cost' => (float) ($existingCosting?->other_cost ?? 0),
                'yield_quantity' => (float) ($existingCosting?->yield_quantity ?? 1),
                'margin_percent' => (float) ($existingCosting?->margin_percent ?? 30),
            ];

            foreach ($costColumns as $column => $field) {
                $provided = collect($rows)
                    ->map(fn (array $row): mixed => $row['data'][$column] ?? null)
                    ->filter(fn (mixed $value): bool => $this->hasValue($value))
                    ->map(fn (mixed $value): float => (float) $value)
                    ->values();

                if ($provided->isEmpty()) {
                    continue;
                }
                if ($provided->contains(fn (float $value): bool => abs($value - $provided->first()) > 0.0001)) {
                    throw new \InvalidArgumentException("Nilai {$column} harus sama di semua baris produk.");
                }
                $costing[$field] = $provided->first();
            }

            $applyValues = collect($rows)
                ->map(fn (array $row): mixed => $row['data']['terapkan_harga_saran'] ?? null)
                ->filter(fn (mixed $value): bool => $this->hasValue($value))
                ->map(fn (mixed $value): bool => $this->parseBoolean($value))
                ->unique()
                ->values();
            if ($applyValues->count() > 1) {
                throw new \InvalidArgumentException('terapkan_harga_saran harus sama di semua baris produk.');
            }
            $applyToVariants = (bool) ($applyValues->first() ?? false);

            $hasCostingContent = $materials !== []
                || $costing['labor_cost'] > 0
                || $costing['overhead_cost'] > 0
                || $costing['other_cost'] > 0
                || $applyToVariants;
            if (! $existingCosting && ! $hasCostingContent) {
                return;
            }

            app(ProductCostingService::class)->save($productId, [
                'materials' => $materials,
                ...$costing,
                'selling_price' => null,
                'apply_to_variants' => $applyToVariants,
            ]);
        } catch (Throwable $exception) {
            foreach ($rows as $row) {
                $this->recordError($row['row'], $this->friendlyError($exception), $row['data']);
            }
        }
    }

    private function applyStock(ProductVariantModel $variant, array $data, int $rowNumber): void
    {
        if (! $this->hasValue($data['stok_tersedia'] ?? null)) {
            return;
        }

        $stockValue = $data['stok_tersedia'];
        if (! is_numeric($stockValue) || (float) $stockValue < 0 || floor((float) $stockValue) !== (float) $stockValue) {
            throw new \InvalidArgumentException('stok_tersedia harus berupa bilangan bulat nol atau lebih.');
        }

        $previousStock = (int) $variant->stock;
        $nextStock = (int) $stockValue;
        if ($previousStock === $nextStock) {
            return;
        }

        $variant->forceFill(['stock' => $nextStock])->save();
        $now = now();
        $isOpeningStock = $variant->wasRecentlyCreated;
        DB::table('stock_movements')->insert([
            'product_id' => $variant->product_id,
            'variant_id' => $variant->id,
            'type' => $isOpeningStock ? 'inbound' : 'adjustment',
            'quantity_delta' => $nextStock - $previousStock,
            'balance_after' => $nextStock,
            'stock_dimension' => 'available',
            'reference_type' => $isOpeningStock ? 'opening' : 'excel_import',
            'reference_id' => null,
            'notes' => $isOpeningStock
                ? "Stok awal produk dari import Excel (baris {$rowNumber})."
                : "Penyesuaian stok dari import produk Excel (baris {$rowNumber}).",
            'occurred_at' => $now,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['ya', 'true', '1', 'yes'], true);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'produk';
        $slug = $base;
        $suffix = 2;

        while (ProductModel::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function uniqueVariantName(int $productId, string $name, string $sku, ?int $ignoreId = null): string
    {
        $base = $name === '' ? $sku : $name;
        $candidate = $base;
        $suffix = 2;

        while (ProductVariantModel::query()
            ->where('product_id', $productId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower($candidate)])
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $candidate = $base.' - '.$sku.($suffix > 2 ? '-'.$suffix : '');
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @return array<int, array{name: string, value: string}>
     */
    private function parseAttributes(mixed $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }

        $result = [];

        foreach (preg_split('/\s*,\s*/', $raw) ?: [] as $segment) {
            if (! str_contains($segment, ':')) {
                throw new \InvalidArgumentException("Format atribut '{$segment}' tidak valid. Gunakan nama:nilai.");
            }

            [$attribute, $value] = explode(':', $segment, 2);
            $attribute = strtolower(trim($attribute));
            $value = trim($value);

            if ($attribute === '' || $value === '') {
                throw new \InvalidArgumentException("Format atribut '{$segment}' tidak valid. Nama dan nilai wajib diisi.");
            }
            if (mb_strlen($attribute) > 255 || mb_strlen($value) > 255) {
                throw new \InvalidArgumentException('Nama dan nilai atribut maksimal 255 karakter.');
            }
            if (collect($result)->contains(fn (array $item): bool => $item['name'] === $attribute)) {
                throw new \InvalidArgumentException("Atribut '{$attribute}' hanya boleh dicantumkan satu kali per kolom.");
            }

            $result[] = ['name' => $attribute, 'value' => $value];
        }

        return $result;
    }

    private function deriveVariantName(string $productName, array $attributes): string
    {
        $values = array_map(fn (array $attribute): string => $attribute['value'], $attributes);

        return $values === [] ? $productName : $productName.' - '.implode(' - ', $values);
    }

    private function syncVariantAttributes(ProductVariantModel $variant, array $attributes): void
    {
        ProductVariantValueModel::query()->where('variant_id', $variant->id)->delete();

        foreach ($attributes as $attributeData) {
            $attribute = $this->resolveAttribute($attributeData['name']);

            ProductVariantValueModel::query()->create([
                'variant_id' => $variant->id,
                'attribute_id' => $attribute->id,
                'value' => $attributeData['value'],
            ]);
        }
    }

    private function resolveAttribute(string $name): ProductAttributeModel
    {
        $attribute = ProductAttributeModel::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower($name)])
            ->first();

        if ($attribute) {
            return $attribute;
        }

        $slug = Str::slug($name) ?: 'atribut';
        $candidate = $slug;
        $suffix = 2;

        while (ProductAttributeModel::query()->where('slug', $candidate)->exists()) {
            $candidate = $slug.'-'.$suffix;
            $suffix++;
        }

        return ProductAttributeModel::query()->create([
            'name' => $name,
            'slug' => $candidate,
            'type' => 'text',
        ]);
    }

    private function syncProductCategories(ProductModel $product, CategoryModel $category): void
    {
        $ids = [];
        $current = $category;

        while ($current) {
            array_unshift($ids, (int) $current->id);
            $current = $current->parent;
        }

        DB::table('product_categories')->where('product_id', $product->id)->delete();

        foreach (array_unique($ids) as $categoryId) {
            DB::table('product_categories')->insert([
                'product_id' => $product->id,
                'category_id' => $categoryId,
                'is_primary' => $categoryId === (int) $category->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function generateSku(ProductModel $product, array $data): string
    {
        $context = [
            'name' => (string) $product->name,
            'brand' => (string) ($product->brand ?? ''),
            'category' => 'CAT'.$product->primary_category_id,
            'attr' => str_replace(', ', '-', (string) ($data['atribut_varian'] ?? '')),
            'type' => 'SKU',
            'seq' => (int) DB::table('product_variants')->count() + 1,
        ];

        return app(CodePatternService::class)->unique(
            'sku',
            $context,
            fn (string $sku): bool => DB::table('product_variants')->whereRaw('LOWER(TRIM(sku)) = ?', [Str::lower($sku)])->exists()
        );
    }

    private function applyImage(int $rowNumber, ProductModel $product): void
    {
        // $rowNumber adalah nomor baris Excel sebenarnya (index + 2, karena baris
        // 1 adalah heading). Jangan tambah 1 lagi — dulu gambar dicari satu baris
        // lebih bawah sehingga gambar di sel tidak pernah cocok/tidak terimport.
        $coordinate = $this->getColumnLetter($this->imageColumnIndex).$rowNumber;
        $drawing = $this->drawingsByCoordinate[$coordinate] ?? null;

        if (! $drawing) {
            return;
        }

        $path = $this->saveDrawing($drawing, $rowNumber);
        if (! $path) {
            throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak dapat disimpan.");
        }

        $image = ProductImageModel::query()->firstOrCreate(
            ['product_id' => $product->id, 'url' => $path],
            [
                'alt_text' => $product->name,
                'is_primary' => ! $product->thumbnail,
                'sort_order' => (int) ProductImageModel::query()->where('product_id', $product->id)->max('sort_order') + 1,
            ]
        );

        if (! $product->thumbnail || $image->is_primary) {
            ProductImageModel::query()
                ->where('product_id', $product->id)
                ->where('id', '!=', $image->id)
                ->update(['is_primary' => false]);
            $image->forceFill(['is_primary' => true])->save();
            $product->forceFill(['thumbnail' => $path])->save();
        }
    }

    /**
     * Bangun peta koordinat sel => drawing sekali saja. Sebelumnya setiap baris
     * menelusuri ulang seluruh koleksi gambar (O(baris × gambar)) sehingga impor
     * dengan banyak gambar sangat lambat.
     */
    public function indexDrawings(): void
    {
        if (! $this->spreadsheet) {
            return;
        }

        $sheet = $this->spreadsheet->getSheetByName('template_produk')
            ?? $this->spreadsheet->getSheetByName('produk')
            ?? $this->spreadsheet->getSheet(0);

        $map = [];
        foreach ($sheet->getDrawingCollection() as $drawing) {
            $map[$drawing->getCoordinates()] = $drawing;
        }

        $this->drawingsByCoordinate = $map;
    }

    private function saveDrawing($drawing, int $rowNumber): ?string
    {
        try {
            $contents = null;

            if ($drawing instanceof MemoryDrawing) {
                $resource = $drawing->getImageResource();
                if ($resource && function_exists('imagepng')) {
                    ob_start();
                    imagepng($resource);
                    $contents = ob_get_clean();
                }
            } else {
                $sourcePath = $drawing->getPath();
                if ($sourcePath) {
                    $contents = file_get_contents($sourcePath);
                }
            }

            if (! is_string($contents) || $contents === '') {
                throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak dapat dibaca.");
            }

            $imageInfo = getimagesizefromstring($contents);
            $extension = match ($imageInfo[2] ?? null) {
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_GIF => 'gif',
                IMAGETYPE_BMP => 'bmp',
                IMAGETYPE_WEBP => 'webp',
                default => throw new \RuntimeException("Format gambar pada baris {$rowNumber} tidak didukung."),
            };
            $filename = hash('sha256', $contents).'.'.$extension;
            $path = $this->imageStoragePath.'/'.$filename;
            if (! Storage::disk('public')->put($path, $contents)) {
                throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak dapat ditulis ke penyimpanan.");
            }

            return $path;
        } catch (Throwable $exception) {
            Log::warning("Failed to save product image for row {$rowNumber}: ".$exception->getMessage());
            throw $exception;
        }
    }

    private function getColumnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }
}
