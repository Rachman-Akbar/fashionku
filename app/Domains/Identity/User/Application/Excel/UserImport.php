<?php

declare(strict_types=1);

namespace App\Domains\Identity\User\Application\Excel;

use App\Domains\Identity\User\Domain\Entities\Role;
use App\Domains\Identity\User\Domain\Entities\User;
use App\Domains\Seller\Customers\Application\Services\CustomerRecordProvisioner;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Imports\Concerns\ImportsSheetImages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;

/**
 * Import pengguna.
 *
 * Relasi user ↔ pelanggan mengikuti aturan berikut (email = kunci relasi):
 *  - role admin  : TIDAK membuat data pelanggan; data pelanggan lama (bila ada)
 *                  ikut dilepas,
 *  - role buyer  : otomatis membuat/memperbarui data pelanggan (kode, catatan,
 *                  telepon, alamat),
 *  - email sudah terdaftar sebagai buyer → baris pelanggan diperbarui,
 *  - email sudah terdaftar sebagai pelanggan mandiri → ditautkan.
 */
class UserImport extends BaseImport implements WithColumns, WithEvents
{
    use Importable;
    use ImportsSheetImages;

    protected string $modelClass = User::class;

    protected string $uniqueKey = 'email';

    protected bool $extractImages = true;

    protected int $imageColumnIndex = 0;

    protected string $imagePathColumn = 'avatar';

    protected string $imageStoragePath = 'users/imports';

    /** Mode import dari UI: create, update, upsert (default), skip. */
    public string $importMode = 'upsert';

    private int $skippedCount = 0;

    public function model(): string
    {
        return User::class;
    }

    public function uniqueKey(): string
    {
        return 'email';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'email';
    }

    public function rules(): array
    {
        return [
            'avatar' => 'nullable',
            'nama' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'telepon' => 'nullable|string|max:20',
            'alamat' => 'nullable|string|max:1000',
            'username' => 'nullable|string|max:255',
            'role' => 'nullable|string|max:50',
            'kode_pelanggan' => 'nullable|string|max:100',
            'catatan_pelanggan' => 'nullable|string|max:1000',
            'status_aktif' => 'nullable|in:ya,tidak,true,false,1,0',
            'email_verified' => 'nullable|in:ya,tidak,true,false,1,0',
            'catatan' => 'nullable|string|max:1000',
        ];
    }

    public function customValidation(array $row): array
    {
        $errors = [];

        if (empty($row['nama'])) {
            $errors['nama'] = 'Nama wajib diisi';
        }

        if (empty($row['email'])) {
            $errors['email'] = 'Email wajib diisi';
        } elseif (! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid';
        }

        return $errors;
    }

    protected function findExisting(string $uniqueValue)
    {
        return User::withTrashed()
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim($uniqueValue))])
            ->first();
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function collection(Collection $rows): void
    {
        $provisioner = app(CustomerRecordProvisioner::class);

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            DB::beginTransaction();

            try {
                $data = $this->normalizeData($row->toArray());
                $email = Str::lower(trim((string) ($data['email'] ?? '')));

                if ($email === '') {
                    throw new \InvalidArgumentException('Email wajib diisi.');
                }

                $roleName = $this->resolveRoleName($data['role'] ?? null);
                $existing = $this->findExisting($email);

                if ($existing !== null && $this->importMode === 'create') {
                    $this->skippedCount++;
                    DB::rollBack();

                    continue;
                }

                if ($existing === null && $this->importMode === 'update') {
                    $this->skippedCount++;
                    DB::rollBack();

                    continue;
                }

                $payload = [
                    'name' => trim((string) ($data['nama'] ?? '')),
                    'email' => $email,
                    'is_active' => $this->parseBoolean($data['status_aktif'] ?? true),
                    'is_email_verified' => $this->parseBoolean($data['email_verified'] ?? false),
                    'updated_by' => auth()->id(),
                ];

                $avatar = trim((string) ($data['avatar'] ?? ''));
                if ($avatar !== '') {
                    $payload['avatar'] = $avatar;
                }

                $this->extractAndSaveImage($rowNumber, $payload);

                if ($existing !== null && $this->importMode !== 'skip') {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    $existing->forceFill($payload)->save();
                    $user = $existing->refresh();
                } elseif ($existing !== null) {
                    $user = $existing;
                } else {
                    $user = new User;
                    $user->id = (string) Str::uuid();
                    $user->forceFill([
                        ...$payload,
                        'password' => null,
                        'has_set_password' => false,
                        'created_by' => auth()->id(),
                    ])->save();
                }

                $this->syncRole($user, $roleName);

                if ($roleName === 'buyer') {
                    $provisioner->ensureForBuyer(
                        (string) $user->id,
                        (string) $user->name,
                        trim((string) ($data['kode_pelanggan'] ?? '')) ?: null,
                        $data['catatan_pelanggan'] ?? $data['catatan'] ?? null,
                        [
                            'phone_number' => $this->nullableString($data['telepon'] ?? null),
                            'address' => $this->nullableString($data['alamat'] ?? null),
                            'avatar' => $this->nullableString($payload['avatar'] ?? null),
                        ],
                    );
                } else {
                    // User non-buyer tidak boleh memiliki data pelanggan.
                    $provisioner->forgetForNonBuyer((string) $user->id);
                }

                DB::commit();
                $this->importedCount++;
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->failedCount++;
                $this->errors[] = [
                    'row' => $rowNumber,
                    'data' => $row->toArray(),
                    'error' => $e->getMessage(),
                ];
                Log::error("User import error at row {$rowNumber}: ".$e->getMessage());
            }
        }
    }

    /**
     * Role yang diizinkan: buyer (default) atau admin. Nilai lama "seller"
     * dipromosikan menjadi admin.
     */
    private function resolveRoleName(mixed $value): string
    {
        $role = Str::lower(trim((string) ($value ?? '')));
        $role = $role === '' ? 'buyer' : $role;
        $role = $role === 'seller' ? 'admin' : $role;

        if (! in_array($role, ['admin', 'buyer'], true)) {
            throw new \InvalidArgumentException("Role {$role} tidak didukung; gunakan admin atau buyer.");
        }

        return $role;
    }

    /**
     * Satu user = satu role aktif pada import, supaya invarian pelanggan
     * (hanya buyer yang punya pelanggan) tidak ambigu.
     */
    private function syncRole(User $user, string $roleName): void
    {
        $role = Role::withTrashed()->whereRaw('LOWER(TRIM(name)) = ?', [$roleName])->first();

        if ($role === null) {
            $role = Role::create([
                'name' => $roleName,
                'description' => 'Role '.$roleName,
                'is_active' => true,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);
        } elseif ($role->trashed() || ! $role->is_active) {
            $role->restore();
            $role->forceFill(['is_active' => true])->save();
        }

        $user->allRoles()->sync([$role->id]);
        $user->unsetRelation('roles');
    }

    private function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(Str::lower(trim((string) $value)), ['ya', 'true', '1', 'yes'], true);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
