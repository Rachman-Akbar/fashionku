<?php

declare(strict_types=1);

namespace App\Domains\Order\Voucher\Presentation\Http\Controllers;

use App\Domains\Order\Voucher\Application\DTOs\VoucherDTO;
use App\Domains\Order\Voucher\Application\UseCases\ManageVoucherUseCase;
use App\Domains\Order\Voucher\Application\UseCases\UserVoucherUseCase;
use App\Domains\Order\Voucher\Domain\Entities\Voucher;
use App\Domains\Order\Voucher\Presentation\Http\Requests\StoreVoucherRequest;
use App\Domains\Order\Voucher\Presentation\Http\Resources\MyVoucherResource;
use App\Domains\Order\Voucher\Presentation\Http\Resources\VoucherResource;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class VoucherController extends Controller
{
    public function __construct(
        private ManageVoucherUseCase $useCase,
        private UserVoucherUseCase $userVoucherUseCase,
        private \App\Domains\Order\Voucher\Application\Services\VoucherCheckoutService $voucherCheckoutService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = [
            'active_now' => true,
            'is_active' => true,
        ];

        $vouchers = $this->useCase->listVouchers($filters);
        $authUser = auth('sanctum')->user();
        $userId = (string) ($authUser?->getAuthIdentifier() ?? '');

        $missionRewardIds = [];

        $ownedVoucherIds = $userId === null
            ? []
            : DB::table('user_vouchers')
                ->where('user_id', $userId)
                ->where('status', 'available')
                ->pluck('voucher_id')
                ->map(fn (mixed $value): int => (int) $value)
                ->flip()
                ->all();

        $request->attributes->set('voucher_ownership', [
            'mission_reward_ids' => $missionRewardIds,
            'owned_ids' => $ownedVoucherIds,
        ]);
        $request->attributes->set('voucher_usage', $this->usageMap($userId));

        return response()->json([
            'success' => true,
            'data' => VoucherResource::collection($vouchers),
        ]);
    }

    public function myVouchers(Request $request): JsonResponse
    {
        $userId = (string) $request->user()->getAuthIdentifier();
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));

        $rows = $this->userVoucherUseCase->paginateForUser($userId, $perPage);

        return $this->paginated($rows);
    }

    /**
     * Hadiah Game Match untuk buyer. Voucher dipilih backend dan dibatasi satu
     * kali per hari per akun.
     */
    public function claimGameReward(Request $request): JsonResponse
    {
        try {
            $userId = (string) $request->user()->getAuthIdentifier();
            $reward = app(\App\Domains\Order\Voucher\Application\Services\VoucherGameRewardService::class)
                ->claimDailyReward($userId);

            return response()->json([
                'success' => true,
                'message' => 'Selamat! Anda mendapatkan voucher hadiah.',
                'data' => new MyVoucherResource($reward),
            ]);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function claim(Request $request, int $id): JsonResponse
    {
        try {
            $userId = (string) $request->user()->getAuthIdentifier();
            $voucher = $this->userVoucherUseCase->claim($userId, $id);

            return response()->json([
                'success' => true,
                'message' => 'Voucher berhasil diklaim.',
                'data' => new MyVoucherResource($voucher),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Voucher tidak ditemukan.'], 404);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function manage(Request $request): JsonResponse
    {
        $filters = [
            'include_inactive' => true,
            'active_now' => $request->boolean('active_now', false),
        ];

        if ($request->has('is_active')) {
            $filters['is_active'] = $request->boolean('is_active');
        }

        $request->attributes->set('voucher_usage', $this->usageMap((string) $request->user()->getAuthIdentifier()));

        return response()->json([
            'success' => true,
            'data' => VoucherResource::collection($this->useCase->listVouchers($filters)),
        ]);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        try {
            $request->attributes->set('voucher_usage', $this->usageMap((string) $request->user()->getAuthIdentifier()));

            return response()->json(['success' => true, 'data' => new VoucherResource($this->useCase->showVoucher($id, false))]);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 404);
        }
    }

    /**
     * Preview kelayakan voucher dihitung oleh backend (bukan frontend):
     * tanggal berlaku, kuota global, kuota per user, scope produk, minimal
     * belanja dan minimal item semuanya dibaca dari database.
     */
    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'voucher_code' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $itemsTotal = 0.0;
        foreach ($validated['items'] as $item) {
            $itemsTotal += (float) $item['price'] * (int) $item['quantity'];
        }

        $result = $this->voucherCheckoutService->preview(
            (string) $request->user()->getAuthIdentifier(),
            (string) $validated['voucher_code'],
            $itemsTotal,
            (float) ($validated['shipping_cost'] ?? 0),
            $validated['items']
        );

        $voucher = $result['valid'] && (int) $result['voucher_id'] > 0
            ? $this->useCase->showVoucher((int) $result['voucher_id'], true)
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'valid' => $result['valid'],
                'reason' => $result['reason'],
                'product_discount' => (int) round($result['product_discount']),
                'shipping_discount' => (int) round($result['shipping_discount']),
                'eligible_subtotal' => (int) round($result['eligible_subtotal']),
                'voucher' => $voucher ? new VoucherResource($voucher) : null,
            ],
        ]);
    }

    /**
     * Jumlah pemakaian voucher per user (dari order yang tidak dibatalkan).
     *
     * @return array<int, int>
     */
    private function usageMap(string $userId): array
    {
        if ($userId === '') {
            return [];
        }

        return DB::table('orders')
            ->where('user_id', $userId)
            ->whereNotNull('voucher_id')
            ->where('status', '!=', 'cancelled')
            ->groupBy('voucher_id')
            ->selectRaw('voucher_id, COUNT(*) as used_count')
            ->pluck('used_count', 'voucher_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function store(StoreVoucherRequest $request): JsonResponse
    {
        try {
            $voucher = $this->useCase->createVoucher(new VoucherDTO(...$this->prepareData($request)));

            return response()->json([
                'success' => true,
                'message' => 'Voucher berhasil dibuat.',
                'data' => new VoucherResource($voucher),
            ], 201);
        } catch (Throwable $exception) {
            $this->deleteUploadedImage($request->attributes->get('uploaded_voucher_image'));

            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function update(int $id, StoreVoucherRequest $request): JsonResponse
    {
        $oldImage = null;

        try {
            $current = $this->useCase->showVoucher($id, true);
            $oldImage = $current->image;
            $voucher = $this->useCase->updateVoucher($id, new VoucherDTO(...$this->prepareData($request, $current)));

            if ($voucher->image && $oldImage && $voucher->image !== $oldImage) {
                $this->deleteUploadedImage($oldImage);
            }

            return response()->json(['success' => true, 'message' => 'Voucher berhasil diperbarui.', 'data' => new VoucherResource($voucher)]);
        } catch (Throwable $exception) {
            $this->deleteUploadedImage($request->attributes->get('uploaded_voucher_image'));

            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $voucher = $this->useCase->showVoucher($id, true);
            $image = $voucher->image;
            $this->useCase->deleteVoucher($id);
            $this->deleteUploadedImage($image);

            return response()->json(['success' => true, 'message' => 'Voucher berhasil dihapus.']);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    private function prepareData(StoreVoucherRequest $request, ?Voucher $current = null): array
    {
        $data = $request->validated();
        $productIds = array_values(array_map(
            'intval',
            (array) ($data['product_ids'] ?? [])
        ));
        $terms = isset($data['terms']) && trim((string) $data['terms']) !== '' ? trim((string) $data['terms']) : null;

        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : ($current?->is_active ?? true);
        $data['image'] = null;

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('vouchers', 'public');
            $request->attributes->set('uploaded_voucher_image', $data['image']);
        } elseif (! empty($data['image_url'])) {
            // Picker mengirim URL/path hasil unggahan. Simpan sebagai path disk
            // `public` agar export Excel bisa menyematkan gambarnya.
            $data['image'] = StoredImagePath::toStoragePath($data['image_url']) ?? $data['image_url'];
        } elseif ($request->boolean('remove_image')) {
            // String kosong (bukan null) agar update benar-benar menghapus
            // gambar, bukan mempertahankan gambar lama.
            $data['image'] = '';
        }

        return [
            'code' => (string) $data['code'],
            'name' => (string) $data['name'],
            'discount_target' => (string) $data['discount_target'],
            'discount_type' => (string) $data['discount_type'],
            'discount_value' => (float) $data['discount_value'],
            'min_spend' => (float) $data['min_spend'],
            'min_items' => isset($data['min_items']) && $data['min_items'] !== '' ? (int) $data['min_items'] : null,
            'min_distinct_products' => isset($data['min_distinct_products']) && $data['min_distinct_products'] !== '' ? (int) $data['min_distinct_products'] : null,
            'min_same_product_qty' => isset($data['min_same_product_qty']) && $data['min_same_product_qty'] !== '' ? (int) $data['min_same_product_qty'] : 0,
            'terms' => $this->withProductSkuTerms($terms, $productIds, (string) $data['discount_target']),
            'max_discount' => isset($data['max_discount']) && $data['max_discount'] !== '' ? (float) $data['max_discount'] : null,
            'starts_at' => (string) $data['starts_at'],
            'ends_at' => (string) $data['ends_at'],
            'usage_limit' => (int) $data['usage_limit'],
            'usage_limit_per_user' => isset($data['usage_limit_per_user']) && $data['usage_limit_per_user'] !== ''
                ? (int) $data['usage_limit_per_user']
                : 0,
            'is_active' => (bool) $data['is_active'],
            'image' => $data['image'],
            'product_ids' => $productIds,
        ];
    }

    /**
     * Diskon produk wajib mencantumkan kode SKU produk terkait di syarat &
     * ketentuan supaya pembeli tahu produk mana yang berlaku.
     *
     * @param  array<int, int>  $productIds
     */
    private function withProductSkuTerms(?string $terms, array $productIds, string $discountTarget): ?string
    {
        if ($discountTarget !== 'product' || $productIds === []) {
            return $terms;
        }

        $skus = \App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductVariantModel::query()
            ->whereIn('product_id', $productIds)
            ->pluck('sku')
            ->map(fn (mixed $sku): string => trim((string) $sku))
            ->filter()
            ->unique()
            ->values();

        if ($skus->isEmpty()) {
            return $terms;
        }

        // Baris SKU lama diganti agar daftar tetap sinkron saat produk diubah.
        $base = trim((string) preg_replace('/^Berlaku untuk produk dengan SKU:.*$/mi', '', (string) $terms));
        $line = 'Berlaku untuk produk dengan SKU: '.$skus->implode(', ').'.';

        return $base !== '' ? $base."\n".$line : $line;
    }

    private function paginated($paginator): JsonResponse
    {
        $resource = MyVoucherResource::collection($paginator)->response()->getData(true);

        return response()->json(array_merge(['success' => true], $resource));
    }

    private function deleteUploadedImage(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http')) {
            Storage::disk('public')->delete($path);
        }
    }
}
