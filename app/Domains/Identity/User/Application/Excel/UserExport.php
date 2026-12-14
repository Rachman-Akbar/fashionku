<?php

declare(strict_types=1);

namespace App\Domains\Identity\User\Application\Excel;

use App\Domains\Identity\User\Domain\Entities\User;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use Illuminate\Support\Collection;

/**
 * Export pengguna beserta data pelanggannya.
 *
 * Data pelanggan hanya bermakna untuk user ber-role buyer. User non-buyer
 * (admin) diekspor tanpa kolom pelanggan agar aturan relasi tetap konsisten.
 */
class UserExport extends BaseExport
{
    protected int $imageColumnIndex = 0;

    protected string $imagePathColumn = 'avatar';

    protected int $imageWidth = 80;

    protected int $imageHeight = 80;

    public function __construct(protected ?Collection $users = null) {}

    public function collection(): Collection
    {
        return $this->users ?? User::query()
            ->leftJoin('seller_customers', 'seller_customers.user_id', '=', 'users.id')
            ->leftJoin('addresses as primary_address', function ($join): void {
                $join->on('primary_address.user_id', '=', 'users.id')
                    ->where('primary_address.is_primary', true);
            })
            ->select(
                'users.*',
                'seller_customers.code as customer_code',
                'seller_customers.note as customer_note',
                'seller_customers.phone_number as customer_phone',
                'seller_customers.address as customer_address',
                'primary_address.phone_number as address_phone',
            )
            ->with('roles')
            ->get();
    }

    public function headings(): array
    {
        return [
            'avatar',
            'nama',
            'email',
            'telepon',
            'alamat',
            'username',
            'role',
            'kode_pelanggan',
            'catatan_pelanggan',
            'status_aktif',
            'email_verified',
            'catatan',
        ];
    }

    public function map($user): array
    {
        $roles = $user->roles->pluck('name')->map(fn ($role) => strtolower((string) $role));
        $isBuyer = $roles->contains('buyer');

        return [
            $user->avatar ?? '',
            $user->name ?? '',
            $user->email ?? '',
            $user->address_phone ?? $user->customer_phone ?? '',
            $user->customer_address ?? '',
            $user->name ?? '', // username = nama pada sistem ini
            $roles->implode(', '),
            $isBuyer ? ($user->customer_code ?? '') : '',
            $isBuyer ? ($user->customer_note ?? '') : '',
            $user->is_active ? 'ya' : 'tidak',
            $user->is_email_verified ? 'ya' : 'tidak',
            '',
        ];
    }
}
