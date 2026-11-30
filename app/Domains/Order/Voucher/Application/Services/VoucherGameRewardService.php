<?php

declare(strict_types=1);

namespace App\Domains\Order\Voucher\Application\Services;

use App\Domains\Order\Voucher\Domain\Entities\UserVoucher;
use App\Domains\Order\Voucher\Domain\Entities\Voucher;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hadiah Game Match: satu voucher aktif per user per hari. Pemberian hadiah
 * ditentukan backend agar klien tidak bisa memilih voucher mana pun.
 */
final class VoucherGameRewardService
{
    public const SOURCE_TYPE = 'game_match';

    public function claimDailyReward(string $userId): UserVoucher
    {
        $sourceId = now()->toDateString();

        return DB::transaction(function () use ($userId, $sourceId): UserVoucher {
            $alreadyClaimed = DB::table('user_vouchers')
                ->where('user_id', $userId)
                ->where('source_type', self::SOURCE_TYPE)
                ->where('source_id', $sourceId)
                ->exists();

            if ($alreadyClaimed) {
                throw new RuntimeException('Hadiah Game Match hari ini sudah diklaim. Main lagi besok, ya!');
            }

            $ownedVoucherIds = DB::table('user_vouchers')
                ->where('user_id', $userId)
                ->pluck('voucher_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $voucher = Voucher::query()
                ->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->whereNull('deleted_at')
                ->when($ownedVoucherIds !== [], fn ($query) => $query->whereNotIn('id', $ownedVoucherIds))
                ->where(function ($query): void {
                    $query->where('usage_limit', 0)
                        ->orWhereColumn('used_count', '<', 'usage_limit');
                })
                ->inRandomOrder()
                ->first();

            if (! $voucher) {
                throw new RuntimeException('Belum ada voucher hadiah yang tersedia saat ini.');
            }

            $id = DB::table('user_vouchers')->insertGetId([
                'user_id' => $userId,
                'voucher_id' => $voucher->id,
                'source_type' => self::SOURCE_TYPE,
                'source_id' => $sourceId,
                'status' => 'claimed',
                'claimed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return UserVoucher::query()->with('voucher')->findOrFail($id);
        });
    }
}
