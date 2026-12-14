<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Application\Services;

use App\Domains\Seller\Customers\Domain\Repositories\CustomerRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis pelanggan & keterkaitannya dengan akun user.
 *
 * Mode akun saat membuat pelanggan (`account`):
 *  - auto   : tautkan ke user buyer bila email sudah terdaftar, selain itu
 *             buat akun buyer baru (perilaku default),
 *  - create : paksa membuat akun buyer baru,
 *  - link   : wajib menautkan ke akun buyer yang sudah ada,
 *  - none   : pelanggan berdiri sendiri tanpa akun user.
 */
final class CustomerService
{
    public function __construct(
        private readonly CustomerRepositoryInterface $repository,
        private readonly CustomerRecordProvisioner $provisioner,
    ) {}

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $paginator = $this->repository->paginate($filters, $perPage);
        $items = $paginator->items();

        // Buyer yang bertransaksi lewat jalur lama bisa belum punya baris
        // pelanggan. Baris tersebut dibuat saat baca agar setiap baris punya
        // identitas (id) yang bisa diubah/dihapus.
        foreach ($items as $index => $row) {
            if ($row->id === null && is_string($row->user_id) && $row->user_id !== '') {
                if ($this->provisioner->ensureForBuyerIfEligible($row->user_id)) {
                    $fresh = $this->repository->find($row->user_id);

                    if ($fresh !== null) {
                        $items[$index] = $fresh;
                    }
                }
            }
        }

        $paginator->setCollection(collect($items));

        $this->attachAuditNames($paginator->items());

        return $paginator;
    }

    public function find(string $identifier): ?object
    {
        return $this->repository->find($identifier);
    }

    public function create(array $data): object
    {
        $email = $this->provisioner->normalizeEmail((string) ($data['email'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        $mode = $this->resolveMode($data['account'] ?? null);
        $contact = $this->contactPayload($data);

        if ($email === '' && $mode !== 'none') {
            throw ValidationException::withMessages(['email' => 'Email pelanggan wajib diisi.']);
        }

        if ($email !== '' && $this->customerEmailExists($email)) {
            throw ValidationException::withMessages(['email' => 'Email ini sudah terdaftar sebagai pelanggan.']);
        }

        $user = $email !== '' ? $this->provisioner->findAnyUserByEmail($email) : null;

        if ($user !== null && $user->deleted_at !== null) {
            // Akun pernah dihapus (soft delete) tetapi emailnya masih menempati
            // unique index `users.email`; pulihkan agar pelanggan bisa ditautkan.
            DB::table('users')->where('id', $user->id)->update([
                'deleted_at' => null,
                'is_active' => true,
                'updated_at' => now(),
            ]);
            $user = $this->provisioner->findAnyUserByEmail($email);
        }

        if ($user !== null) {
            return $this->createForExistingUser($user, $name, $email, $data, $contact, $mode);
        }

        if ($mode === 'link') {
            throw ValidationException::withMessages([
                'email' => 'Akun buyer dengan email tersebut tidak ditemukan. Pilih opsi buat akun atau pelanggan tanpa akun.',
            ]);
        }

        if ($mode === 'none') {
            return $this->createStandalone($name, $email, $data, $contact);
        }

        return $this->createWithNewBuyer($name, $email, $data, $contact);
    }

    public function update(string $identifier, array $data): ?object
    {
        $row = $this->repository->find($identifier);

        if ($row === null || $row->id === null) {
            return null;
        }

        $customerId = (int) $row->id;
        $userId = is_string($row->user_id) && $row->user_id !== '' ? $row->user_id : null;
        $email = array_key_exists('email', $data)
            ? $this->provisioner->normalizeEmail((string) $data['email'])
            : (string) $row->email;

        if ($email === '' && $userId !== null) {
            throw ValidationException::withMessages(['email' => 'Email pelanggan wajib diisi.']);
        }

        if ($email !== '' && $this->customerEmailExists($email, $customerId)) {
            throw ValidationException::withMessages(['email' => 'Email ini sudah dipakai pelanggan lain.']);
        }

        $contact = $this->contactPayload($data);

        if ($userId !== null) {
            $this->updateLinkedUser($userId, $data, $email);
            $this->provisioner->ensureForBuyer($userId, $data['name'] ?? null, $data['code'] ?? null, $data['note'] ?? null, $contact);

            return $this->repository->find($userId);
        }

        // Pelanggan mandiri: email yang kini cocok dengan user buyer otomatis
        // ditautkan (email = kunci relasi). Email milik user non-buyer ditolak
        // karena user non-buyer tidak boleh memiliki data pelanggan.
        $emailOwner = $email !== '' ? $this->provisioner->findAnyUserByEmail($email) : null;

        if ($emailOwner !== null && ! $this->provisioner->isBuyer((string) $emailOwner->id)) {
            throw ValidationException::withMessages([
                'email' => 'Email ini milik akun non-buyer. User non-buyer tidak boleh memiliki data pelanggan.',
            ]);
        }

        $buyer = $email !== '' ? $this->provisioner->findBuyerByEmail($email) : null;

        if ($buyer !== null) {
            $buyerId = (string) $buyer->id;
            $existingRow = $this->provisioner->findRowByUserId($buyerId);

            if ($existingRow !== null && (int) $existingRow->id !== $customerId) {
                throw ValidationException::withMessages([
                    'email' => 'Akun buyer tersebut sudah memiliki data pelanggan lain.',
                ]);
            }

            // Tautkan baris pelanggan yang sedang diubah ke akun buyer ini
            // (bukan membuat baris kedua).
            $this->repository->updateRow($customerId, ['email' => $email]);
            $this->updateLinkedUser($buyerId, $data, $email);
            $this->provisioner->ensureForBuyer($buyerId, $data['name'] ?? null, $data['code'] ?? null, $data['note'] ?? null, $contact);

            return $this->repository->find($buyerId);
        }

        $this->repository->updateRow($customerId, [
            'email' => $email !== '' ? $email : null,
            ...$this->rowPayload($data),
            ...$contact,
        ]);

        return $this->repository->find((string) $customerId);
    }

    public function delete(string $identifier): bool
    {
        $row = $this->repository->find($identifier);

        if ($row === null || $row->id === null) {
            return false;
        }

        $userId = is_string($row->user_id) && $row->user_id !== '' ? $row->user_id : null;

        $deleted = $this->repository->deleteRow((int) $row->id);

        // Akun buyer yang tidak punya riwayat transaksi ikut dihapus (soft),
        // sedangkan akun dengan transaksi dibiarkan agar riwayat tetap utuh.
        if ($deleted && $userId !== null && ! $this->repository->userHasOrders($userId)) {
            $this->repository->softDeleteUser($userId);
        }

        return $deleted;
    }

    private function createForExistingUser(object $user, string $name, string $email, array $data, array $contact, string $mode): object
    {
        $userId = (string) $user->id;

        if ($mode === 'none') {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah dipakai akun user. Tautkan pelanggan ke akun tersebut atau gunakan email lain.',
            ]);
        }

        if (! $this->provisioner->isBuyer($userId)) {
            throw ValidationException::withMessages([
                'email' => 'Email terdaftar sebagai akun non-buyer. User non-buyer tidak boleh memiliki data pelanggan.',
            ]);
        }

        $updates = ['updated_at' => now()];

        if ($name !== '') {
            $updates['name'] = $name;
        }

        if (array_key_exists('avatar', $data)) {
            $updates['avatar'] = $data['avatar'];
        }

        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = (bool) $data['is_active'];
        }

        DB::table('users')->where('id', $userId)->update($updates);

        $this->provisioner->ensureForBuyer($userId, $name, $data['code'] ?? null, $data['note'] ?? null, $contact);

        return $this->repository->find($userId);
    }

    private function createStandalone(string $name, string $email, array $data, array $contact): object
    {
        $customerId = $this->repository->createStandalone([
            'name' => $name,
            'email' => $email !== '' ? $email : null,
            ...$this->rowPayload($data),
            ...$contact,
        ]);

        return $this->repository->find((string) $customerId);
    }

    private function createWithNewBuyer(string $name, string $email, array $data, array $contact): object
    {
        $userId = (string) Str::uuid();
        $now = now();
        $actorId = auth()->id();

        DB::table('users')->insert([
            'id' => $userId,
            'email' => $email,
            'password' => null,
            'has_set_password' => false,
            'name' => $name !== '' ? $name : (Str::before($email, '@') ?: 'Pelanggan'),
            'avatar' => $data['avatar'] ?? null,
            'is_email_verified' => false,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_by' => $actorId,
            'updated_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->provisioner->assignBuyerRole($userId);
        $this->provisioner->ensureForBuyer($userId, $name, $data['code'] ?? null, $data['note'] ?? null, $contact);

        return $this->repository->find($userId);
    }

    private function updateLinkedUser(string $userId, array $data, string $email): void
    {
        $updates = [];

        if (array_key_exists('name', $data)) {
            $updates['name'] = trim((string) $data['name']);
        }

        if (array_key_exists('email', $data)) {
            $taken = DB::table('users')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('id', '!=', $userId)
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages(['email' => 'Email sudah dipakai akun pengguna lain.']);
            }

            $updates['email'] = $email;
        }

        if (array_key_exists('avatar', $data)) {
            $updates['avatar'] = $data['avatar'];
        }

        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = (bool) $data['is_active'];
        }

        if ($updates === []) {
            return;
        }

        $updates['updated_at'] = now();

        DB::table('users')->where('id', $userId)->update($updates);
    }

    private function resolveMode(mixed $mode): string
    {
        $mode = strtolower(trim((string) $mode));

        return in_array($mode, ['auto', 'create', 'link', 'none'], true) ? $mode : 'auto';
    }

    /**
     * Kolom yang hanya dimiliki baris pelanggan (bukan tabel users).
     *
     * @return array<string, mixed>
     */
    private function rowPayload(array $data): array
    {
        $payload = [];

        if (array_key_exists('name', $data)) {
            $payload['name'] = trim((string) $data['name']);
        }

        foreach (['avatar', 'note'] as $column) {
            if (array_key_exists($column, $data)) {
                $payload[$column] = $data[$column];
            }
        }

        if (is_string($data['code'] ?? null) && trim((string) $data['code']) !== '') {
            $payload['code'] = trim((string) $data['code']);
        }

        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = (bool) $data['is_active'];
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function contactPayload(array $data): array
    {
        $payload = [];

        foreach (['phone_number', 'address'] as $column) {
            if (array_key_exists($column, $data) && $data[$column] !== null) {
                $payload[$column] = $data[$column];
            }
        }

        return $payload;
    }

    private function customerEmailExists(string $email, ?int $exceptCustomerId = null): bool
    {
        return DB::table('seller_customers')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->when($exceptCustomerId !== null, fn ($query) => $query->where('id', '!=', $exceptCustomerId))
            ->exists();
    }

    private function attachAuditNames(array $rows): void
    {
        $ids = [];

        foreach ($rows as $row) {
            foreach (['customer_created_by', 'customer_updated_by'] as $column) {
                $value = $row->{$column} ?? null;

                if (is_string($value) && $value !== '') {
                    $ids[$value] = $value;
                }
            }
        }

        $names = $ids === []
            ? []
            : DB::table('users')->whereIn('id', array_values($ids))->pluck('name', 'id')->all();

        foreach ($rows as $row) {
            $row->audit_user_names = $names;
        }
    }
}
