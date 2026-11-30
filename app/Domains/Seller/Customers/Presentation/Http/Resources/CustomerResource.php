<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Presentation\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Baris pelanggan hasil query repository (objek query builder, bukan model).
 * `id` adalah id baris pelanggan (seller_customers.id); `user_id` adalah akun
 * buyer yang tertaut dan bernilai null untuk pelanggan tanpa akun.
 */
final class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $createdBy = $this->customer_created_by ?? null;
        $updatedBy = $this->customer_updated_by ?? null;
        $userId = $this->user_id ?? null;

        return [
            'id' => $this->id,
            'customer_id' => $this->id,
            'user_id' => is_string($userId) && $userId !== '' ? $userId : null,
            'has_account' => is_string($userId) && $userId !== '',
            'code' => $this->code ?? null,
            'name' => $this->name,
            'email' => $this->email,
            'avatar' => $this->avatar,
            'is_active' => (bool) $this->is_active,
            'is_email_verified' => (bool) ($this->is_email_verified ?? false),
            'note' => $this->note ?? null,
            'phone_number' => $this->phone_number ?? null,
            'is_manual' => (bool) ($this->is_manual ?? false),
            'orders_count' => (int) ($this->orders_count ?? 0),
            'total_spent' => (float) ($this->total_spent ?? 0),
            'last_order_at' => $this->iso($this->last_order_at ?? null),
            'registered_at' => $this->iso($this->registered_at ?? null),
            'phone' => $this->primary_phone ?? $this->phone_number ?? null,
            'address' => $this->primary_address ?? $this->address ?? null,
            'recipient_name' => $this->primary_recipient ?? null,
            'created_by_user' => is_string($createdBy) && $createdBy !== ''
                ? ['id' => $createdBy, 'name' => $this->creatorName($createdBy)]
                : null,
            'updated_by_user' => is_string($updatedBy) && $updatedBy !== ''
                ? ['id' => $updatedBy, 'name' => $this->creatorName($updatedBy)]
                : null,
            'created_at' => $this->iso($this->created_at ?? null),
            'updated_at' => $this->iso($this->updated_at ?? null),
        ];
    }

    private function iso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Nama pembuat/pengubah diambil dari peta yang disiapkan service
     * (satu query untuk seluruh halaman, bukan N+1).
     */
    private function creatorName(string $userId): ?string
    {
        $map = $this->audit_user_names ?? [];

        return is_array($map) ? ($map[$userId] ?? null) : null;
    }
}
