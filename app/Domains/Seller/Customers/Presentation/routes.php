<?php

declare(strict_types=1);

use App\Domains\Seller\Customers\Presentation\Http\Controllers\CustomerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pelanggan (admin panel)
|--------------------------------------------------------------------------
| Semua operasi upsert pelanggan berada di bawah prefix `seller/customers`
| dan hanya memakai CustomerController. Tidak ada redirect/route yang
| mengarah ke modul pengguna (identity/users), sehingga membuka form
| tambah/ubah pelanggan tidak pernah berpindah ke halaman user.
|
| Parameter {customer} menerima id baris pelanggan (angka) atau id user
| buyer yang tertaut (UUID), sehingga tautan lama tetap berfungsi.
*/
Route::middleware(['auth:sanctum', 'active.user', 'verified.email', 'role:admin', 'permission:orders.view'])
    ->prefix('customers')
    ->group(function (): void {
        Route::get('/', [CustomerController::class, 'index']);
        Route::post('/', [CustomerController::class, 'store']);
        Route::get('{customer}', [CustomerController::class, 'show']);
        Route::patch('{customer}', [CustomerController::class, 'update']);
        Route::put('{customer}', [CustomerController::class, 'update']);
        Route::delete('{customer}', [CustomerController::class, 'destroy']);
    });
