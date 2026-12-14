<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Presentation\Http\Resources;

use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FinancialTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $proofImages = StoredImagePath::toPublicUrls($this->proof_images);
        // Pihak kedua bisa berasal dari relasi pengguna atau, untuk data hasil
        // import, dari metadata yang tidak berhasil dicocokkan ke pengguna.
        $counterpartyName = $this->counterparty?->name
            ?? (is_array($this->metadata) ? ($this->metadata['counterparty_name'] ?? null) : null);

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'order_number' => $this->order?->order_number,
            'user_id' => $this->user_id,
            'counterparty_name' => $counterpartyName,
            'counterparty_email' => $this->counterparty?->email
                ?? (is_array($this->metadata) ? ($this->metadata['counterparty_email'] ?? null) : null),
            'reference_number' => $this->reference_number,
            'type' => $this->type,
            'category' => $this->category ?? 'lainnya',
            'title' => $this->title,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'paid_amount' => (float) $this->paid_amount,
            'outstanding_amount' => max(0, (float) $this->amount - (float) $this->paid_amount),
            'status' => $this->status,
            'due_date' => $this->due_date?->toDateString(),
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'settled_at' => $this->settled_at?->toIso8601String(),
            'is_active' => (bool) $this->is_active,
            'metadata' => $this->metadata,
            // Bukti transparansi (nota/transfer) sebagai URL siap tampil.
            'proof_images' => $proofImages,
            'proof_image_count' => count($proofImages),
            'created_by_user' => $this->auditName($this->created_by, $this->creator?->name),
            'updated_by_user' => $this->auditName($this->updated_by, $this->updater?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function auditName(mixed $id, ?string $name): ?array
    {
        if (! is_string($id) || $id === '') {
            return null;
        }

        return ['id' => $id, 'name' => $name];
    }
}
