<?php

declare(strict_types=1);

namespace App\Domains\Shared\Excel\Presentation\Http\Controllers;

use App\Domains\Catalog\Category\Application\Excel\CategoryExport;
use App\Domains\Catalog\Category\Application\Excel\CategoryImport;
use App\Domains\Catalog\Category\Application\Excel\CategoryTemplateExport;
use App\Domains\Catalog\Category\Application\Services\CategoryTreeService;
use App\Domains\Catalog\Product\Application\Excel\ProductExampleExport;
use App\Domains\Catalog\Product\Application\Excel\ProductExport;
use App\Domains\Catalog\Product\Application\Excel\ProductImport;
use App\Domains\Catalog\Product\Application\Excel\ProductTemplateExport;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Domains\Catalog\Promotion\Application\Excel\PromotionExport;
use App\Domains\Catalog\Promotion\Application\Excel\PromotionImport;
use App\Domains\Catalog\Promotion\Application\Excel\PromotionTemplateExport;
use App\Domains\Identity\User\Application\Excel\UserExport;
use App\Domains\Identity\User\Application\Excel\UserImport;
use App\Domains\Identity\User\Application\Excel\UserTemplateExport;
use App\Domains\Order\Ordering\Application\Excel\SalesExport;
use App\Domains\Order\Ordering\Application\Excel\SalesImport;
use App\Domains\Order\Ordering\Application\Excel\SalesTemplateExport;
use App\Domains\Order\Voucher\Application\Excel\VoucherExport;
use App\Domains\Order\Voucher\Application\Excel\VoucherImport;
use App\Domains\Order\Voucher\Application\Excel\VoucherTemplateExport;
use App\Domains\Seller\Customers\Application\Excel\CustomerExport;
use App\Domains\Seller\Customers\Application\Excel\CustomerImport;
use App\Domains\Seller\Customers\Application\Excel\CustomerTemplateExport;
use App\Domains\Seller\Finance\Application\Excel\FinanceExampleExport;
use App\Domains\Seller\Finance\Application\Excel\FinanceExport;
use App\Domains\Seller\Finance\Application\Excel\FinanceImport;
use App\Domains\Seller\Finance\Application\Excel\FinanceTemplateExport;
use App\Domains\Seller\Inventory\Application\Excel\RawMaterialExport;
use App\Domains\Seller\Inventory\Application\Excel\RawMaterialImport;
use App\Domains\Seller\Inventory\Application\Excel\RawMaterialTemplateExport;
use App\Domains\Seller\Inventory\Infrastructure\Persistence\Models\RawMaterialModel;
use App\Domains\Seller\Schedule\Application\Excel\ScheduleExport;
use App\Domains\Seller\Schedule\Application\Excel\ScheduleImport;
use App\Domains\Seller\Schedule\Application\Excel\ScheduleTemplateExport;
use App\Domains\Seller\Stock\Application\Excel\StockExport;
use App\Domains\Seller\Stock\Application\Excel\StockImport;
use App\Domains\Seller\Stock\Application\Excel\StockTemplateExport;
use App\Domains\Shared\Excel\Application\Exports\ErrorExport;
use App\Domains\Shared\Excel\Application\Templates\BaseTemplateExport;
use App\Domains\Shared\Excel\Application\Templates\TemplateExampleExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ExcelController extends Controller
{
    private const MODULES = [
        'product' => [
            'export' => ProductExport::class,
            'import' => ProductImport::class,
            'template' => ProductTemplateExport::class,
            'label' => 'Produk',
            // Relasi yang sama dengan export penuh. Tanpa eager load, hasil
            // filter (export sebagian) kehilangan kategori/varian/gambar dan
            // memicu N+1 sehingga data di file berbeda dari yang di layar.
            'eager' => ['primaryCategory.parent.parent', 'variants.values.attribute'],
        ],
        'category' => [
            'export' => CategoryExport::class,
            'import' => CategoryImport::class,
            'template' => CategoryTemplateExport::class,
            'label' => 'Kategori',
            // Export terpilih membangun query sendiri, jadi relasi induk wajib
            // di-eager load agar kategori_level_1..3 terisi di file.
            'eager' => ['parent.parent'],
        ],
        'raw-material' => [
            'export' => RawMaterialExport::class,
            'import' => RawMaterialImport::class,
            'template' => RawMaterialTemplateExport::class,
            'label' => 'Bahan Baku',
        ],
        'customer' => [
            'export' => CustomerExport::class,
            'import' => CustomerImport::class,
            'template' => CustomerTemplateExport::class,
            'label' => 'Pelanggan',
        ],
        'stock' => [
            'export' => StockExport::class,
            'import' => StockImport::class,
            'template' => StockTemplateExport::class,
            'label' => 'Stok Produk',
        ],
        'sales' => [
            'export' => SalesExport::class,
            'import' => SalesImport::class,
            'template' => SalesTemplateExport::class,
            'label' => 'Penjualan',
        ],
        'finance' => [
            'export' => FinanceExport::class,
            'import' => FinanceImport::class,
            'template' => FinanceTemplateExport::class,
            'label' => 'Keuangan',
        ],
        'user' => [
            'export' => UserExport::class,
            'import' => UserImport::class,
            'template' => UserTemplateExport::class,
            'label' => 'Pengguna',
        ],
        'voucher' => [
            'export' => VoucherExport::class,
            'import' => VoucherImport::class,
            'template' => VoucherTemplateExport::class,
            'label' => 'Voucher',
            // SKU produk terkait berasal dari varian, jadi wajib di-eager load
            // agar kolom produk_terkait terisi saat export.
            'eager' => ['voucherProducts.variants'],
        ],
        'promotion' => [
            'export' => PromotionExport::class,
            'import' => PromotionImport::class,
            'template' => PromotionTemplateExport::class,
            'label' => 'Promosi',
        ],
        'schedule' => [
            'export' => ScheduleExport::class,
            'import' => ScheduleImport::class,
            'template' => ScheduleTemplateExport::class,
            'label' => 'Jadwal',
            'eager' => ['assignedUser'],
        ],
    ];

    public function template(Request $request, string $module): BinaryFileResponse
    {
        $config = $this->getModuleConfig($module);

        $export = new $config['template'];

        $filename = "{$module}-template.xlsx";

        return Excel::download($export, $filename);
    }

    public function examples(Request $request, string $module, string $case): BinaryFileResponse
    {
        $config = $this->getModuleConfig($module);

        if ($module === 'product') {
            $validCases = [
                ProductExampleExport::CASE_UMUM,
                ProductExampleExport::CASE_STOK_HPP,
                ProductExampleExport::CASE_STOK_HPP_VARIAN,
                ProductExampleExport::CASE_HPP_PRODUK,
                ProductExampleExport::CASE_HPP_VARIAN,
                ProductExampleExport::CASE_HPP_KEDUANYA,
                ProductExampleExport::CASE_SEMUA,
            ];

            if (! in_array($case, $validCases, true)) {
                abort(404, "Contoh import {$case} tidak tersedia.");
            }

            $export = new ProductExampleExport($case);
        } elseif ($module === 'finance') {
            // Keuangan punya dua kasus: transaksi saja, dan transaksi + bayar.
            if (! in_array($case, FinanceExampleExport::CASES, true)) {
                abort(404, "Contoh import {$case} tidak tersedia.");
            }

            $export = new FinanceExampleExport($case);
        } else {
            if ($case !== 'default') {
                abort(404, "Contoh import {$case} tidak tersedia.");
            }

            $templateClass = $config['template'];
            $template = new $templateClass;
            if (! $template instanceof BaseTemplateExport) {
                abort(404, "Contoh import {$module} tidak tersedia.");
            }

            $export = new TemplateExampleExport($template);
        }

        $filename = "{$module}-contoh-import-{$case}.xlsx";

        return Excel::download($export, $filename);
    }

    public function export(Request $request, string $module): BinaryFileResponse
    {
        $config = $this->getModuleConfig($module);

        $request->validate([
            'ids' => 'nullable|array',
            // ID baris bisa integer (produk, kategori) atau UUID (pengguna),
            // jadi jangan dipaksa integer.
            'ids.*' => 'nullable',
            'filters' => 'nullable|array',
        ]);

        $ids = $request->input('ids', []);
        $filters = $request->input('filters', []);

        $exportClass = $config['export'];

        $export = new $exportClass($this->getFilteredCollection($module, $ids, $filters));

        $filename = "{$module}-export-".now()->format('Ymd-His').'.xlsx';

        return Excel::download($export, $filename);
    }

    public function import(Request $request, string $module): JsonResponse|BinaryFileResponse
    {
        $config = $this->getModuleConfig($module);
        $fileRule = 'required|file|mimes:xlsx,xls'.($module === 'product' ? '|max:20480' : '');

        $request->validate([
            'file' => $fileRule,
            'create_missing_relations' => 'nullable|boolean',
            'import_mode' => 'nullable|string|in:create,update,upsert,skip',
        ]);

        $file = $request->file('file');
        $createMissingRelations = (bool) $request->input('create_missing_relations', false);

        config(['excel.import.create_missing_relations' => $createMissingRelations]);

        $importClass = $config['import'];
        $import = new $importClass;

        // Teruskan mode import bila importer mendukungnya.
        if (property_exists($import, 'importMode')) {
            $import->importMode = $request->input('import_mode', 'upsert');
        }

        if ($import instanceof ProductImport) {
            $import->selectImportSheets($this->getWorkbookSheetNames($file->getRealPath()));
        }
        if (method_exists($import, 'setWorkbookPath')) {
            // Diperlukan agar gambar tersemat / gambar dalam sel WPS terbaca.
            $import->setWorkbookPath($file->getRealPath());
        }

        Excel::import($import, $file);

        $successCount = $import->getImportedCount();
        $errorCount = $import->getFailedCount();
        $skippedCount = method_exists($import, 'getSkippedCount') ? (int) $import->getSkippedCount() : 0;
        $warnings = method_exists($import, 'getWarnings') ? $import->getWarnings() : [];
        $errors = $import->getErrors();

        // Hasil import SELALU dikembalikan sebagai JSON supaya UI bisa
        // menampilkan jumlah berhasil/gagal tanpa bergantung pada header
        // respons file (header tidak terbaca lintas-origin sehingga UI dulu
        // selalu menampilkan 0). File error disimpan sementara dan diunduh
        // lewat tautan terpisah.
        $errorFile = null;

        if ($errorCount > 0 && $errors !== []) {
            $errorFile = $this->storeErrorFile($module, $config['label'], $errors);
        }

        return response()->json([
            'success' => true,
            'message' => $errorCount > 0
                ? "Import selesai: {$successCount} baris berhasil, {$errorCount} baris gagal."
                : 'Import selesai.',
            'data' => [
                'total_rows' => $successCount + $errorCount + $skippedCount,
                'success_count' => $successCount,
                'error_count' => $errorCount,
                'skipped_count' => $skippedCount,
                'error_file' => $errorFile,
                'errors' => $this->summarizeErrors($errors),
                'warnings' => array_map(fn (array $warning): array => ['message' => $warning['message']], $warnings),
            ],
        ]);
    }

    public function preview(Request $request, string $module): JsonResponse
    {
        $config = $this->getModuleConfig($module);
        $fileRule = 'required|file|mimes:xlsx,xls'.($module === 'product' ? '|max:20480' : '');

        $request->validate([
            'file' => $fileRule,
            'import_mode' => 'nullable|string|in:create,update,upsert,skip',
        ]);

        $file = $request->file('file');
        $importMode = $request->input('import_mode', 'upsert');

        if ($module === 'product') {
            $import = new ProductImport;
            $sheetNames = $import->selectImportSheets($this->getWorkbookSheetNames($file->getRealPath()));

            return $this->previewProduct($file->getRealPath(), $importMode, $sheetNames);
        }

        if ($module === 'category') {
            return $this->previewCategory($file->getRealPath(), $importMode);
        }

        if ($module === 'finance') {
            return $this->previewFinance($file->getRealPath(), $importMode);
        }

        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, false, true, true);

        if (empty($rows)) {
            return response()->json([
                'success' => false,
                'message' => 'File kosong atau tidak dapat dibaca.',
            ], 422);
        }

        $headers = array_shift($rows);
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $headers);

        $importClass = $config['import'];
        $import = new $importClass;

        $requiredColumns = $this->getRequiredColumns($import);
        $keyColumn = strtolower($import->uniqueKey());

        $missingHeaders = array_diff($requiredColumns, $headers);
        if (! empty($missingHeaders)) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom wajib hilang: '.implode(', ', $missingHeaders),
            ], 422);
        }

        $totalRows = 0;
        $validRows = 0;
        $invalidRows = 0;
        $previewRows = [];
        $seenKeys = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $data = [];
            $errors = [];

            // $headers memakai key kolom huruf (A, B, C, ...) karena
            // toArray(..., true). Konversi ke indeks angka dulu; sebelumnya
            // `$colIndex + 1` melempar TypeError "Unsupported operand types:
            // string + int" untuk semua modul selain product & category.
            foreach ($headers as $colIndex => $header) {
                $columnNumber = is_int($colIndex) ? $colIndex + 1 : Coordinate::columnIndexFromString((string) $colIndex);
                $data[$header] = $row[$colIndex] ?? $row[$columnNumber] ?? null;
            }

            // Template berisi 100 baris berformat yang masih kosong. Baris kosong
            // tidak boleh dihitung sebagai error (dulu: 99 baris kosong → 198 error).
            $hasValue = false;
            foreach ($data as $value) {
                if ($value !== null && trim((string) $value) !== '') {
                    $hasValue = true;
                    break;
                }
            }
            if (! $hasValue) {
                continue;
            }

            $totalRows++;

            $keyValue = trim((string) ($data[$keyColumn] ?? ''));
            if ($keyValue === '') {
                $errors[] = 'Kode unik wajib diisi';
            } elseif (isset($seenKeys[$keyValue])) {
                $errors[] = "Kode duplikat dalam file: {$keyValue}";
            } else {
                $seenKeys[$keyValue] = true;

                if ($importMode === 'create') {
                    $existing = $import->existingForKey($keyValue);
                    if ($existing) {
                        $errors[] = 'Kode sudah terdaftar';
                    }
                } elseif ($importMode === 'update') {
                    $existing = $import->existingForKey($keyValue);
                    if (! $existing) {
                        $errors[] = 'Kode tidak ditemukan';
                    }
                }
            }

            foreach ($requiredColumns as $required) {
                if (! isset($data[$required]) || trim((string) $data[$required]) === '') {
                    $errors[] = "Kolom {$required} wajib diisi";
                }
            }

            if (empty($errors)) {
                $validRows++;
            } else {
                $invalidRows++;
            }

            $previewRows[] = [
                'row' => $rowNumber,
                'data' => $data,
                'errors' => $errors,
                'valid' => empty($errors),
            ];
        }

        $canContinue = $invalidRows === 0;
        $requiresConfirmation = $invalidRows > 0 && $validRows > 0;

        return response()->json([
            'success' => true,
            'data' => [
                'total_rows' => $totalRows,
                'valid_rows' => $validRows,
                'invalid_rows' => $invalidRows,
                'requires_confirmation' => $requiresConfirmation,
                'can_continue' => $canContinue,
                'preview' => $previewRows,
            ],
        ]);
    }

    /**
     * Simpan file error import ke disk sementara lalu kembalikan tautan unduh.
     * Token acak dipakai sebagai nama file agar tidak bisa ditebak.
     */
    private function storeErrorFile(string $module, string $moduleLabel, array $errors): ?array
    {
        try {
            $directory = storage_path('app/import-errors');

            if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
                return null;
            }

            $this->pruneErrorFiles($directory);

            $token = Str::random(40);
            $filename = "{$module}-import-errors-".now()->format('Ymd-His').'.xlsx';
            $binary = Excel::raw(new ErrorExport($errors, $moduleLabel), \Maatwebsite\Excel\Excel::XLSX);

            file_put_contents($directory.DIRECTORY_SEPARATOR.$token.'.xlsx', $binary);
            file_put_contents($directory.DIRECTORY_SEPARATOR.$token.'.json', (string) json_encode(['filename' => $filename]));

            return [
                'token' => $token,
                'filename' => $filename,
                'row_count' => count($errors),
                'download_url' => url("/api/v1/excel/import-errors/{$token}"),
            ];
        } catch (\Throwable) {
            // Kegagalan menyimpan file error tidak boleh menggagalkan laporan
            // hasil import (jumlah berhasil/gagal tetap dikirim ke UI).
            return null;
        }
    }

    /** Ringkas daftar error importer jadi format seragam untuk UI. */
    private function summarizeErrors(array $errors, int $limit = 200): array
    {
        $summary = [];

        foreach ($errors as $error) {
            if (count($summary) >= $limit) {
                break;
            }

            $message = $error['error'] ?? null;

            if (! $message && isset($error['errors'])) {
                $message = is_array($error['errors']) ? implode('; ', array_map('strval', $error['errors'])) : (string) $error['errors'];
            }

            if (! $message && isset($error['attribute'])) {
                $message = 'Kolom '.(string) $error['attribute'].' tidak valid.';
            }

            $row = $error['row'] ?? null;

            $summary[] = [
                'row' => $row !== null ? (int) $row : null,
                'message' => (string) ($message ?: 'Baris gagal diproses.'),
            ];
        }

        return $summary;
    }

    /** Hapus file error import yang lebih tua dari 1 hari. */
    private function pruneErrorFiles(string $directory): void
    {
        $threshold = time() - 86400;

        foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
            if (is_file($path) && filemtime($path) < $threshold) {
                @unlink($path);
            }
        }
    }

    public function importErrors(string $token): BinaryFileResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1, 404);

        $directory = storage_path('app/import-errors');
        $path = $directory.DIRECTORY_SEPARATOR.$token.'.xlsx';

        abort_unless(is_file($path), 404, 'File error import tidak ditemukan atau sudah kedaluwarsa.');

        $metaPath = $directory.DIRECTORY_SEPARATOR.$token.'.json';
        $meta = is_file($metaPath) ? json_decode((string) file_get_contents($metaPath), true) : null;
        $filename = is_array($meta) && ! empty($meta['filename']) ? (string) $meta['filename'] : 'import-errors.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function getModuleConfig(string $module): array
    {
        if (! isset(self::MODULES[$module])) {
            abort(404, "Modul {$module} tidak ditemukan");
        }

        return self::MODULES[$module];
    }

    private function getFilteredCollection(string $module, array $ids, array $filters): ?Collection
    {
        // Tanpa filter, biarkan kelas export memakai query bawaannya
        // (masing-masing punya default collection() sendiri).
        if (empty($ids) && empty($filters)) {
            return null;
        }

        $config = $this->getModuleConfig($module);

        // Pelanggan memakai id baris `seller_customers` (bukan id users),
        // sehingga filter tidak boleh memakai model User.
        if ($module === 'customer') {
            $rows = (new CustomerExport)->collection();
            $wanted = array_map('strval', $ids);

            if ($wanted !== []) {
                $rows = $rows->filter(fn ($row): bool => in_array((string) ($row->id ?? ''), $wanted, true))->values();
            }

            return $rows;
        }

        $importClass = $config['import'];
        $import = new $importClass;

        $model = new ($import->model())();
        $query = $model->newQuery();

        if (! empty($ids)) {
            // `ids` dari UI selalu primary key baris, bukan kode unik import
            // (email, code, sku, order_number, ...). Memakai
            // databaseKeyColumn() membuat export terpilih kosong untuk modul
            // yang kunci impornya bukan id.
            $query->whereIn($model->getKeyName(), $ids);
        }

        foreach ($filters as $column => $value) {
            if (! is_string($column) || $value === null || $value === '') {
                continue;
            }

            if (! Schema::hasColumn($model->getTable(), $column)) {
                continue;
            }

            if (is_array($value)) {
                $query->whereIn($column, $value);
            } else {
                $query->where($column, $value);
            }
        }

        $eager = $config['eager'] ?? [];
        if (! empty($eager)) {
            $query->with($eager);
        }

        return $query->get();
    }

    private function splitSemicolonValues(mixed $value): array
    {
        $value = trim((string) $value);

        return $value === '' ? [] : array_map('trim', explode(';', $value));
    }

    private function getWorkbookSheetNames(string $path): array
    {
        return IOFactory::createReaderForFile($path)->listWorksheetNames($path);
    }

    private function previewProduct(string $path, string $importMode, array $sheetNames): JsonResponse
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setLoadSheetsOnly($sheetNames);
        $spreadsheet = $reader->load($path);
        $service = app(CategoryTreeService::class);

        $productSheet = $spreadsheet->getSheetByName('template_impor')
            ?? $spreadsheet->getSheetByName('template_produk_umum')
            ?? $spreadsheet->getSheetByName('template_produk')
            ?? $spreadsheet->getSheetByName('produk')
            ?? $spreadsheet->getSheet(0);
        $bomSheet = $spreadsheet->getSheetByName('template_resep_hpp')
            ?? $spreadsheet->getSheetByName('template_hpp')
            ?? $spreadsheet->getSheetByName('template_bahan_baku')
            ?? $spreadsheet->getSheetByName('bahan_baku');

        $productRows = $productSheet->toArray(null, true, true, false);
        $headers = array_map(fn ($value): string => strtolower(trim((string) $value)), array_shift($productRows) ?? []);

        $requiredColumns = ['nama_produk', 'kode_sku_varian'];
        $missingHeaders = array_diff($requiredColumns, $headers);
        if ($missingHeaders !== []) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom wajib hilang: '.implode(', ', $missingHeaders),
            ], 422);
        }

        // Kategori boleh format ringkas (satu kolom "kategori") atau format lama
        // (kategori_level_1..3). Salah satu wajib ada.
        if (! in_array('kategori', $headers, true) && ! in_array('kategori_level_1', $headers, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom wajib hilang: kategori',
            ], 422);
        }

        $previewRows = [];
        $validRows = 0;
        $invalidRows = 0;
        $seenSkus = [];

        foreach ($productRows as $index => $row) {
            $rowNumber = $index + 2;
            $data = [];
            foreach ($headers as $columnIndex => $header) {
                $data[$header] = $row[$columnIndex] ?? null;
            }

            if (trim(implode('', array_map(fn ($value): string => (string) $value, $data))) === '') {
                continue;
            }

            $errors = [];
            $name = trim((string) ($data['nama_produk'] ?? ''));
            $sku = trim((string) ($data['kode_sku_varian'] ?? ''));

            if ($name === '') {
                $errors[] = "Baris {$rowNumber}: nama_produk wajib diisi.";
            }
            foreach ([
                'nama_produk' => 255,
                'kode_sku_varian' => 100,
                'nama_varian' => 255,
                'brand' => 100,
                'unit' => 30,
            ] as $column => $maxLength) {
                if (mb_strlen(trim((string) ($data[$column] ?? ''))) > $maxLength) {
                    $errors[] = "Baris {$rowNumber}: {$column} maksimal {$maxLength} karakter.";
                }
            }

            $single = trim((string) ($data['kategori'] ?? ''));
            if ($single !== '') {
                if (! $service->findByName($single)) {
                    $errors[] = "Baris {$rowNumber}: Kategori '{$single}' tidak ditemukan di database.";
                }
            } else {
                $levels = $service->levelsFromRow($data);
                if ($levels[0] === '') {
                    $errors[] = "Baris {$rowNumber}: kategori wajib diisi.";
                } elseif ($levels[2] !== '' && $levels[1] === '') {
                    $errors[] = "Baris {$rowNumber}: kategori_level_3 diisi tetapi kategori_level_2 kosong.";
                } elseif (! $service->findPath($levels)) {
                    $errors[] = "Baris {$rowNumber}: Kombinasi kategori '".implode(' > ', array_filter($levels))."' tidak ditemukan di database.";
                }
            }

            $nameKey = strtolower($name);
            $product = $name === ''
                ? null
                : DB::table('products')->whereRaw('LOWER(TRIM(name)) = ?', [$nameKey])->first(['id']);
            if ($importMode === 'create' && $product) {
                $errors[] = "Baris {$rowNumber}: produk dengan nama {$name} sudah terdaftar.";
            }
            if ($importMode === 'update' && ! $product) {
                $errors[] = "Baris {$rowNumber}: produk dengan nama {$name} tidak ditemukan.";
            }

            if ($sku !== '') {
                $skuKey = strtolower($sku);
                $existingSku = ProductVariantModel::query()
                    ->whereRaw('LOWER(TRIM(sku)) = ?', [$skuKey])
                    ->first();

                if (isset($seenSkus[$skuKey]) && $seenSkus[$skuKey] !== $nameKey) {
                    $errors[] = "Baris {$rowNumber}: SKU varian {$sku} digunakan oleh lebih dari satu produk dalam file.";
                } else {
                    $seenSkus[$skuKey] = $nameKey;
                }

                if ($importMode === 'create' && $existingSku) {
                    $errors[] = "Baris {$rowNumber}: SKU varian {$sku} sudah terdaftar.";
                }
                if ($importMode === 'update' && ! $existingSku) {
                    $errors[] = "Baris {$rowNumber}: SKU varian {$sku} tidak ditemukan.";
                } elseif ($existingSku && $product
                    && (int) $existingSku->product_id !== (int) $product->id) {
                    $errors[] = "Baris {$rowNumber}: SKU varian {$sku} bukan milik produk {$name}.";
                }
            }

            foreach (['harga', 'harga_normal', 'harga_promo'] as $priceColumn) {
                if (($data[$priceColumn] ?? '') !== ''
                    && (! is_numeric($data[$priceColumn]) || (float) $data[$priceColumn] < 0)) {
                    $errors[] = "Baris {$rowNumber}: {$priceColumn} harus berupa angka nol atau lebih.";
                }
            }
            foreach (['biaya_tenaga_kerja', 'biaya_overhead', 'biaya_lain', 'margin_persen'] as $costColumn) {
                if (($data[$costColumn] ?? '') !== ''
                    && (! is_numeric($data[$costColumn]) || (float) $data[$costColumn] < 0)) {
                    $errors[] = "Baris {$rowNumber}: {$costColumn} harus berupa angka nol atau lebih.";
                }
            }
            if (($data['hasil_jadi'] ?? '') !== ''
                && (! is_numeric($data['hasil_jadi']) || (float) $data['hasil_jadi'] <= 0)) {
                $errors[] = "Baris {$rowNumber}: hasil_jadi harus berupa angka lebih besar dari 0.";
            }
            foreach (['aktif', 'terapkan_harga_saran', 'hapus_hpp'] as $booleanColumn) {
                if (($data[$booleanColumn] ?? '') !== ''
                    && ! in_array(strtolower(trim((string) $data[$booleanColumn])), ['ya', 'tidak', 'true', 'false', '1', '0'], true)) {
                    $errors[] = "Baris {$rowNumber}: {$booleanColumn} hanya boleh berisi ya/tidak, true/false, atau 1/0.";
                }
            }

            foreach (['stok_tersedia', 'stok_po', 'stok_minimum', 'maks_pesanan'] as $stockColumn) {
                if (($data[$stockColumn] ?? '') === '') {
                    continue;
                }

                $minimum = $stockColumn === 'maks_pesanan' ? 1 : 0;
                if (! is_numeric($data[$stockColumn])
                    || (float) $data[$stockColumn] < $minimum
                    || floor((float) $data[$stockColumn]) !== (float) $data[$stockColumn]) {
                    $errors[] = "Baris {$rowNumber}: {$stockColumn} harus berupa bilangan bulat minimal {$minimum}.";
                }
            }

            foreach (['atribut_produk', 'atribut_varian'] as $attributeColumn) {
                $attributeText = trim((string) ($data[$attributeColumn] ?? ''));
                if ($attributeText === '') {
                    continue;
                }

                $attributeNames = [];
                foreach (preg_split('/\s*,\s*/', $attributeText) ?: [] as $attributeSegment) {
                    if (! str_contains($attributeSegment, ':')) {
                        $errors[] = "Baris {$rowNumber}: format {$attributeColumn} harus nama:nilai.";
                        break;
                    }
                    [$attributeName, $attributeValue] = explode(':', $attributeSegment, 2);
                    $attributeName = strtolower(trim($attributeName));
                    if ($attributeName === '' || trim($attributeValue) === '') {
                        $errors[] = "Baris {$rowNumber}: nama dan nilai pada {$attributeColumn} wajib diisi.";
                        break;
                    }
                    if (isset($attributeNames[$attributeName])) {
                        $errors[] = "Baris {$rowNumber}: atribut {$attributeName} dicantumkan lebih dari sekali.";
                        break;
                    }
                    $attributeNames[$attributeName] = true;
                }
            }

            $materialCodes = $this->splitSemicolonValues($data['kode_bahan'] ?? '');
            $quantities = $this->splitSemicolonValues($data['qty_pakai'] ?? '');
            if ($materialCodes !== [] || $quantities !== []) {
                if (count($materialCodes) !== count($quantities)
                    || in_array('', $materialCodes, true)
                    || in_array('', $quantities, true)) {
                    $errors[] = "Baris {$rowNumber}: setiap kode_bahan harus memiliki qty_pakai yang berpasangan dan dipisahkan dengan titik koma (;).";
                } else {
                    foreach ($materialCodes as $materialIndex => $materialCode) {
                        if (! RawMaterialModel::query()->whereRaw('LOWER(TRIM(code)) = ?', [strtolower($materialCode)])->exists()) {
                            $errors[] = "Baris {$rowNumber}: Kode bahan {$materialCode} tidak ditemukan.";
                        }
                        if (! is_numeric($quantities[$materialIndex]) || (float) $quantities[$materialIndex] <= 0) {
                            $errors[] = "Baris {$rowNumber}: qty_pakai bahan {$materialCode} harus berupa angka lebih besar dari 0.";
                        }
                    }
                }
            }

            $hppMaterialCodes = $this->splitSemicolonValues($data['kode_bahan_hpp'] ?? '');
            $hppQuantities = $this->splitSemicolonValues($data['qty_hpp'] ?? '');
            if ($hppMaterialCodes !== [] || $hppQuantities !== []) {
                if (count($hppMaterialCodes) !== count($hppQuantities)
                    || in_array('', $hppMaterialCodes, true)
                    || in_array('', $hppQuantities, true)) {
                    $errors[] = "Baris {$rowNumber}: setiap kode_bahan_hpp harus memiliki qty_hpp yang berpasangan dan dipisahkan dengan titik koma (;).";
                } else {
                    foreach ($hppMaterialCodes as $materialIndex => $materialCode) {
                        if (! RawMaterialModel::query()
                            ->whereRaw('LOWER(TRIM(code)) = ?', [strtolower($materialCode)])
                            ->where('is_active', true)
                            ->exists()) {
                            $errors[] = "Baris {$rowNumber}: Bahan HPP {$materialCode} tidak ditemukan atau tidak aktif.";
                        }
                        if (! is_numeric($hppQuantities[$materialIndex]) || (float) $hppQuantities[$materialIndex] <= 0) {
                            $errors[] = "Baris {$rowNumber}: qty_hpp bahan {$materialCode} harus berupa angka lebih besar dari 0.";
                        }
                    }
                }
            }

            if ($errors === []) {
                $validRows++;
            } else {
                $invalidRows++;
            }

            $previewRows[] = ['row' => $rowNumber, 'data' => $data, 'errors' => $errors, 'valid' => $errors === []];
        }

        if ($bomSheet) {
            $bomRows = $bomSheet->toArray(null, true, true, false);
            $bomHeaders = array_map(fn ($value): string => strtolower(trim((string) $value)), array_shift($bomRows) ?? []);

            foreach ($bomRows as $index => $row) {
                $rowNumber = $index + 2;
                $data = [];
                foreach ($bomHeaders as $columnIndex => $header) {
                    $data[$header] = $row[$columnIndex] ?? null;
                }

                if (trim(implode('', array_map(fn ($value): string => (string) $value, $data))) === '') {
                    continue;
                }

                $errors = [];
                $sku = trim((string) ($data['kode_sku_varian'] ?? ''));
                $materialCode = trim((string) ($data['kode_bahan'] ?? ''));
                $quantity = (float) ($data['qty_pakai'] ?? 0);

                $skuExists = isset($seenSkus[strtolower($sku)])
                    || ProductVariantModel::query()->whereRaw('LOWER(TRIM(sku)) = ?', [strtolower($sku)])->exists();

                if ($sku === '') {
                    $errors[] = "Baris {$rowNumber}: kode_sku_varian wajib diisi.";
                } elseif (! $skuExists) {
                    $errors[] = "Baris {$rowNumber}: Kode SKU varian {$sku} tidak ditemukan.";
                }

                if ($materialCode === '') {
                    $errors[] = "Baris {$rowNumber}: kode_bahan wajib diisi.";
                } elseif (! RawMaterialModel::query()->whereRaw('LOWER(TRIM(code)) = ?', [strtolower($materialCode)])->exists()) {
                    $errors[] = "Baris {$rowNumber}: Kode bahan {$materialCode} tidak ditemukan.";
                }

                if ($quantity <= 0) {
                    $errors[] = "Baris {$rowNumber}: qty_pakai harus lebih besar dari 0.";
                }

                if ($errors === []) {
                    $validRows++;
                } else {
                    $invalidRows++;
                }

                $previewRows[] = ['row' => $rowNumber, 'data' => $data, 'errors' => $errors, 'valid' => $errors === []];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'total_rows' => $validRows + $invalidRows,
                'valid_rows' => $validRows,
                'invalid_rows' => $invalidRows,
                'requires_confirmation' => $invalidRows > 0 && $validRows > 0,
                'can_continue' => $invalidRows === 0,
                'preview' => $previewRows,
            ],
        ]);
    }

    /**
     * Pratinjau import keuangan.
     *
     * Satu sheet berisi dua jenis baris (kolom `jenis_data`): transaksi dan
     * pembayaran/cicilan. Baris pembayaran divalidasi terhadap sisa tagihan,
     * termasuk transaksi baru yang ditulis di file yang sama dan angsuran
     * sebelumnya pada file itu, sehingga urutan baris tidak jadi masalah.
     */
    private function previewFinance(string $path, string $importMode): JsonResponse
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $rows = $sheet->toArray(null, false, true, true);

        if (empty($rows)) {
            return response()->json(['success' => false, 'message' => 'File kosong atau tidak dapat dibaca.'], 422);
        }

        $headers = array_map(fn ($header) => strtolower(trim((string) $header)), array_shift($rows));
        $missing = array_diff(['kode_keuangan', 'jumlah'], $headers);
        if ($missing !== []) {
            return response()->json(['success' => false, 'message' => 'Kolom wajib hilang: '.implode(', ', $missing)], 422);
        }

        $entries = [];
        foreach ($rows as $index => $row) {
            $data = [];
            foreach ($headers as $columnIndex => $header) {
                $columnNumber = is_int($columnIndex) ? $columnIndex + 1 : Coordinate::columnIndexFromString((string) $columnIndex);
                $data[$header] = $row[$columnIndex] ?? $row[$columnNumber] ?? null;
            }

            if (trim(implode('', array_map(fn ($value) => (string) $value, $data))) === '') {
                continue;
            }

            $entries[] = ['row' => $index + 2, 'data' => $data];
        }

        // Transaksi di file yang sama (belum ada di database) dipakai untuk
        // memvalidasi baris pembayaran yang merujuk kodenya.
        $pendingTransactions = [];
        foreach ($entries as $entry) {
            if ($this->isFinancePaymentRow($entry['data'])) {
                continue;
            }

            $code = strtolower(trim((string) ($entry['data']['kode_keuangan'] ?? '')));
            if ($code === '') {
                continue;
            }

            $pendingTransactions[$code] = [
                'type' => strtolower(trim((string) ($entry['data']['tipe'] ?? 'expense'))) ?: 'expense',
                'amount' => (float) ($entry['data']['jumlah'] ?? 0),
                'paid' => (float) ($entry['data']['terbayar'] ?? 0),
            ];
        }

        $previewRows = [];
        $valid = 0;
        $invalid = 0;
        $seenCodes = [];
        $remaining = [];

        foreach ($entries as $entry) {
            $data = $entry['data'];
            $code = strtolower(trim((string) ($data['kode_keuangan'] ?? '')));

            $errors = $this->isFinancePaymentRow($data)
                ? $this->previewFinancePaymentErrors($code, $data, $pendingTransactions, $remaining)
                : $this->previewFinanceTransactionErrors($code, $data, $importMode, $seenCodes);

            if ($errors === []) {
                $valid++;
            } else {
                $invalid++;
            }

            $previewRows[] = [
                'row' => $entry['row'],
                'sheet' => $sheet->getTitle(),
                'data' => $data,
                'errors' => $errors,
                'valid' => $errors === [],
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'total_rows' => $valid + $invalid,
                'valid_rows' => $valid,
                'invalid_rows' => $invalid,
                'requires_confirmation' => $invalid > 0 && $valid > 0,
                'can_continue' => $invalid === 0,
                'preview' => $previewRows,
            ],
        ]);
    }

    private function isFinancePaymentRow(array $data): bool
    {
        $kind = strtolower(trim((string) ($data['jenis_data'] ?? '')));

        return in_array($kind, FinanceTemplateExport::PAYMENT_ROW_TYPES, true);
    }

    /** @param  array<string, bool>  $seenCodes */
    private function previewFinanceTransactionErrors(string $code, array $data, string $importMode, array &$seenCodes): array
    {
        $errors = [];

        if ($code === '') {
            $errors[] = 'Kode keuangan wajib diisi.';
        } elseif (isset($seenCodes[$code])) {
            $errors[] = "Kode duplikat dalam file: {$code}";
        } else {
            $seenCodes[$code] = true;
            $exists = DB::table('financial_transactions')->whereRaw('LOWER(TRIM(reference_number)) = ?', [$code])->exists();

            if ($importMode === 'create' && $exists) {
                $errors[] = 'Kode sudah terdaftar.';
            }
            if ($importMode === 'update' && ! $exists) {
                $errors[] = 'Kode tidak ditemukan.';
            }
        }

        if (trim((string) ($data['judul'] ?? '')) === '') {
            $errors[] = 'Judul wajib diisi untuk baris transaksi.';
        }

        if (! is_numeric($data['jumlah'] ?? null) || (float) ($data['jumlah'] ?? 0) <= 0) {
            $errors[] = 'Jumlah harus angka lebih besar dari 0.';
        }

        return $errors;
    }

    /**
     * @param  array<string, array{type: string, amount: float, paid: float}>  $pendingTransactions
     * @param  array<string, float>  $remaining
     */
    private function previewFinancePaymentErrors(string $code, array $data, array $pendingTransactions, array &$remaining): array
    {
        if ($code === '') {
            return ['Kode keuangan transaksi wajib diisi untuk baris pembayaran.'];
        }

        $transaction = DB::table('financial_transactions')
            ->whereRaw('LOWER(TRIM(reference_number)) = ?', [$code])
            ->first(['type', 'amount', 'paid_amount']);

        $resolved = $transaction
            ? ['type' => (string) $transaction->type, 'amount' => (float) $transaction->amount, 'paid' => (float) $transaction->paid_amount]
            : ($pendingTransactions[$code] ?? null);

        if ($resolved === null) {
            return ["Transaksi '{$code}' tidak ditemukan."];
        }

        if (! in_array($resolved['type'], ['payable', 'receivable'], true)) {
            return ["Transaksi '{$code}' bukan hutang/piutang."];
        }

        $remaining[$code] ??= max(0, $resolved['amount'] - $resolved['paid']);
        $amount = (float) ($data['jumlah'] ?? 0);

        if ($remaining[$code] <= 0) {
            return ["Transaksi '{$code}' sudah lunas."];
        }

        if (! is_numeric($data['jumlah'] ?? null) || $amount <= 0) {
            return ['Jumlah pembayaran harus angka lebih besar dari 0.'];
        }

        if ($amount > $remaining[$code] + 0.001) {
            return ['Jumlah melebihi sisa tagihan ('.number_format($remaining[$code], 0, ',', '.').').'];
        }

        $remaining[$code] -= $amount;

        return [];
    }


    private function previewCategory(string $path, string $importMode): JsonResponse
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheet(0);
        $rows = $sheet->toArray(null, true, true, false);
        $headers = array_map(fn ($value): string => strtolower(trim((string) $value)), array_shift($rows) ?? []);

        $requiredColumns = ['kategori_level_1'];
        $missingHeaders = array_diff($requiredColumns, $headers);
        if ($missingHeaders !== []) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom wajib hilang: '.implode(', ', $missingHeaders),
            ], 422);
        }

        $service = app(CategoryTreeService::class);
        $validRows = 0;
        $invalidRows = 0;
        $previewRows = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $data = [];
            foreach ($headers as $columnIndex => $header) {
                $data[$header] = $row[$columnIndex] ?? null;
            }

            $levels = $service->levelsFromRow($data);
            if (implode('', $levels) === '') {
                continue;
            }

            $errors = [];
            if ($levels[0] === '') {
                $errors[] = "Baris {$rowNumber}: kategori_level_1 wajib diisi.";
            }
            if ($levels[2] !== '' && $levels[1] === '') {
                $errors[] = "Baris {$rowNumber}: kategori_level_3 diisi tetapi kategori_level_2 kosong.";
            }

            if ($errors === []) {
                $validRows++;
            } else {
                $invalidRows++;
            }

            $previewRows[] = ['row' => $rowNumber, 'data' => $data, 'errors' => $errors, 'valid' => $errors === []];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'total_rows' => $validRows + $invalidRows,
                'valid_rows' => $validRows,
                'invalid_rows' => $invalidRows,
                'requires_confirmation' => false,
                'can_continue' => $invalidRows === 0,
                'preview' => $previewRows,
            ],
        ]);
    }

    private function getRequiredColumns($import): array
    {
        $rules = $import->rules();
        $required = [];

        foreach ($rules as $field => $rule) {
            if (is_string($rule)) {
                $ruleParts = explode('|', $rule);
                if (in_array('required', $ruleParts)) {
                    $required[] = strtolower($field);
                }
            } elseif (is_array($rule)) {
                if (in_array('required', $rule)) {
                    $required[] = strtolower($field);
                }
            }
        }

        return $required;
    }

    public function bulkDelete(Request $request, string $module): JsonResponse
    {
        $config = $this->getModuleConfig($module);

        $request->validate([
            'ids' => 'required|array|min:1',
            // ID baris bisa integer (produk, kategori) atau UUID (pengguna),
            // jadi jangan dipaksa integer.
            'ids.*' => 'required',
        ]);

        $ids = $request->input('ids');

        // Pelanggan: hapus baris pelanggan (dan akun buyer tanpa riwayat)
        // melalui service agar invarian user ↔ pelanggan tetap terjaga.
        if ($module === 'customer') {
            $service = app(\App\Domains\Seller\Customers\Application\Services\CustomerService::class);
            $deleted = 0;

            foreach ($ids as $id) {
                if ($service->delete((string) $id)) {
                    $deleted++;
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Data berhasil dihapus.',
                'data' => ['deleted_count' => $deleted],
            ]);
        }

        $modelClass = $config['import'];
        $import = new $modelClass;
        $model = $import->modelInstance();
        $table = $model->getTable();
        // Sama seperti export terpilih: ids adalah primary key baris, bukan
        // kunci unik import (mis. users.email atau orders.order_number).
        $keyColumn = $model->getKeyName();

        // Kategori: hapus induk berarti ikut menghapus seluruh turunannya,
        // supaya tidak ada kategori yatim setelah bulk delete.
        if ($module === 'category') {
            $all = array_map('strval', $ids);
            $queue = $all;

            while ($queue !== []) {
                $current = array_pop($queue);
                $children = DB::table($table)
                    ->where('parent_id', $current)
                    ->pluck('id')
                    ->map(fn ($value) => (string) $value)
                    ->all();

                foreach ($children as $child) {
                    if (! in_array($child, $all, true)) {
                        $all[] = $child;
                        $queue[] = $child;
                    }
                }
            }

            $ids = $all;
        }

        if ($module === 'schedule') {
            // Baris hasil pengulangan tidak punya parent di daftar pilihan UI,
            // jadi ikut dihapus bersama jadwal induknya.
            DB::table($table)->whereIn('recurrence_parent_id', $ids)->delete();
        }

        $deleted = DB::table($table)->whereIn($keyColumn, $ids)->delete();

        if ($module === 'category' && $deleted > 0) {
            // Bulk delete tidak lewat repository, jadi cache tree dibersihkan manual.
            \App\Domains\Catalog\Category\Infrastructure\Persistence\Repositories\EloquentCategoryRepository::forgetTreeCache();
        }

        return response()->json([
            'success' => true,
            'message' => 'Data berhasil dihapus.',
            'data' => [
                'deleted_count' => $deleted,
            ],
        ]);
    }
}
