<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Application\Excel;

use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Export pelanggan.
 *
 * Sumber data adalah tabel pelanggan itu sendiri (bukan hanya users), supaya
 * pelanggan tanpa akun user ikut terekspor. Relasi user buyer dicari lewat
 * `user_id` yang ditautkan berdasarkan email.
 */
class CustomerExport extends BaseExport
{
    protected int $imageColumnIndex = 1;

    protected string $imagePathColumn = 'avatar';

    protected int $imageWidth = 80;

    protected int $imageHeight = 80;

    public function __construct(protected ?Collection $customers = null) {}

    public function collection(): Collection
    {
        if ($this->customers !== null) {
            return $this->customers;
        }

        return DB::table('seller_customers')
            ->leftJoin('users', 'users.id', '=', 'seller_customers.user_id')
            ->leftJoin('addresses as primary_address', function ($join): void {
                $join->on('primary_address.user_id', '=', 'users.id')
                    ->where('primary_address.is_primary', true);
            })
            ->select(
                'seller_customers.id',
                'seller_customers.code as customer_code',
                DB::raw('COALESCE(users.name, seller_customers.name) as name'),
                DB::raw('COALESCE(users.email, seller_customers.email) as email'),
                DB::raw('COALESCE(users.avatar, seller_customers.avatar) as avatar'),
                DB::raw('COALESCE(primary_address.phone_number, seller_customers.phone_number) as phone'),
                DB::raw('COALESCE(primary_address.full_address, seller_customers.address) as address'),
                'seller_customers.note as notes',
                DB::raw('COALESCE(users.is_active, seller_customers.is_active) as is_active'),
                DB::raw('CASE WHEN seller_customers.user_id IS NULL THEN 0 ELSE 1 END as has_account'),
            )
            ->orderBy('seller_customers.id')
            ->get();
    }

    public function headings(): array
    {
        return [
            'kode_pelanggan',
            'avatar',
            'nama',
            'email',
            'telepon',
            'alamat',
            'catatan',
            'aktif',
            'buat_akun',
        ];
    }

    public function map($customer): array
    {
        return [
            $customer->customer_code ?? '',
            $customer->avatar ?? '',
            $customer->name ?? '',
            $customer->email ?? '',
            $customer->phone ?? '',
            $customer->address ?? '',
            $customer->notes ?? '',
            ((bool) ($customer->is_active ?? true)) ? 'ya' : 'tidak',
            ((bool) ($customer->has_account ?? false)) ? 'ya' : 'tidak',
        ];
    }
}
