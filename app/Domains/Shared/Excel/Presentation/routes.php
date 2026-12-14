<?php

declare(strict_types=1);

use App\Domains\Shared\Excel\Presentation\Http\Controllers\ExcelController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active.user', 'verified.email', 'active.role:admin'])
    ->prefix('excel')
    ->name('excel.')
    ->group(function (): void {
        // Unduhan file error import memakai token acak, bukan id modul, jadi
        // diletakkan sebelum route {module} agar tidak tertukar.
        Route::get('{module}/template', [ExcelController::class, 'template'])
            ->where('module', 'product|category|raw-material|customer|stock|sales|finance|user|voucher|promotion|schedule')
            ->name('template');

        Route::get('{module}/examples/{case}', [ExcelController::class, 'examples'])
            ->where('module', 'product|category|raw-material|customer|stock|sales|finance|user|voucher|promotion|schedule')
            ->where('case', 'default|umum|stok-hpp|stok-hpp-varian|hpp-produk|hpp-varian|hpp-keduanya|semua|keuangan|keuangan-bayar')
            ->name('examples');

        Route::post('{module}/export', [ExcelController::class, 'export'])
            ->where('module', 'product|category|raw-material|customer|stock|sales|finance|user|voucher|promotion|schedule')
            ->name('export');

        Route::post('{module}/import/preview', [ExcelController::class, 'preview'])
            ->where('module', 'product|category|raw-material|customer|stock|sales|finance|user|voucher|promotion|schedule')
            ->name('import.preview');

        Route::post('{module}/import', [ExcelController::class, 'import'])
            ->where('module', 'product|category|raw-material|customer|stock|sales|finance|user|voucher|promotion|schedule')
            ->name('import');

        Route::get('import-errors/{token}', [ExcelController::class, 'importErrors'])
            ->where('token', '[A-Za-z0-9]{40}')
            ->name('import.errors');

        Route::post('{module}/bulk-delete', [ExcelController::class, 'bulkDelete'])
            ->where('module', 'product|category|raw-material|customer|stock|sales|finance|user|voucher|promotion|schedule')
            ->name('bulk-delete');
    });