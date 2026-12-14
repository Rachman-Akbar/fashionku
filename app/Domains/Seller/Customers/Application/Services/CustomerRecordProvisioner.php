<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Application\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penjaga invarian data pelanggan:
 *
 * 1. Setiap user ber-role buyer mempunyai tepat satu baris `seller_customers`.
 * 2. User non-buyer (admin, staff, ...) TIDAK boleh mempunyai data pelanggan.
 *    Saat role berubah menjadi non-buyer, baris pelanggannya dilepas.
 * 3. Pelanggan boleh berdiri sendiri (tanpa akun user). Relasi ke user buyer
 *    memakai EMAIL sebagai kunci acuan, bukan semata id user:
 *      - pelanggan baru dengan email user buyer yang sudah ada → ditautkan,
 *      - user buyer baru dengan email pelanggan mandiri yang sudah ada → ditautkan,
 *      - email berbeda → baris pelanggan tetap berdiri sendiri.
 *
 * Kolom nama/email/avatar/status disimpan juga pada tabel pelanggan agar
 * pelanggan tanpa akun tetap dapat ditampilkan.
 */
final class CustomerRecordProvisioner
{
    public function __construct(private readonly CustomerCodeGenerator $codes) {}

    /**
     * Buat atau perbarui baris pelanggan untuk user buyer.
     *
     * @param  array{phone_number?: ?string, address?: ?string, avatar?: ?string}  $contact
     * @return bool true bila baris baru dibuat
     */
    public function ensureForBuyer(string $userId, ?string $name = null, ?string $code = null, ?string $note = null, array $contact = []): bool
    {
        if ($userId === '') {
            return false;
        }

        $user = DB::table('users')->where('id', $userId)->first(['id', 'name', 'email', 'avatar', 'is_active']);

        if ($user === null) {
            return false;
        }

        $name = trim((string) ($name ?: $user->name));

        if ($name === '') {
            $name = Str::before((string) $user->email, '@') ?: 'Pelanggan';
        }

        $email = $this->normalizeEmail((string) $user->email);

        $actorId = auth()->id();
        $now = now();

        $existing = $this->findRowForUser($userId, $email);

        if ($existing !== null) {
            $updateData = [
                'user_id' => $userId,
                'email' => $email,
                'name' => $name,
                'avatar' => $this->normalizeImage($contact['avatar'] ?? $user->avatar),
                'is_active' => (bool) $user->is_active,
                'updated_by' => $actorId,
                'updated_at' => $now,
            ];

            if ($existing->user_id === null || $existing->user_linked_at === null) {
                $updateData['user_linked_at'] = $existing->user_linked_at ?? $now;
            }

            if (is_string($code) && trim($code) !== '') {
                $updateData['code'] = trim($code);
            }

            if ($note !== null) {
                $updateData['note'] = $note;
            }

            foreach (['phone_number' => 'phone_number', 'address' => 'address'] as $key => $column) {
                if (array_key_exists($key, $contact) && $contact[$key] !== null) {
                    $updateData[$column] = $contact[$key];
                }
            }

            DB::table('seller_customers')->where('id', $existing->id)->update($updateData);

            return false;
        }

        DB::table('seller_customers')->insert([
            'user_id' => $userId,
            'email' => $email,
            'name' => $name,
            'avatar' => $this->normalizeImage($contact['avatar'] ?? $user->avatar),
            'phone_number' => $contact['phone_number'] ?? null,
            'address' => $contact['address'] ?? null,
            'is_active' => (bool) $user->is_active,
            'code' => is_string($code) && trim($code) !== '' ? trim($code) : $this->codes->generate($name),
            'note' => $note,
            'user_linked_at' => $now,
            'created_by' => $actorId,
            'updated_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return true;
    }

    /** Baris pelanggan milik seorang user (null bila belum ada). */
    public function findRowByUserId(string $userId): ?object
    {
        return DB::table('seller_customers')
            ->where('user_id', $userId)
            ->first(['id', 'user_id']);
    }

    /**
     * Plotting: tautkan baris pelanggan pilihan admin ke user buyer.
     *
     * Baris pelanggan yang dipilih menjadi identitas pelanggan user tersebut.
     * Baris auto-provision lama milik user yang sama dilepas supaya tetap
     * satu baris pelanggan per user. Kode pelanggan tidak diubah agar tidak
     * bentrok dengan unique index `seller_customers.code`.
     *
     * @return bool false bila baris tidak ada atau sudah milik user lain
     */
    public function linkSelectedToUser(string $userId, int $customerId): bool
    {
        if ($userId === '' || $customerId <= 0) {
            return false;
        }

        $user = DB::table('users')->where('id', $userId)->first(['id', 'name', 'email', 'avatar', 'is_active']);

        if ($user === null) {
            return false;
        }

        $target = DB::table('seller_customers')->where('id', $customerId)->first(['id', 'user_id', 'name']);

        if ($target === null) {
            return false;
        }

        if ($target->user_id !== null && (string) $target->user_id !== $userId) {
            return false;
        }

        $now = now();
        $actorId = auth()->id();
        $email = $this->normalizeEmail((string) $user->email);
        $name = trim((string) ($user->name ?: $target->name));

        // Baris pelanggan lain milik user ini (hasil auto-provision) dilepas
        // agar tidak ada dua baris pelanggan untuk satu akun.
        DB::table('seller_customers')
            ->where('user_id', $userId)
            ->where('id', '!=', $customerId)
            ->delete();

        DB::table('seller_customers')->where('id', $customerId)->update([
            'user_id' => $userId,
            'email' => $email,
            'name' => $name !== '' ? $name : null,
            'avatar' => $this->normalizeImage($user->avatar),
            'is_active' => (bool) $user->is_active,
            'user_linked_at' => $now,
            'updated_by' => $actorId,
            'updated_at' => $now,
        ]);

        return true;
    }

    /**
     * Hapus data pelanggan milik user non-buyer. Baris yang tertaut lewat
     * email juga dilepas supaya email tersebut tidak "menjadi" pelanggan.
     */
    public function forgetForNonBuyer(string $userId): int
    {
        $user = DB::table('users')->where('id', $userId)->first(['id', 'email']);

        if ($user === null) {
            return 0;
        }

        $deleted = DB::table('seller_customers')->where('user_id', $userId)->delete();

        $email = $this->normalizeEmail((string) $user->email);

        if ($email !== '') {
            $deleted += DB::table('seller_customers')
                ->whereNull('user_id')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->delete();
        }

        return $deleted;
    }

    public function assignBuyerRole(string $userId): void
    {
        $roleId = DB::table('roles')
            ->where('name', 'buyer')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->value('id');

        if ($roleId === null) {
            $roleId = DB::table('roles')->where('name', 'buyer')->value('id');

            if ($roleId !== null) {
                DB::table('roles')->where('id', $roleId)->update([
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => now(),
                ]);
            } else {
                $roleId = DB::table('roles')->insertGetId([
                    'name' => 'buyer',
                    'description' => 'Role buyer',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        DB::table('user_roles')->updateOrInsert(
            ['user_id' => $userId, 'role_id' => $roleId],
            ['created_at' => now(), 'updated_at' => now()]
        );
    }

    /**
     * Sama dengan ensureForBuyer(), tetapi hanya membuat baris bila user
     * benar-benar memegang role buyer. Dipakai pada jalur yang tidak tahu
     * peran user (mis. resolusi pelanggan pada order manual), supaya data
     * pelanggan tidak pernah menunjuk user non-buyer.
     */
    public function ensureForBuyerIfEligible(string $userId, ?string $name = null): bool
    {
        if ($userId === '' || ! $this->isBuyer($userId)) {
            return false;
        }

        return $this->ensureForBuyer($userId, $name);
    }

    public function isBuyer(string $userId): bool
    {
        return DB::table('user_roles')
            ->where('user_id', $userId)
            ->whereIn(
                'role_id',
                DB::table('roles')
                    ->where('name', 'buyer')
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->select('id')
            )
            ->exists();
    }

    public function findBuyerByEmail(string $email): ?object
    {
        $email = $this->normalizeEmail($email);

        if ($email === '') {
            return null;
        }

        return DB::table('users')
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereIn('id', function ($query): void {
                $query->select('user_roles.user_id')
                    ->from('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereRaw('LOWER(roles.name) = ?', ['buyer'])
                    ->where('roles.is_active', true)
                    ->whereNull('roles.deleted_at');
            })
            ->first(['id', 'name', 'email', 'avatar', 'is_active']);
    }

    public function findAnyUserByEmail(string $email): ?object
    {
        $email = $this->normalizeEmail($email);

        if ($email === '') {
            return null;
        }

        return DB::table('users')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first(['id', 'name', 'email', 'avatar', 'is_active', 'deleted_at']);
    }

    /**
     * Baris pelanggan yang mewakili sebuah email (tertaut atau mandiri).
     */
    public function findByEmail(string $email): ?object
    {
        $email = $this->normalizeEmail($email);

        if ($email === '') {
            return null;
        }

        return DB::table('seller_customers')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderByRaw('CASE WHEN user_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('id')
            ->first();
    }

    public function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    private function findRowForUser(string $userId, string $email): ?object
    {
        $row = DB::table('seller_customers')
            ->where('user_id', $userId)
            ->first(['id', 'user_id', 'user_linked_at']);

        if ($row !== null) {
            return $row;
        }

        if ($email === '') {
            return null;
        }

        // Pelanggan mandiri dengan email yang sama → ditautkan ke user ini.
        return DB::table('seller_customers')
            ->whereNull('user_id')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderBy('id')
            ->first(['id', 'user_id', 'user_linked_at']);
    }

    private function normalizeImage(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
