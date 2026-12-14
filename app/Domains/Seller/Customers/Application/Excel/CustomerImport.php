<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Application\Excel;

use App\Domains\Identity\User\Domain\Entities\User;
use App\Domains\Seller\Customers\Application\Services\CustomerRecordProvisioner;
use App\Domains\Seller\Customers\Application\Services\CustomerService;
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
 * Import pelanggan dengan skenario relasi otomatis (email = kunci relasi):
 *
 *  - email sudah terdaftar sebagai user buyer → pelanggan DITAUTKAN ke akun
 *    tersebut (data user ikut diperbarui),
 *  - email belum terdaftar + kolom `buat_akun` = ya → akun user buyer
 *    DIBUATKAN otomatis lalu pelanggan ditautkan,
 *  - email belum terdaftar + `buat_akun` = tidak → pelanggan berdiri sendiri
 *    tanpa akun user,
 *  - email terdaftar sebagai user non-buyer → baris ditolak karena user
 *    non-buyer tidak boleh memiliki data pelanggan.
 */
class CustomerImport extends BaseImport implements WithColumns, WithEvents
{
    use Importable;
    use ImportsSheetImages;

    protected string $modelClass = User::class;

    protected string $uniqueKey = 'email';

    protected bool $extractImages = true;

    protected int $imageColumnIndex = 1;

    protected string $imagePathColumn = 'avatar';

    protected string $imageStoragePath = 'customers/imports';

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
            'kode_pelanggan' => 'nullable|string|max:100',
            'avatar' => 'nullable',
            'nama' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'telepon' => 'nullable|string|max:20',
            'alamat' => 'nullable|string|max:1000',
            'catatan' => 'nullable|string|max:1000',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
            'buat_akun' => 'nullable|in:ya,tidak,true,false,1,0,auto',
        ];
    }

    public function customValidation(array $row): array
    {
        $errors = [];

        if (empty($row['nama'])) {
            $errors['nama'] = 'Nama pelanggan wajib diisi';
        }

        if (empty($row['email'])) {
            $errors['email'] = 'Email wajib diisi';
        } elseif (! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid';
        }

        return $errors;
    }

    /**
     * Kunci unik import adalah email pelanggan, sehingga keberadaan data
     * ditentukan dari baris pelanggan (bukan hanya tabel users).
     */
    protected function findExisting(string $uniqueValue)
    {
        return app(CustomerRecordProvisioner::class)->findByEmail($uniqueValue);
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function collection(Collection $rows): void
    {
        $service = app(CustomerService::class);

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            DB::beginTransaction();

            try {
                $data = $this->normalizeData($row->toArray());
                $email = Str::lower(trim((string) ($data['email'] ?? '')));

                if ($email === '') {
                    throw new \InvalidArgumentException('Email wajib diisi.');
                }

                $payload = [
                    'name' => trim((string) ($data['nama'] ?? '')),
                    'email' => $email,
                    'code' => trim((string) ($data['kode_pelanggan'] ?? '')) ?: null,
                    'note' => $this->nullableString($data['catatan'] ?? null),
                    'phone_number' => $this->nullableString($data['telepon'] ?? null),
                    'address' => $this->nullableString($data['alamat'] ?? null),
                    'is_active' => $this->parseBoolean($data['aktif'] ?? true, true),
                ];

                $avatar = trim((string) ($data['avatar'] ?? ''));
                if ($avatar !== '') {
                    $payload['avatar'] = $avatar;
                }

                $this->extractAndSaveImage($rowNumber, $payload);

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

                if ($existing !== null) {
                    if ($this->importMode === 'skip') {
                        $this->skippedCount++;
                        DB::rollBack();

                        continue;
                    }

                    $service->update((string) $existing->id, $payload);
                } else {
                    // `buat_akun` = tidak → pelanggan berdiri sendiri.
                    $payload['account'] = $this->parseBoolean($data['buat_akun'] ?? true, true) ? 'auto' : 'none';
                    $service->create($payload);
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
                Log::error("Customer import error at row {$rowNumber}: ".$e->getMessage());
            }
        }
    }

    private function parseBoolean(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = Str::lower(trim((string) $value));

        if ($value === '') {
            return $default;
        }

        return in_array($value, ['ya', 'true', '1', 'yes', 'auto'], true);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
