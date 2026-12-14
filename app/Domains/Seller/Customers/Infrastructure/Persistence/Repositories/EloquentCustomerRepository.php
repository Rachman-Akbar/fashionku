<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Infrastructure\Persistence\Repositories;

use App\Domains\Identity\User\Domain\Entities\User;
use App\Domains\Seller\Customers\Application\Services\CustomerCodeGenerator;
use App\Domains\Seller\Customers\Domain\Repositories\CustomerRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentCustomerRepository implements CustomerRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->baseQuery($filters)
            ->orderByDesc('customer_summary.last_order_at')
            ->orderByDesc('seller_customers.created_at')
            ->orderByDesc('users.created_at')
            ->paginate($perPage);
    }

    /**
     * Satu query untuk seluruh sumber data pelanggan:
     *
     *  - pelanggan tertaut (baris `seller_customers` dengan user buyer), termasuk
     *    buyer yang bertransaksi namun belum punya baris (dibuat saat baca),
     *  - pelanggan mandiri (`seller_customers.user_id` NULL).
     *
     * Kolom tampilan memakai COALESCE: data user buyer adalah sumber utama,
     * data pada baris pelanggan menjadi cadangan untuk pelanggan tanpa akun.
     */
    private function baseQuery(array $filters): Builder
    {
        $summary = DB::table('orders')
            ->join('sub_orders', 'sub_orders.order_id', '=', 'orders.id')
            ->selectRaw('orders.user_id, COUNT(DISTINCT orders.id) as orders_count, SUM(sub_orders.total_items_price + sub_orders.shipping_cost) as total_spent, MAX(orders.created_at) as last_order_at')
            ->whereNotIn('orders.status', ['cancelled'])
            ->whereNotNull('orders.user_id')
            ->groupBy('orders.user_id');

        $primaryAddress = DB::table('addresses as address_pick')
            ->select('address_pick.user_id', 'address_pick.id as address_id')
            ->whereNotNull('address_pick.user_id')
            ->whereRaw('address_pick.id = (SELECT address_fallback.id FROM addresses address_fallback WHERE address_fallback.user_id = address_pick.user_id ORDER BY address_fallback.is_primary DESC, address_fallback.id ASC LIMIT 1)');

        $addressColumns = [
            'buyer_address.full_address',
            'buyer_address.subdistrict',
            'buyer_address.district',
            'buyer_address.city_or_regency',
            'buyer_address.province',
            'buyer_address.postal_code',
        ];

        $buyerAddress = DB::table('addresses as buyer_address')
            ->joinSub($primaryAddress, 'chosen_address', fn ($join) => $join->on('chosen_address.address_id', '=', 'buyer_address.id'))
            ->select(
                'buyer_address.user_id as buyer_user_id',
                'buyer_address.recipient_name as buyer_recipient',
                'buyer_address.phone_number as buyer_phone',
                DB::raw($this->addressTextExpression($addressColumns).' as buyer_address_text'),
            );

        $entities = $this->customerEntities();

        return DB::query()
            ->fromSub($entities, 'customer_entities')
            ->leftJoin('users', 'users.id', '=', 'customer_entities.user_id')
            ->leftJoin('seller_customers', function ($join): void {
                $join->on('seller_customers.user_id', '=', 'customer_entities.user_id')
                    ->orOn('seller_customers.id', '=', 'customer_entities.customer_id');
            })
            ->leftJoinSub($summary, 'customer_summary', fn ($join) => $join->on('customer_summary.user_id', '=', 'users.id'))
            ->leftJoinSub($buyerAddress, 'buyer_address_sub', fn ($join) => $join->on('buyer_address_sub.buyer_user_id', '=', 'users.id'))
            ->select([
                'seller_customers.id as id',
                'users.id as user_id',
                DB::raw('COALESCE(users.name, seller_customers.name) as name'),
                DB::raw('COALESCE(users.email, seller_customers.email) as email'),
                DB::raw('COALESCE(users.avatar, seller_customers.avatar) as avatar'),
                DB::raw('COALESCE(users.is_active, seller_customers.is_active) as is_active'),
                DB::raw('COALESCE(users.is_email_verified, 0) as is_email_verified'),
                'seller_customers.code',
                'seller_customers.note',
                'seller_customers.phone_number',
                'seller_customers.address',
                'customer_summary.orders_count',
                'customer_summary.total_spent',
                'customer_summary.last_order_at',
                'buyer_address_sub.buyer_recipient as primary_recipient',
                'buyer_address_sub.buyer_phone as primary_phone',
                'buyer_address_sub.buyer_address_text as primary_address',
                'seller_customers.created_by as customer_created_by',
                'seller_customers.updated_by as customer_updated_by',
                'users.created_at as registered_at',
                'seller_customers.created_at as created_at',
                'seller_customers.updated_at as updated_at',
                DB::raw('CASE WHEN COALESCE(customer_summary.orders_count, 0) = 0 THEN 1 ELSE 0 END as is_manual'),
            ])
            ->when(trim((string) ($filters['search'] ?? '')) !== '', function (Builder $query) use ($filters): void {
                $like = '%'.strtolower(trim((string) $filters['search'])).'%';

                $query->where(function (Builder $query) use ($like): void {
                    $query->whereRaw('LOWER(COALESCE(users.name, seller_customers.name)) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(users.email, seller_customers.email)) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(seller_customers.code, \'\')) LIKE ?', [$like]);
                });
            })
            ->when(! empty($filters['min_orders']), fn (Builder $query) => $query->where('customer_summary.orders_count', '>=', (int) $filters['min_orders']));
    }

    /**
     * Kumpulan identitas pelanggan: (a) user buyer yang punya baris pelanggan
     * atau pernah bertransaksi, dan (b) pelanggan mandiri tanpa akun user.
     */
    private function customerEntities(): Builder
    {
        $buyerRoleUserIds = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->whereRaw('LOWER(roles.name) = ?', ['buyer'])
            ->where('roles.is_active', true)
            ->select('user_roles.user_id');

        $linkedUserIds = DB::table('seller_customers')
            ->select('user_id')
            ->whereNotNull('user_id');

        $orderUserIds = DB::table('orders')
            ->selectRaw('orders.user_id as user_id')
            ->whereNotIn('orders.status', ['cancelled'])
            ->whereNotNull('orders.user_id')
            ->whereIn('orders.user_id', $buyerRoleUserIds)
            ->distinct()
            ->selectRaw('NULL as customer_id');

        return DB::table('users')
            ->selectRaw('users.id as user_id, NULL as customer_id')
            ->whereIn('users.id', $linkedUserIds)
            ->union($orderUserIds)
            ->unionAll(
                DB::table('seller_customers')
                    ->selectRaw('NULL as user_id, seller_customers.id as customer_id')
                    ->whereNull('seller_customers.user_id')
            );
    }

    /**
     * Ekspresi SQL portabel untuk menggabungkan komponen alamat dengan
     * pemisah ", ". MySQL memakai CONCAT_WS (melewati NULL), SQLite tidak
     * memiliki fungsi tersebut sehingga dibangun manual.
     *
     * @param  array<int, string>  $columns
     */
    private function addressTextExpression(array $columns): string
    {
        if (DB::getDriverName() === 'sqlite') {
            $parts = array_map(
                fn (string $column): string => "CASE WHEN NULLIF(TRIM(COALESCE({$column}, '')), '') IS NOT NULL THEN ', ' || {$column} ELSE '' END",
                $columns,
            );

            return "LTRIM(".implode(' || ', $parts).", ', ')";
        }

        return "CONCAT_WS(', ', ".implode(', ', $columns).')';
    }

    public function find(string $identifier): ?object
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        $row = $this->baseQuery([])
            ->where(function (Builder $query) use ($identifier): void {
                $query->where('users.id', $identifier);

                if (ctype_digit($identifier)) {
                    $query->orWhere('seller_customers.id', (int) $identifier);
                }
            })
            ->orderBy('seller_customers.id')
            ->first();

        return $row;
    }

    public function findUser(string $userId): ?object
    {
        return DB::table('users')
            ->where('id', $userId)
            ->first(['id', 'name', 'email', 'avatar', 'is_active', 'deleted_at']);
    }

    public function createStandalone(array $data): int
    {
        $now = now();
        $actorId = auth()->id();
        $name = trim((string) ($data['name'] ?? ''));

        return (int) DB::table('seller_customers')->insertGetId([
            'user_id' => null,
            'email' => $data['email'] ?? null,
            'name' => $name,
            'avatar' => $data['avatar'] ?? null,
            'phone_number' => $data['phone_number'] ?? null,
            'address' => $data['address'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'code' => ($data['code'] ?? null) ?: app(CustomerCodeGenerator::class)->generate($name),
            'note' => $data['note'] ?? null,
            'user_linked_at' => null,
            'created_by' => $actorId,
            'updated_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function updateRow(int $customerId, array $data): void
    {
        $updates = [];

        foreach (['email', 'name', 'avatar', 'phone_number', 'address', 'note', 'code'] as $column) {
            if (array_key_exists($column, $data)) {
                $updates[$column] = $data[$column];
            }
        }

        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = (bool) $data['is_active'];
        }

        if ($updates === []) {
            return;
        }

        $updates['updated_by'] = auth()->id();
        $updates['updated_at'] = now();

        DB::table('seller_customers')->where('id', $customerId)->update($updates);
    }

    public function deleteRow(int $customerId): bool
    {
        return DB::table('seller_customers')->where('id', $customerId)->delete() > 0;
    }

    public function softDeleteUser(string $userId): bool
    {
        $user = User::query()->find($userId);

        if ($user === null) {
            return false;
        }

        $user->tokens()->delete();

        return (bool) $user->delete();
    }

    public function userHasOrders(string $userId): bool
    {
        return DB::table('orders')->where('user_id', $userId)->exists();
    }
}
