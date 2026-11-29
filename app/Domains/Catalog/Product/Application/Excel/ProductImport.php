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
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantValueModel;
use App\Domains\Seller\Inventory\Infrastructure\Persistence\Models\RawMaterialModel;
use App\Domains\Shared\Codes\Application\Services\CodePatternService;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\BeforeImport;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

final class ProductUmumSheet implements ToCollection, WithHeadingRow
{
    public function __construct(private ProductImport $import) {}

    public function collection(Collection $rows): void
    {
        $this->import->collectUmumRows($rows);
    }
}

final class ProductStokSheet implements ToCollection, WithHeadingRow
{
    public function __construct(private ProductImport $import) {}

    public function collection(Collection $rows): void
    {
        $this->import->collectStokRows($rows);
    }
}

final class ProductHppSheet implements ToCollection, WithHeadingRow
{
    public function __construct(private ProductImport $import) {}

    public function collection(Collection $rows): void
    {
        $this->import->collectHppRows($rows);
    }
}

final class ProductImporSheet implements ToCollection, WithHeadingRow
{
    public function __construct(private ProductImport $import) {}

    public function collection(Collection $rows): void
    {
        // Sheet gabungan memiliki semua kolom (umum + stok + hpp).
        // Kumpulkan ke umum untuk produk/varian/stok, dan ke hpp untuk biaya produksi.
        $this->import->collectUmumRows($rows);
        $this->import->collectHppRows($rows);
    }
}

class ProductImport extends BaseImport implements SkipsUnknownSheets, WithColumns, WithEvents, WithMultipleSheets
{
    use Importable;

    protected string $modelClass = ProductModel::class;

    protected string $uniqueKey = 'kode_sku_varian';

    protected bool $extractImages = true;

    /**
     * Indeks kolom gambar ditentukan dari heading 'gambar' saat workbook dibaca,
     * supaya urutan kolom yang berbeda tidak membuat gambar diabaikan. Nilai ini
     * hanya fallback (kolom B pada template resmi).
     */
    protected int $imageColumnIndex = 1;

    protected string $imagePathColumn = 'thumbnail';

    protected string $imageStoragePath = 'products/imports';

    public $spreadsheet;

    public array $drawingsByCoordinate = [];

    /** Gambar dikelompokkan per baris: fallback bila gambar tidak menempel tepat di sel kolom gambar. */
    private array $drawingsByRow = [];

    private array $cellImagesByCoordinate = [];

    private ?string $workbookPath = null;

    public string $importMode = 'upsert';

    private ?array $selectedSheetNames = null;

    private int $skippedCount = 0;

    private array $createdProductNames = [];

    private array $createdVariantSkus = [];

    /** Cross-sheet state: resolved product name (lower) -> product_id */
    private array $productNameToId = [];

    /** Cross-sheet state: resolved sku (lower) -> variant_id */
    private array $skuToVariantId = [];

    /** Cross-sheet state: resolved sku (lower) -> product_id */
    private array $skuToProductId = [];

    /** Peringatan non-fatal (mis. gambar gagal dibaca) yang tetap ditampilkan ke pengguna. */
    private array $warnings = [];

    /** Raw rows collected from each sheet, processed in AfterImport. */
    private array $umumRows = [];

    private array $stokRows = [];

    private array $hppRows = [];

    /** Category cache for resolution. */
    private array $categoryCache = [];

    public function model(): string
    {
        return ProductModel::class;
    }

    public function uniqueKey(): string
    {
        return 'kode_sku_varian';
    }

    /**
     * Deklarasi ini wajib ada: Maatwebsite hanya memuat style/drawing (gambar
     * yang disematkan) bila salah satu kolom menyatakan butuh style information.
     * Tanpa ini reader memakai mode read-only dan semua gambar hilang. Nilai
     * kolom gambar sendiri tetap dibaca langsung dari PhpSpreadsheet.
     */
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
        // Import hanya membaca SATU sheet, yaitu sheet pertama pada workbook,
        // lalu diparse dengan parser gabungan (27 kolom) yang sama dengan
        // template impor. Sheet lain (jika ada) diabaikan.
        //
        // Kunci numerik 0 dipakai (bukan nama sheet) karena method ini dipanggil
        // oleh reader SEBELUM event BeforeImport menetapkan spreadsheet. Dengan
        // key numerik, reader menerjemahkan indeks 0 menjadi nama sheet pertama
        // pada file, sehingga nama sheet apa pun tetap terbaca.
        return [0 => new ProductImporSheet($this)];
    }

    private function availableSheets(): array
    {
        return [
            'template_impor' => new ProductImporSheet($this),
            'template_produk_umum' => new ProductUmumSheet($this),
            'template_stok' => new ProductStokSheet($this),
            'template_hpp' => new ProductHppSheet($this),
            // Backward compatibility with legacy sheet names.
            'produk' => new ProductUmumSheet($this),
            'template_produk' => new ProductUmumSheet($this),
            'bahan_baku' => new ProductHppSheet($this),
            'template_resep_hpp' => new ProductHppSheet($this),
        ];
    }

    public function selectImportSheets(array $workbookSheetNames): array
    {
        // Hanya sheet pertama workbook yang dibaca; sheet lainnya diabaikan.
        $first = (string) ($workbookSheetNames[0] ?? 'template_impor');
        $this->selectedSheetNames = [$first];

        return [$first];
    }

    public function setWorkbookPath(string $workbookPath): void
    {
        $this->workbookPath = $workbookPath;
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
            AfterImport::class => function (): void {
                // Proses dalam urutan: umum → stok → hpp
                // sehingga relasi antar tabel terjamin terselesaikan.
                $this->processUmumRows();
                $this->processStokRows();
                $this->processHppRows();
            },
        ];
    }

    public function rules(): array
    {
        return [
            'nama_produk' => 'required|string|max:255',
            'kategori' => 'nullable|string|max:255',
            'kode_sku_varian' => 'nullable|string|max:100',
            'nama_varian' => 'nullable|string|max:255',
            'atribut_varian' => 'nullable|string',
            'atribut_produk' => 'nullable|string',
            'harga' => 'nullable|numeric|min:0',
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
            'kode_bahan' => 'nullable|string',
            'qty_pakai' => 'nullable|numeric|min:0',
        ];
    }

    public function customValidation(array $row): array
    {
        return [];
    }

    /**
     * Kompatibilitas belakang: memproses baris melalui 3 fase (umum → stok → hpp)
     * dalam satu panggilan, seperti perilaku lama importProductRows.
     */
    public function importProductRows(Collection $rows): void
    {
        $this->collectUmumRows($rows);
        $this->processUmumRows();

        $this->collectStokRows($rows);
        $this->processStokRows();

        $this->collectHppRows($rows);
        $this->processHppRows();
    }

    public function assertKnownSheetExists(): void
    {
        if (! $this->spreadsheet instanceof Spreadsheet) {
            return;
        }

        // Import selalu membaca sheet pertama, jadi tidak ada nama sheet yang
        // wajib ada. Cukup pastikan workbook memiliki setidaknya satu sheet.
        if ($this->spreadsheet->getAllSheets() !== []) {
            return;
        }

        $this->recordError(1, 'Sheet tidak ditemukan pada file. Unduh template produk lalu isi sheet pertama.', []);
    }

    /**
     * Kumpulkan baris dari sheet umum. Disimpan untuk diproses di AfterImport
     * agar urutan umum → stok → hpp terjamin unabhängig dari urutan sheet dalam file.
     */
    public function collectUmumRows(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $data = $this->normalizeRow($row->toArray());

            if ($this->isEmptyRow($data)) {
                continue;
            }

            $name = trim((string) ($data['nama_produk'] ?? ''));
            if ($name === '') {
                $this->recordError($rowNumber, 'nama_produk wajib diisi.', $data);

                continue;
            }

            $this->umumRows[] = ['row' => $rowNumber, 'data' => $data];
        }
    }

    /**
     * Kumpulkan baris dari sheet stok. Disimpan untuk diproses di AfterImport.
     */
    public function collectStokRows(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $data = $this->normalizeRow($row->toArray());

            if ($this->isEmptyRow($data)) {
                continue;
            }

            if ($this->identityKey($data) === '') {
                $this->recordError($rowNumber, 'kode_sku_varian wajib diisi pada sheet stok (atau isi nama_produk untuk varian default).', $data);

                continue;
            }

            $this->stokRows[] = ['row' => $rowNumber, 'data' => $data];
        }
    }

    /**
     * Kumpulkan baris dari sheet HPP. Disimpan untuk diproses di AfterImport.
     */
    public function collectHppRows(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $data = $this->normalizeRow($row->toArray());

            if ($this->isEmptyRow($data)) {
                continue;
            }

            if ($this->identityKey($data) === '') {
                $this->recordError($rowNumber, 'kode_sku_varian wajib diisi pada sheet HPP (atau isi nama_produk untuk HPP tingkat produk).', $data);

                continue;
            }

            $this->hppRows[] = ['row' => $rowNumber, 'data' => $data];
        }
    }

    /**
     * Kunci identitas satu baris: SKU varian, atau nama produk bila SKU
     * dikosongkan (HPP/stok tingkat produk).
     */
    private function identityKey(array $data): string
    {
        $sku = Str::lower(trim((string) ($data['kode_sku_varian'] ?? '')));
        if ($sku !== '') {
            return 'sku:'.$sku;
        }

        $name = Str::lower(trim((string) ($data['nama_produk'] ?? '')));

        return $name !== '' ? 'nama:'.$name : '';
    }

    /**
     * Fase 1: Proses sheet umum — buat/update produk dan varian default.
     * Baris digabung menjadi satu produk berdasarkan nama_produk.
     */
    private function processUmumRows(): void
    {
        $groups = [];
        foreach ($this->umumRows as $item) {
            $name = Str::lower(trim((string) ($item['data']['nama_produk'] ?? '')));
            $groups[$name][] = $item;
        }

        foreach ($groups as $nameKey => $items) {
            try {
                DB::transaction(function () use ($items): void {
                    foreach ($items as $item) {
                        try {
                            $persisted = DB::transaction(fn (): ?array => $this->persistProductRow($item['data'], $item['row']));
                            if (! $persisted) {
                                continue;
                            }

                            $nameKey = Str::lower(trim((string) ($item['data']['nama_produk'] ?? '')));
                            $skuKey = Str::lower($persisted['sku']);
                            $this->productNameToId[$nameKey] = (int) $persisted['product_id'];
                            $this->skuToVariantId[$skuKey] = (int) $persisted['variant_id'];
                            $this->skuToProductId[$skuKey] = (int) $persisted['product_id'];
                        } catch (Throwable $exception) {
                            $this->recordError($item['row'], $this->friendlyError($exception), $item['data']);
                        }
                    }
                });
            } catch (Throwable $exception) {
                foreach ($items as $item) {
                    $this->recordError($item['row'], $this->friendlyError($exception), $item['data']);
                }
            }
        }
    }

    /**
     * Fase 2: Proses sheet stok — update stok pada varian yang sudah ada.
     * Dicocokkan hanya melalui kode_sku_varian (atau nama_produk untuk varian default).
     */
    private function processStokRows(): void
    {
        foreach ($this->stokRows as $item) {
            $rowNumber = $item['row'];
            $data = $item['data'];

            $sku = trim((string) ($data['kode_sku_varian'] ?? ''));
            $name = trim((string) ($data['nama_produk'] ?? ''));

            [$variant, $error] = $this->resolveVariant($sku, $name);
            if ($error !== null) {
                $this->recordError($rowNumber, $error, $data);

                continue;
            }

            // Mode skip: varian yang sudah ada sebelum import ini tidak diubah.
            if ($this->importMode === 'skip' && ! isset($this->createdVariantSkus[Str::lower((string) $variant->sku)])) {
                continue;
            }

            try {
                $this->applyStock($variant, $data, $rowNumber);

                // Update harga dan atribut varian jika disediakan.
                $variantPayload = [];
                if ($this->hasValue($data['harga'] ?? null)) {
                    $variantPayload['price'] = (float) $data['harga'];
                }
                if ($this->hasValue($data['stok_po'] ?? null)) {
                    $variantPayload['po_stock'] = (int) $data['stok_po'];
                }
                if ($this->hasValue($data['stok_minimum'] ?? null)) {
                    $variantPayload['min_stock'] = (int) $data['stok_minimum'];
                }
                if ($this->hasValue($data['maks_pesanan'] ?? null)) {
                    $variantPayload['max_order_qty'] = (int) $data['maks_pesanan'];
                }
                if ($variantPayload !== []) {
                    $variant->forceFill($variantPayload)->save();
                }

                if ($this->hasValue($data['nama_varian'] ?? null) || $this->hasValue($data['atribut_varian'] ?? null)) {
                    $variantName = trim((string) ($data['nama_varian'] ?? ''));
                    if ($variantName === '') {
                        $attributes = $this->parseAttributes($data['atribut_varian'] ?? '');
                        $variantName = $this->deriveVariantName($variant->product->name ?? '', $attributes);
                    }
                    $variant->forceFill(['name' => $variantName])->save();

                    $attributes = $this->parseAttributes($data['atribut_varian'] ?? '');
                    if ($attributes !== []) {
                        $this->syncVariantAttributes($variant, $attributes);
                    }
                }

            } catch (Throwable $exception) {
                $this->recordError($rowNumber, $this->friendlyError($exception), $data);
            }
        }
    }

    /**
     * Cari varian berdasarkan SKU, atau varian default bila hanya nama produk
     * yang diisi. Mengembalikan [ProductVariantModel|null, pesan error|null].
     *
     * @return array{0: ProductVariantModel|null, 1: string|null}
     */
    private function resolveVariant(string $sku, string $productName): array
    {
        if ($sku !== '') {
            $skuKey = Str::lower($sku);
            if (isset($this->skuToVariantId[$skuKey])) {
                $variant = ProductVariantModel::query()->find($this->skuToVariantId[$skuKey]);
                if ($variant) {
                    return [$variant, null];
                }
            }

            $variant = ProductVariantModel::query()
                ->whereRaw('LOWER(TRIM(sku)) = ?', [$skuKey])
                ->first();
            if (! $variant) {
                return [null, "SKU varian '{$sku}' tidak ditemukan. Pastikan baris produk dengan SKU ini ada di sheet template_produk_umum."];
            }

            return [$variant, null];
        }

        $productId = $this->resolveProductIdByName($productName);
        if ($productId === null) {
            return [null, "Produk '{$productName}' belum ada. Isi sheet template_produk_umum terlebih dahulu."];
        }

        $variant = ProductVariantModel::query()
            ->where('product_id', $productId)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
        if (! $variant) {
            return [null, "Tidak ditemukan varian untuk produk '{$productName}'."];
        }

        return [$variant, null];
    }

    private function resolveProductIdByName(string $productName): ?int
    {
        $nameKey = Str::lower(trim($productName));
        if ($nameKey === '') {
            return null;
        }
        if (isset($this->productNameToId[$nameKey])) {
            return $this->productNameToId[$nameKey];
        }

        $id = ProductModel::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$nameKey])
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Fase 3: Proses sheet HPP — update biaya produksi dan resep bahan.
     * Memisahkan data HPP tingkat produk dari resep bahan variant-level.
     * Resep variant-level digabung per variant sebelum disimpan.
     */
    private function processHppRows(): void
    {
        $productHppData = [];
        $variantRecipes = [];

        foreach ($this->hppRows as $item) {
            $rowNumber = $item['row'];
            $data = $item['data'];

            $sku = trim((string) ($data['kode_sku_varian'] ?? ''));
            $name = trim((string) ($data['nama_produk'] ?? ''));

            [$variant, $error] = $this->resolveVariant($sku, $name);
            if ($error !== null) {
                $this->recordError($rowNumber, $error, $data);

                continue;
            }

            $productId = (int) $variant->product_id;
            $this->skuToVariantId[Str::lower((string) $variant->sku)] = (int) $variant->id;
            $this->skuToProductId[Str::lower((string) $variant->sku)] = $productId;

            // Mode skip: varian yang sudah ada sebelum import ini tidak diubah.
            if ($this->importMode === 'skip' && ! isset($this->createdVariantSkus[Str::lower((string) $variant->sku)])) {
                continue;
            }

            // Data HPP tingkat produk (biaya, margin, resep tingkat produk, dll.)
            if ($this->hasProductHppFields($data)) {
                $productHppData[$productId][] = [
                    'row' => $rowNumber,
                    'product_id' => $productId,
                    'data' => $data,
                ];
            }

            // Resep bahan variant-level (kode_bahan + qty_pakai per SKU)
            if ($sku !== '' && ($this->hasValue($data['kode_bahan'] ?? null) || $this->hasValue($data['qty_pakai'] ?? null))) {
                $variantRecipes[(int) $variant->id][] = [
                    'row' => $rowNumber,
                    'product_id' => $productId,
                    'variant_id' => (int) $variant->id,
                    'data' => $data,
                ];
            }
        }

        // Proses resep bahan variant-level dulu, lalu baru sinkronkan costing
        // tingkat produk dengan apply_to_variants agar harga varian dihitung
        // dari HPP akhir yang sudah mencakup resep bahan per varian.
        foreach ($variantRecipes as $variantId => $rows) {
            $this->saveVariantRecipes($variantId, $rows);
        }

        // Proses HPP tingkat produk per produk (termasuk apply_to_variants).
        foreach ($productHppData as $productId => $rows) {
            $this->syncProductCostingFromRows($rows);
        }
    }

    /**
     * Cek apakah baris memiliki field HPP tingkat produk.
     */
    private function hasProductHppFields(array $data): bool
    {
        $fields = [
            'biaya_tenaga_kerja',
            'biaya_overhead',
            'biaya_lain',
            'hasil_jadi',
            'margin_persen',
            'kode_bahan_hpp',
            'qty_hpp',
            'hapus_hpp',
            'terapkan_harga_saran',
        ];

        foreach ($fields as $field) {
            if ($this->hasValue($data[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Simpan semua resep bahan untuk satu variant sekaligus.
     */
    private function saveVariantRecipes(int $variantId, array $rows): void
    {
        $allMaterials = [];
        $productId = null;

        foreach ($rows as $item) {
            $productId = $item['product_id'];
            $materialCodes = $this->splitRecipeValues($item['data']['kode_bahan'] ?? '');
            $quantities = $this->splitRecipeValues($item['data']['qty_pakai'] ?? '');

            if ($materialCodes !== [] || $quantities !== []) {
                if (count($materialCodes) !== count($quantities)
                    || in_array('', $materialCodes, true)
                    || in_array('', $quantities, true)) {
                    $this->recordError($item['row'], 'Setiap kode_bahan harus memiliki qty_pakai yang berpasangan dan dipisahkan dengan titik koma (;) atau koma (,).', $item['data']);

                    continue;
                }

                foreach ($materialCodes as $materialIndex => $materialCode) {
                    $materialCode = trim($materialCode);
                    $quantity = (float) ($quantities[$materialIndex] ?? 0);
                    if ($materialCode === '' || $quantity <= 0) {
                        continue;
                    }
                    $material = RawMaterialModel::query()
                        ->whereRaw('LOWER(TRIM(code)) = ?', [Str::lower($materialCode)])
                        ->where('is_active', true)
                        ->first();
                    if (! $material) {
                        $this->recordError($item['row'], "Kode bahan {$materialCode} tidak ditemukan atau tidak aktif.", $item['data']);

                        continue;
                    }
                    $allMaterials[] = [
                        'raw_material_id' => (int) $material->id,
                        'quantity' => $quantity,
                    ];
                }
            }
        }

        if ($allMaterials !== [] && $productId !== null) {
            try {
                app(ProductCostingService::class)->saveVariantCostings(
                    $productId,
                    [[
                        'variant_id' => $variantId,
                        'materials' => $allMaterials,
                    ]]
                );
                // Jumlah baris dihitung per baris produk/varian (lihat
                // persistProductRow), BUKAN per bahan. Menambah count bahan di sini
                // membuat total_rows membengkak (mis. 16 baris jadi 22).
            } catch (Throwable $exception) {
                foreach ($rows as $row) {
                    $this->recordError($row['row'], $this->friendlyError($exception), $row['data']);
                }
            }
        }
    }

    /**
     * Sinkronkan costing tingkat produk dari baris HPP yang dikumpulkan.
     */
    private function syncProductCostingFromRows(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $productId = (int) $rows[0]['product_id'];
        $existingCosting = ProductCostingModel::query()
            ->where('product_id', $productId)
            ->first();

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

        $hasExplicitHppMaterials = collect($rows)->contains(fn (array $row): bool => $this->hasValue($row['data']['kode_bahan_hpp'] ?? null) || $this->hasValue($row['data']['qty_hpp'] ?? null));
        $recipeRows = $hasExplicitHppMaterials
            ? array_filter($rows, fn (array $row): bool => $this->hasValue($row['data']['kode_bahan_hpp'] ?? null) || $this->hasValue($row['data']['qty_hpp'] ?? null))
            : $rows;

        $recipeProvided = collect($recipeRows)->contains(fn (array $row): bool => $this->hasValue($row['data']['kode_bahan_hpp'] ?? null) || $this->hasValue($row['data']['qty_hpp'] ?? null));
        $materials = [];

        if ($recipeProvided) {
            $materialsById = [];
            foreach ($recipeRows as $row) {
                $hppCodes = $this->splitRecipeValues($row['data']['kode_bahan_hpp'] ?? '');
                $hppQuantities = $this->splitRecipeValues($row['data']['qty_hpp'] ?? '');
                if ($hppCodes !== [] || $hppQuantities !== []) {
                    if (count($hppCodes) !== count($hppQuantities)
                        || in_array('', $hppCodes, true)
                        || in_array('', $hppQuantities, true)) {
                        throw new \InvalidArgumentException('Setiap kode_bahan_hpp harus memiliki qty_hpp yang berpasangan dan dipisahkan dengan titik koma (;) atau koma (,).');
                    }
                    foreach ($hppCodes as $materialIndex => $materialCode) {
                        $materialCode = trim($materialCode);
                        $quantity = (float) ($hppQuantities[$materialIndex] ?? 0);
                        if ($materialCode === '' || $quantity <= 0) {
                            continue;
                        }
                        $material = RawMaterialModel::query()
                            ->whereRaw('LOWER(TRIM(code)) = ?', [Str::lower($materialCode)])
                            ->where('is_active', true)
                            ->first();
                        if (! $material) {
                            throw new \InvalidArgumentException("Bahan baku {$materialCode} tidak ditemukan atau tidak aktif.");
                        }
                        $materialId = (int) $material->id;
                        if (isset($materialsById[$materialId])
                            && abs($materialsById[$materialId]['quantity'] - $quantity) > 0.0001) {
                            throw new \InvalidArgumentException("Jumlah bahan {$materialCode} harus sama di semua varian. Tab HPP menyimpan satu resep per produk.");
                        }
                        $materialsById[$materialId] = [
                            'raw_material_id' => $materialId,
                            'quantity' => $quantity,
                        ];
                    }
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
    }

    private function persistProductRow(array $data, int $rowNumber): ?array
    {
        $name = trim((string) ($data['nama_produk'] ?? ''));
        $sku = trim((string) ($data['kode_sku_varian'] ?? ''));
        $productAttributes = $this->parseAttributes($data['atribut_produk'] ?? '');
        $attributes = $this->parseAttributes($data['atribut_varian'] ?? '');

        if ($name === '') {
            throw new \InvalidArgumentException('nama_produk wajib diisi.');
        }
        if ($this->hasValue($data['harga'] ?? null)
            && (! is_numeric($data['harga']) || (float) $data['harga'] < 0)) {
            throw new \InvalidArgumentException('harga harus berupa angka nol atau lebih.');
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

        // Identitas: SKU varian menentukan produknya bila sudah ada; kalau SKU
        // baru, produk dicari berdasarkan nama_produk.
        $skuKey = Str::lower($sku);
        $variant = $sku !== ''
            ? ProductVariantModel::query()->whereRaw('LOWER(TRIM(sku)) = ?', [$skuKey])->first()
            : null;
        $product = $variant?->product;
        if (! $product) {
            // Sertakan produk yang sudah di-soft-delete. Nama produk unik di DB
            // (products_name_unique) tetap dipakai baris terhapus, sehingga tanpa
            // withTrashed() import akan mencoba membuat baru lalu bentrok.
            $product = ProductModel::withTrashed()
                ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower($name)])
                ->first();
        }

        $nameKey = Str::lower($name);
        $createdInThisImport = isset($this->createdProductNames[$nameKey]);

        $nameOwner = ProductModel::withTrashed()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$nameKey])
            ->when($product, fn ($query) => $query->where('id', '!=', $product->id))
            ->first();

        if ($this->importMode === 'skip') {
            if ($product || $nameOwner) {
                $this->skippedCount++;

                return null;
            }
        } elseif ($this->importMode === 'create') {
            if (($product && ! $createdInThisImport) || $nameOwner) {
                throw new \InvalidArgumentException("Produk dengan nama '{$name}' sudah terdaftar.");
            }
        } elseif ($this->importMode === 'update') {
            if (! $product) {
                throw new \InvalidArgumentException("Produk '{$name}' tidak ditemukan untuk diperbarui.");
            }
        } elseif ($nameOwner) {
            throw new \InvalidArgumentException("Nama produk '{$name}' sudah dipakai produk lain. Gunakan nama yang berbeda atau perbarui produk tersebut.");
        }

        $payload = [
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

        // Pulihkan produk yang sebelumnya di-soft-delete agar dapat diperbarui.
        if ($product && $product->trashed()) {
            $product->restore();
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

        $skuWasProvided = $sku !== '';
        if ($sku === '') {
            $defaultVariant = ProductVariantModel::query()
                ->where('product_id', $product->id)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first(['sku']);
            $sku = trim((string) ($defaultVariant?->sku ?? ''));
        }
        if ($sku === '') {
            $sku = $this->generateSku($product, $data);
        }

        $skuKey = Str::lower($sku);
        $variantCreatedInThisImport = isset($this->createdVariantSkus[$skuKey]);
        $variant = ProductVariantModel::query()
            ->whereRaw('LOWER(TRIM(sku)) = ?', [$skuKey])
            ->first();

        if ($variant && (int) $variant->product_id !== (int) $product->id) {
            throw new \InvalidArgumentException("SKU varian '{$sku}' sudah dipakai produk lain.");
        }
        if ($this->importMode === 'create' && $variant && ! $variantCreatedInThisImport) {
            throw new \InvalidArgumentException("SKU varian '{$sku}' sudah terdaftar.");
        }
        if ($this->importMode === 'update' && ! $variant && $skuWasProvided) {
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
            'price_original' => null,
            'price_sale' => null,
        ];

        foreach ([
            'price' => 'harga',
            'po_stock' => 'stok_po',
            'min_stock' => 'stok_minimum',
            'max_order_qty' => 'maks_pesanan',
        ] as $field => $column) {
            if ($this->hasValue($data[$column] ?? null) || ! $variant) {
                $default = match ($field) {
                    'price' => 0,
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
            $this->applyImage($rowNumber, $product, $data);
        }
        if ($variantCreatedInThisImport || $variant->wasRecentlyCreated) {
            $this->createdVariantSkus[$skuKey] = true;
        }
        if ($createdInThisImport || $product->wasRecentlyCreated) {
            $this->createdProductNames[$nameKey] = true;
        }

        $this->importedCount++;

        return [
            'product_id' => (int) $product->id,
            'variant_id' => (int) $variant->id,
            'sku' => $sku,
        ];
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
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
        Log::warning("Product import row {$rowNumber}: {$message}");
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

                return 'Data duplikat: nilai yang sama sudah ada. Perbarui data yang sudah ada atau gunakan nilai berbeda.';
            }

            if ($code === 1452) {
                return 'Data rujukan tidak ditemukan. Pastikan kategori atau bahan terkait sudah ada di database.';
            }

            return 'Gagal menyimpan ke database. Periksa kembali isian pada baris ini.';
        }

        if (stripos($message, 'SQLSTATE') !== false || stripos($message, 'insert into') !== false) {
            return 'Gagal menyimpan data. Periksa kembali isian pada baris ini.';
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

        // Pisahkan daftar bahan/kuantitas dengan titik koma (;) ATAU koma (,).
        return $value === '' ? [] : array_map('trim', preg_split('/[;,]/', $value) ?: []);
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

    public function indexDrawings(): void
    {
        if (! $this->spreadsheet) {
            return;
        }
        // Import hanya membaca sheet pertama, jadi gambar juga diindeks dari
        // sheet pertama agar korespondensi baris/gambar tetap konsisten.
        $sheet = $this->spreadsheet->getSheet(0);
        $this->imageColumnIndex = $this->resolveImageColumnIndex($sheet);
        $map = [];
        $byRow = [];
        foreach ($sheet->getDrawingCollection() as $drawing) {
            $map[$drawing->getCoordinates()] = $drawing;
            $row = (int) preg_replace('/\D+/', '', (string) $drawing->getCoordinates());
            if ($row > 0) {
                $byRow[$row][] = $drawing;
            }
        }
        $this->drawingsByCoordinate = $map;
        $this->drawingsByRow = $byRow;
        $this->indexCellImages($sheet->getTitle());
    }

    /**
     * Cari posisi kolom gambar dari heading baris pertama agar gambar tetap
     * terbaca meskipun urutan kolom file berbeda dari template resmi.
     */
    private function resolveImageColumnIndex(Worksheet $sheet): int
    {
        $highestColumnIndex = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        for ($index = 0; $index < $highestColumnIndex; $index++) {
            $value = $sheet->getCell($this->getColumnLetter($index).'1')->getValue();
            if (is_string($value) && Str::lower(trim($value)) === 'gambar') {
                return $index;
            }
        }

        return $this->imageColumnIndex;
    }

    private function indexCellImages(string $worksheetName): void
    {
        $this->cellImagesByCoordinate = [];
        if (! $this->workbookPath) {
            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($this->workbookPath) !== true) {
            throw new \RuntimeException('Workbook Produk tidak dapat dibaca untuk mengambil gambar di dalam sel.');
        }

        try {
            $cellImagesXml = $zip->getFromName('xl/cellimages.xml');
            if (! is_string($cellImagesXml)) {
                return;
            }

            $cellImages = simplexml_load_string(ltrim($cellImagesXml), \SimpleXMLElement::class, LIBXML_NONET);
            // SimpleXMLElement tanpa child namespace default bernilai false saat
            // di-cast; bandingkan dengan false agar dokumen valid tetap diterima.
            if ($cellImages === false) {
                throw new \RuntimeException('Struktur gambar di dalam workbook Produk tidak valid.'.self::xmlErrorDetail());
            }

            $cellImages->registerXPathNamespace('etc', 'http://www.wps.cn/officeDocument/2017/etCustomData');
            $cellImages->registerXPathNamespace('xdr', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
            $cellImages->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');

            $relationshipsXml = $zip->getFromName('xl/_rels/cellimages.xml.rels');
            if (! is_string($relationshipsXml)) {
                throw new \RuntimeException('Referensi gambar di dalam workbook Produk tidak ditemukan.');
            }
            $relationships = simplexml_load_string(ltrim($relationshipsXml), \SimpleXMLElement::class, LIBXML_NONET);
            if ($relationships === false) {
                throw new \RuntimeException('Referensi gambar di dalam workbook Produk tidak valid.'.self::xmlErrorDetail());
            }
            $relationships->registerXPathNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');

            $imageTargets = [];
            foreach ($relationships->xpath('/rel:Relationships/rel:Relationship') ?: [] as $relationship) {
                $imageTargets[(string) $relationship['Id']] = (string) $relationship['Target'];
            }

            $imagesById = [];
            foreach ($cellImages->xpath('//etc:cellImage') ?: [] as $cellImage) {
                $pictureProperties = $cellImage->xpath('.//xdr:cNvPr') ?: [];
                $blips = $cellImage->xpath('.//a:blip') ?: [];
                if ($pictureProperties === [] || $blips === []) {
                    continue;
                }

                $imageId = (string) $pictureProperties[0]['name'];
                $blipRelationships = $blips[0]->attributes('r', true);
                $relationshipId = (string) ($blipRelationships['embed'] ?? '');
                $imageTarget = $imageTargets[$relationshipId] ?? null;
                if ($imageId === '' || ! is_string($imageTarget) || $imageTarget === '') {
                    continue;
                }

                $imageContents = $zip->getFromName($this->resolveArchivePath('xl', $imageTarget));
                if (! is_string($imageContents) || $imageContents === '') {
                    throw new \RuntimeException('File gambar yang direferensikan workbook Produk tidak ditemukan.');
                }
                $imagesById[$imageId] = $imageContents;
            }

            $worksheetPath = $this->findWorksheetArchivePath($zip, $worksheetName);
            $worksheetXml = $zip->getFromName($worksheetPath);
            if (! is_string($worksheetXml)) {
                throw new \RuntimeException('Sheet Produk yang berisi gambar tidak dapat dibaca.');
            }
            $worksheet = simplexml_load_string(ltrim($worksheetXml), \SimpleXMLElement::class, LIBXML_NONET);
            if ($worksheet === false) {
                throw new \RuntimeException('Struktur sheet Produk yang berisi gambar tidak valid.');
            }
            $worksheet->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $imageColumn = $this->getColumnLetter($this->imageColumnIndex);
            foreach ($worksheet->xpath('//s:c') ?: [] as $cell) {
                $coordinate = (string) $cell['r'];
                if (! preg_match('/^'.preg_quote($imageColumn, '/').'\d+$/i', $coordinate)) {
                    continue;
                }

                $formula = isset($cell->f) ? (string) $cell->f : '';
                $value = isset($cell->v) ? (string) $cell->v : '';
                if (! preg_match('/DISPIMG\s*\(\s*["\']([^"\']+)["\']/i', $formula.' '.$value, $matches)) {
                    continue;
                }

                $imageId = $matches[1];
                if (! isset($imagesById[$imageId])) {
                    continue;
                }
                $this->cellImagesByCoordinate[strtoupper($coordinate)] = $imagesById[$imageId];
            }
        } finally {
            $zip->close();
        }
    }

    private static function xmlErrorDetail(): string
    {
        $first = libxml_get_last_error();
        libxml_clear_errors();

        return $first ? " ({$first->message} pada baris {$first->line})" : '';
    }

    private function findWorksheetArchivePath(ZipArchive $zip, string $worksheetName): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relationshipsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (! is_string($workbookXml) || ! is_string($relationshipsXml)) {
            throw new \RuntimeException('Daftar sheet Produk di dalam workbook tidak dapat dibaca.');
        }

        $workbook = simplexml_load_string(ltrim($workbookXml), \SimpleXMLElement::class, LIBXML_NONET);
        $relationships = simplexml_load_string(ltrim($relationshipsXml), \SimpleXMLElement::class, LIBXML_NONET);
        if ($workbook === false || $relationships === false) {
            throw new \RuntimeException('Daftar sheet Produk di dalam workbook tidak valid.');
        }
        $workbook->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationships->registerXPathNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $targets = [];
        foreach ($relationships->xpath('/rel:Relationships/rel:Relationship') ?: [] as $relationship) {
            $targets[(string) $relationship['Id']] = (string) $relationship['Target'];
        }

        foreach ($workbook->xpath('/s:workbook/s:sheets/s:sheet') ?: [] as $sheet) {
            if ((string) $sheet['name'] !== $worksheetName) {
                continue;
            }

            $sheetRelationships = $sheet->attributes('r', true);
            $target = $targets[(string) ($sheetRelationships['id'] ?? '')] ?? null;
            if (! is_string($target) || $target === '') {
                break;
            }

            return $this->resolveArchivePath('xl', $target);
        }

        throw new \RuntimeException("Sheet '{$worksheetName}' tidak ditemukan di dalam workbook Produk.");
    }

    private function resolveArchivePath(string $baseDirectory, string $target): string
    {
        $parts = [];
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : $baseDirectory.'/'.$target;
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($parts === []) {
                    throw new \RuntimeException('Referensi file di dalam workbook Produk tidak valid.');
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    private function saveImage(mixed $imageSource, int $rowNumber, bool $rawContents = false): ?string
    {
        try {
            $contents = $rawContents && is_string($imageSource)
                ? $imageSource
                : $this->imageContents($imageSource, $rowNumber);
            if (! is_string($contents) || $contents === '') {
                throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak dapat dibaca.");
            }
            $imageInfo = @getimagesizefromstring($contents);
            $extension = match ($imageInfo[2] ?? null) {
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_GIF => 'gif',
                IMAGETYPE_BMP => 'bmp',
                IMAGETYPE_WEBP => 'webp',
                default => throw new \RuntimeException("Format gambar pada baris {$rowNumber} tidak didukung. Gunakan PNG, JPG, GIF, BMP, atau WEBP."),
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

    /**
     * Ubah semua sumber gambar yang didukung menjadi isi file biner:
     * gambar tersemat (drawing / gambar dalam sel), URL http(s), path storage
     * lokal, atau data URI.
     */
    private function imageContents(mixed $imageSource, int $rowNumber): string
    {
        if (is_string($imageSource)) {
            $value = trim($imageSource);
            if (str_starts_with($value, 'data:image/')) {
                $base64 = substr($value, strpos($value, ',') + 1);
                $decoded = base64_decode($base64, true);
                if ($decoded === false || $decoded === '') {
                    throw new \RuntimeException("Data gambar pada baris {$rowNumber} tidak valid.");
                }

                return $decoded;
            }
            if (preg_match('#^https?://#i', $value) === 1) {
                return $this->downloadImage($value, $rowNumber);
            }

            $contents = $this->readStoredImage($value);
            if ($contents !== null) {
                return $contents;
            }

            throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak ditemukan. Periksa URL atau path gambarnya.");
        }

        if ($imageSource instanceof MemoryDrawing) {
            $resource = $imageSource->getImageResource();
            if (! $resource || ! function_exists('imagepng')) {
                throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak dapat dibaca.");
            }
            ob_start();
            imagepng($resource);

            return (string) ob_get_clean();
        }

        $sourcePath = $imageSource->getPath();
        if (! $sourcePath) {
            throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak dapat dibaca.");
        }
        $contents = file_get_contents($sourcePath);
        if (! is_string($contents) || $contents === '') {
            throw new \RuntimeException("Gambar pada baris {$rowNumber} tidak dapat dibaca.");
        }

        return $contents;
    }

    private function downloadImage(string $url, int $rowNumber): string
    {
        try {
            $response = Http::timeout(15)->withOptions(['allow_redirects' => true])->get($url);
        } catch (Throwable $exception) {
            throw new \RuntimeException("Gambar pada baris {$rowNumber} gagal diunduh dari {$url}.");
        }

        if (! $response->successful()) {
            throw new \RuntimeException("Gambar pada baris {$rowNumber} gagal diunduh dari {$url} (HTTP {$response->status()}).");
        }
        $contents = $response->body();
        if ($contents === '' || strlen($contents) > 15 * 1024 * 1024) {
            throw new \RuntimeException("Gambar pada baris {$rowNumber} kosong atau lebih dari 15 MB.");
        }

        return $contents;
    }

    /**
     * Baca gambar yang sudah ada di disk public dari path storage atau URL
     * aplikasi (mis. hasil export lalu import ulang).
     */
    private function readStoredImage(string $value): ?string
    {
        $path = $value;
        $appHost = parse_url(config('app.url') ?: '', PHP_URL_HOST);
        $valueHost = parse_url($value, PHP_URL_HOST);
        $valuePath = (string) parse_url($value, PHP_URL_PATH);

        if ($valueHost !== null && $valueHost !== false) {
            if ($appHost !== null && $valueHost === $appHost) {
                $path = $valuePath;
            } elseif (preg_match('#/storage/(.+)$#', $valuePath, $matches) === 1) {
                // URL dari host lain (mis. hasil export di staging) tetap dicoba
                // dibaca dari disk lokal.
                $path = $matches[1];
            }
        }

        $path = preg_replace('#^/?(storage/)?#', '', ltrim((string) $path, '/'));
        $path = rawurldecode((string) $path);
        if ($path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $contents = Storage::disk('public')->get($path);

        return is_string($contents) && $contents !== '' ? $contents : null;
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

    /**
     * Cek apakah nilai kolom gambar sudah menjadi thumbnail/galeri produk,
     * baik berupa URL eksternal, URL storage aplikasi, maupun path storage.
     */
    private function isExistingImageSource(ProductModel $product, string $value): bool
    {
        $thumbnail = trim((string) $product->thumbnail);
        if ($thumbnail !== '') {
            if ($thumbnail === $value) {
                return true;
            }
            if (url('storage/'.ltrim($thumbnail, '/')) === $value) {
                return true;
            }
        }

        return ProductImageModel::query()
            ->where('product_id', $product->id)
            ->where('url', $value)
            ->exists();
    }

    private function applyImage(int $rowNumber, ProductModel $product, array $data = []): void
    {
        $coordinate = $this->getColumnLetter($this->imageColumnIndex).$rowNumber;
        $imageSource = null;
        $rawContents = false;

        // Gambar dalam sel (WPS DISPIMG) sudah berupa isi file biner.
        if (isset($this->cellImagesByCoordinate[$coordinate])) {
            $imageSource = $this->cellImagesByCoordinate[$coordinate];
            $rawContents = true;
        } elseif (isset($this->drawingsByCoordinate[$coordinate])) {
            $imageSource = $this->drawingsByCoordinate[$coordinate];
        } else {
            // Gambar yang digeser sedikit dari selnya tetap dipakai bila hanya
            // ada satu gambar di baris tersebut.
            $rowDrawings = $this->drawingsByRow[$rowNumber] ?? [];
            if (count($rowDrawings) === 1) {
                $imageSource = $rowDrawings[0];
            }
        }

        // Tidak semua file menyematkan gambar sebagai drawing: hasil export dan
        // file buatan pengguna sering hanya berisi URL/path di kolom gambar.
        if ($imageSource === null) {
            $cellValue = $data['gambar'] ?? null;
            if (! $this->hasValue($cellValue) || ! is_string($cellValue)) {
                return;
            }
            $cellValue = trim($cellValue);
            if ($cellValue === '') {
                return;
            }
            if (preg_match('/^=?DISPIMG\s*\(/i', $cellValue) === 1) {
                $this->recordWarning($rowNumber, 'Gambar dalam sel (format WPS DISPIMG) tidak dapat dibaca dari file. Salin gambar sebagai gambar biasa atau isi URL/path gambar.');

                return;
            }
            $imageSource = $cellValue;

            // Import ulang hasil export: produk sudah memakai gambar itu, jadi
            // tidak perlu mengunduh ulang (bisa ratusan URL sekaligus).
            if ($this->isExistingImageSource($product, $cellValue)) {
                return;
            }
        }

        try {
            $path = $this->saveImage($imageSource, $rowNumber, $rawContents);
        } catch (Throwable $exception) {
            $this->recordWarning($rowNumber, 'Gambar tidak dapat diimpor: '.$exception->getMessage());

            return;
        }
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
}
