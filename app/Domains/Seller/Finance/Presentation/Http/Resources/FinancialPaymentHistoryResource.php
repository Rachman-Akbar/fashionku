<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Presentation\Http\Resources;

use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FinancialPaymentHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'financial_transaction_id' => $this->financial_transaction_id,
            'amount' => (float) $this->amount,
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,
            'payment_method' => $this->payment_method,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
            // Bukti pembayaran (gambar) dikirim sebagai URL yang bisa dibuka UI.
            'proof_images' => StoredImagePath::toPublicUrls($this->proof_images),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
