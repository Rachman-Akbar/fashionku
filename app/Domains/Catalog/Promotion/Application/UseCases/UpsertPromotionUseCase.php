<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Promotion\Application\UseCases;

use App\Domains\Catalog\Promotion\Application\Dtos\PromotionData;
use App\Domains\Catalog\Promotion\Domain\Entities\Promotion;
use App\Domains\Catalog\Promotion\Domain\Repositories\PromotionRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class UpsertPromotionUseCase
{
    public function __construct(private PromotionRepositoryInterface $repository) {}

    public function execute(PromotionData $dto, ?int $id = null): PromotionData
    {
        $existing = $id !== null ? $this->repository->findById($id, true) : null;

        if ($id !== null && ! $existing) {
            throw new InvalidArgumentException('Promosi tidak ditemukan.');
        }

        if ($this->repository->nameExists($dto->name, $id)) {
            throw new InvalidArgumentException("Nama promosi '{$dto->name}' sudah digunakan.");
        }

        $this->validateTarget($dto);

        $entity = new Promotion(
            id: $id,
            name: $dto->name,
            imageUrl: $dto->imageUrl,
            mobileImageUrl: $dto->mobileImageUrl,
            clickAction: $dto->clickAction,
            targetId: in_array($dto->clickAction, ['product', 'category', 'voucher', 'promotion'], true) ? $dto->targetId : null,
            targetUrl: in_array($dto->clickAction, ['url', 'page'], true) ? $dto->targetUrl : null,
            sortOrder: $dto->sortOrder,
            isActive: $dto->isActive,
        );

        return PromotionData::fromArray($this->repository->save($entity)->toArray());
    }

    private function validateTarget(PromotionData $dto): void
    {
        if ($dto->clickAction === 'product') {
            if (! $dto->targetId) {
                throw new InvalidArgumentException('Produk target wajib dipilih.');
            }

            $exists = DB::table('products')
                ->where('id', $dto->targetId)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->exists();

            if (! $exists) {
                throw new InvalidArgumentException('Produk target tidak valid.');
            }
        }

        if ($dto->clickAction === 'category') {
            if (! $dto->targetId || ! DB::table('categories')
                ->where('id', $dto->targetId)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->exists()) {
                throw new InvalidArgumentException('Kategori target tidak valid.');
            }
        }

        if ($dto->clickAction === 'voucher') {
            if (! $dto->targetId) {
                throw new InvalidArgumentException('Voucher target wajib dipilih.');
            }

            $query = DB::table('vouchers')
                ->where('id', $dto->targetId)
                ->whereNull('deleted_at');

            if (Schema::hasColumn('vouchers', 'is_active')) {
                $query->where('is_active', true);
            }

            if (! $query->exists()) {
                throw new InvalidArgumentException('Voucher target tidak valid atau sudah tidak aktif.');
            }
        }

        if ($dto->clickAction === 'promotion') {
            if (! $dto->targetId) {
                throw new InvalidArgumentException('Promosi target wajib dipilih.');
            }

            if (! DB::table('promotions')->where('id', $dto->targetId)->whereNull('deleted_at')->exists()) {
                throw new InvalidArgumentException('Promosi target tidak valid.');
            }
        }

        if ($dto->clickAction === 'page') {
            $path = trim((string) $dto->targetUrl);

            if ($path === '' || ! $this->isInternalPath($path)) {
                throw new InvalidArgumentException('Halaman target wajib berupa path internal, contoh /promotions atau /category/pria.');
            }

            if ($this->isOperatorPath($path)) {
                throw new InvalidArgumentException('Halaman target harus halaman marketplace pembeli, bukan halaman admin/seller.');
            }
        }

        if ($dto->clickAction === 'url') {
            $url = trim((string) $dto->targetUrl);

            if ($url === '') {
                throw new InvalidArgumentException('URL target wajib diisi.');
            }

            if (! $this->isInternalPath($url) && filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('URL target harus berupa URL lengkap (https://...) atau path internal yang diawali /.');
            }

            if ($this->isInternalPath($url) && $this->isOperatorPath($url)) {
                throw new InvalidArgumentException('URL target harus halaman marketplace pembeli, bukan halaman admin/seller.');
            }
        }
    }

    private function isInternalPath(string $value): bool
    {
        return str_starts_with($value, '/') && ! str_starts_with($value, '//');
    }

    /**
     * Banner promosi tampil di marketplace pembeli, jadi path panel operator
     * (admin/seller) tidak masuk akal dan akan berakhir di halaman login.
     */
    private function isOperatorPath(string $value): bool
    {
        $path = '/'.ltrim(strtolower((string) parse_url($value, PHP_URL_PATH)), '/');

        return $path === '/admin' || str_starts_with($path, '/admin/') || $path === '/seller' || str_starts_with($path, '/seller/');
    }
}
