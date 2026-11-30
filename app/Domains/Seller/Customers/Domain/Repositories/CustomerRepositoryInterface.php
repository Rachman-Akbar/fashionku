<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Domain\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Akses data pelanggan.
 *
 * Identitas publik sebuah pelanggan adalah `seller_customers.id` supaya
 * pelanggan tanpa akun user tetap dapat diubah/dihapus. Untuk kompatibilitas,
 * pencarian juga menerima id user (UUID) milik pelanggan yang tertaut.
 */
interface CustomerRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function find(string $identifier): ?object;

    public function findUser(string $userId): ?object;

    public function createStandalone(array $data): int;

    public function updateRow(int $customerId, array $data): void;

    public function deleteRow(int $customerId): bool;

    public function softDeleteUser(string $userId): bool;

    public function userHasOrders(string $userId): bool;
}
