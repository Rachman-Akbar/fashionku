<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Category\Application\UseCases;

use App\Domains\Catalog\Category\Domain\Repositories\CategoryRepositoryInterface;

final class DeleteCategoryUseCase
{
    public function __construct(
        private CategoryRepositoryInterface $repository
    ) {}

    /**
     * Menghapus kategori beserta seluruh turunannya (level 2 dan 3). Menghapus
     * induk tanpa anak-anaknya akan meninggalkan kategori yatim yang membuat
     * tree rusak, jadi penghapusan dilakukan sampai ke daun.
     */
    public function execute(int $id): bool
    {
        return $this->repository->deleteSubtree($id);
    }
}
