<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Category\Infrastructure\Persistence\Repositories;

use App\Domains\Catalog\Category\Domain\Entities\Category;
use App\Domains\Catalog\Category\Domain\Repositories\CategoryRepositoryInterface;
use App\Domains\Catalog\Category\Infrastructure\Persistence\Mappers\CategoryMapper;
use App\Domains\Catalog\Category\Infrastructure\Persistence\Models\CategoryModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentCategoryRepository implements CategoryRepositoryInterface
{
    public function findById(int $id, bool $includeInactive = false): ?Category
    {
        $model = $this->query($includeInactive)
            ->with([
                'childrenTree' => fn ($query) => $includeInactive ? $query : $query->active(),
                'parent:id,name',
                'creator:id,name',
                'updater:id,name',
            ])
            ->find($id);

        return $model ? CategoryMapper::toEntity($model) : null;
    }

    public function findBySlug(string $slug, bool $includeInactive = false): ?Category
    {
        $slug = $this->normalizePath($slug);

        if ($slug === '') {
            return null;
        }

        $model = $this->query($includeInactive)
            ->with([
                'childrenTree' => fn ($query) => $includeInactive ? $query : $query->active(),
                'parent:id,name',
                'creator:id,name',
                'updater:id,name',
            ])
            ->where('slug', $slug)
            ->first();

        return $model ? CategoryMapper::toEntity($model) : null;
    }

    public function findByPath(string $path, bool $includeInactive = false): ?Category
    {
        $path = $this->normalizePath($path);

        if ($path === '') {
            return null;
        }

        $model = $this->query($includeInactive)
            ->with([
                'childrenTree' => fn ($query) => $includeInactive ? $query : $query->active(),
                'parent:id,name',
                'creator:id,name',
                'updater:id,name',
            ])
            ->where(function (Builder $query) use ($path): void {
                $query->where('full_slug', $path);

                if (! str_contains($path, '/')) {
                    $query->orWhere('slug', $path);
                }
            })
            ->first();

        return $model ? CategoryMapper::toEntity($model) : null;
    }

    public function findByFullSlug(string $fullSlug, bool $includeInactive = false): ?Category
    {
        return $this->findByPath($fullSlug, $includeInactive);
    }

    public function listTree(bool $includeInactive = false): array
    {
        return $this->buildTreeFromRows(
            $this->withAuditInfo($this->categoryRows(false, $includeInactive))
        );
    }

    public function listMenuTree(): array
    {
        return $this->buildTreeFromRows(
            $this->withAuditInfo($this->categoryRows(true, false))
        );
    }

    public function findChildrenByParentId(int $parentId, bool $includeInactive = true): array
    {
        return $this->query($includeInactive)
            ->where('parent_id', $parentId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (CategoryModel $model): Category => CategoryMapper::toEntity($model))
            ->all();
    }

    public function isDescendantOf(int $categoryId, int $possibleDescendantId): bool
    {
        if ($categoryId === $possibleDescendantId) {
            return false;
        }

        $current = CategoryModel::query()->find($possibleDescendantId);

        while ($current && $current->parent_id !== null) {
            if ((int) $current->parent_id === $categoryId) {
                return true;
            }

            $current = CategoryModel::query()->find((int) $current->parent_id);
        }

        return false;
    }

    public function hasChildren(int $id): bool
    {
        return CategoryModel::query()
            ->where('parent_id', $id)
            ->exists();
    }

    public function maxDepthFrom(int $categoryId): int
    {
        $childIds = CategoryModel::query()
            ->where('parent_id', $categoryId)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($childIds === []) {
            return 1;
        }

        $maxDepth = 1;

        foreach ($childIds as $childId) {
            $maxDepth = max($maxDepth, 1 + $this->maxDepthFrom($childId));
        }

        return $maxDepth;
    }

    public function nameExists(
        ?int $parentId,
        string $name,
        ?int $ignoreId = null
    ): bool {
        return CategoryModel::withTrashed()
            ->when(
                $parentId === null,
                fn (Builder $query) => $query->whereNull('parent_id'),
                fn (Builder $query) => $query->where('parent_id', $parentId)
            )
            ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower(trim($name))])
            ->when($ignoreId !== null, fn (Builder $query) => $query->where($query->getModel()->getQualifiedKeyName(), '!=', $ignoreId))
            ->exists();
    }

    public function save(Category $category): Category
    {
        $model = $category->id()
            ? CategoryModel::query()->findOrFail($category->id())
            : new CategoryModel;

        $model->parent_id = $category->parentId();
        $model->parent_scope_id = $category->parentId() ?? 0;
        $model->level = $category->level();
        $model->sort_order = $category->sortOrder();
        $model->is_active = $category->isActive();
        $model->is_visible_in_menu = $category->isVisibleInMenu();
        $model->name = $category->name();
        $model->slug = $category->slug();
        $model->full_slug = $category->fullSlug();
        $model->image_url = $category->imageUrl();
        $model->save();

        $this->clearCache();

        return CategoryMapper::toEntity(
            $model->refresh()->load('childrenTree')
        );
    }

    /**
     * Hapus kategori beserta SELURUH turunannya (level 2 dan 3). Dipakai oleh
     * DeleteCategoryUseCase supaya tidak ada kategori anak yang yatim.
     */
    public function deleteSubtree(int $id): bool
    {
        $model = CategoryModel::query()->find($id);

        if (! $model) {
            return false;
        }

        $ids = $this->subtreeIds($id);
        $deleted = CategoryModel::query()->whereIn('id', $ids)->delete() > 0;

        if ($deleted) {
            $this->clearCache();
        }

        return (bool) $deleted;
    }

    /** @return array<int, int> id kategori ini + semua turunannya */
    private function subtreeIds(int $id): array
    {
        $ids = [$id];
        $queue = [$id];

        while ($queue !== []) {
            $current = (int) array_shift($queue);
            $children = CategoryModel::query()
                ->where('parent_id', $current)
                ->pluck('id')
                ->all();

            foreach ($children as $child) {
                $childId = (int) $child;
                if (! in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $ids;
    }

    public function delete(int $id): bool
    {
        $model = CategoryModel::query()->find($id);

        if (! $model) {
            return false;
        }

        $deleted = (bool) $model->delete();

        if ($deleted) {
            $this->clearCache();
        }

        return $deleted;
    }

    private function query(bool $includeInactive): Builder
    {
        $query = CategoryModel::query();

        if ($includeInactive) {
            return $query;
        }

        return $query->active();
    }

    private function normalizePath(string $path): string
    {
        return trim(rawurldecode($path), '/');
    }

    private function categoryRows(bool $menuOnly, bool $includeInactive): array
    {
        return Cache::remember(
            $this->categoryRowsCacheKey($menuOnly, $includeInactive),
            now()->addHour(),
            function () use ($menuOnly, $includeInactive): array {
                return $this->query($includeInactive)
                    ->select([
                        'id',
                        'parent_id',
                        'parent_scope_id',
                        'level',
                        'sort_order',
                        'is_active',
                        'is_visible_in_menu',
                        'name',
                        'slug',
                        'full_slug',
                        'image_url',
                        'created_by',
                        'updated_by',
                        'created_at',
                        'updated_at',
                    ])
                    ->withCount([
                        'products' => fn ($query) => $includeInactive
                            ? $query
                            : $query->where('products.is_active', true),
                    ])
                    ->where('level', '<=', 3)
                    ->when($menuOnly, fn (Builder $query) => $query->where('is_visible_in_menu', true))
                    ->orderBy('level')
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get()
                    ->map(fn (CategoryModel $model): array => [
                        'id' => (int) $model->id,
                        'parent_id' => $model->parent_id !== null ? (int) $model->parent_id : null,
                        'parent_scope_id' => (int) ($model->parent_scope_id ?? 0),
                        'level' => (int) $model->level,
                        'sort_order' => (int) $model->sort_order,
                        'is_active' => (bool) $model->is_active,
                        'is_visible_in_menu' => (bool) $model->is_visible_in_menu,
                        'name' => (string) $model->name,
                        'slug' => (string) $model->slug,
                        'full_slug' => (string) $model->full_slug,
                        'image_url' => $model->image_url,
                        'created_by' => $model->created_by,
                        'updated_by' => $model->updated_by,
                        'created_at' => $model->created_at?->toDateTimeString(),
                        'updated_at' => $model->updated_at?->toDateTimeString(),
                        'products_count' => (int) ($model->products_count ?? 0),
                    ])
                    ->all();
            }
        );
    }

    private const CACHE_KEY_MENU_ACTIVE = 'catalog_categories_menu_rows_active_v6';

    private const CACHE_KEY_TREE_MANAGE = 'catalog_categories_tree_rows_manage_v6';

    private const CACHE_KEY_TREE_ACTIVE = 'catalog_categories_tree_rows_active_v6';

    private function categoryRowsCacheKey(bool $menuOnly, bool $includeInactive): string
    {
        if ($menuOnly) {
            return self::CACHE_KEY_MENU_ACTIVE;
        }

        return $includeInactive
            ? self::CACHE_KEY_TREE_MANAGE
            : self::CACHE_KEY_TREE_ACTIVE;
    }

    /**
     * Lengkapi baris kategori dengan nama relasi audit & induk, supaya halaman
     * data admin menampilkan kolom database apa adanya tanpa menampilkan UUID.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function withAuditInfo(array $rows): array
    {
        $names = [];
        $userIds = [];

        foreach ($rows as $row) {
            foreach (['created_by', 'updated_by'] as $column) {
                $value = $row[$column] ?? null;

                if (is_string($value) && $value !== '') {
                    $userIds[$value] = $value;
                }
            }
        }

        if ($userIds !== []) {
            $names = DB::table('users')
                ->whereIn('id', array_values($userIds))
                ->pluck('name', 'id')
                ->all();
        }

        $byId = [];

        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row['name'];
        }

        return array_map(function (array $row) use ($names, $byId): array {
            $createdBy = $row['created_by'] ?? null;
            $updatedBy = $row['updated_by'] ?? null;
            $parentId = $row['parent_id'] ?? null;

            $row['created_by_user'] = is_string($createdBy) && $createdBy !== ''
                ? ['id' => $createdBy, 'name' => $names[$createdBy] ?? null]
                : null;
            $row['updated_by_user'] = is_string($updatedBy) && $updatedBy !== ''
                ? ['id' => $updatedBy, 'name' => $names[$updatedBy] ?? null]
                : null;
            $row['parent'] = $parentId !== null && isset($byId[(int) $parentId])
                ? ['id' => (int) $parentId, 'name' => $byId[(int) $parentId]]
                : null;

            unset($row['created_by'], $row['updated_by']);

            return $row;
        }, $rows);
    }

    private function buildTreeFromRows(array $rows): array
    {
        $entities = [];
        $roots = [];

        foreach ($rows as $row) {
            $entities[(int) $row['id']] = CategoryMapper::toEntityFromArray($row);
        }

        foreach ($entities as $entity) {
            $parentId = $entity->parentId();

            if ($parentId !== null && isset($entities[$parentId])) {
                $entities[$parentId]->addChild($entity);

                continue;
            }

            $roots[] = $entity;
        }

        return $roots;
    }

    /**
     * Pembersih cache tree kategori yang bisa dipanggil dari luar repository.
     * Dipakai jalur tulis yang tidak lewat `save()` (mis. import Excel lewat
     * CategoryTreeService), supaya data baru langsung terlihat di admin.
     */
    public static function forgetTreeCache(): void
    {
        Cache::forget(self::CACHE_KEY_TREE_MANAGE);
        Cache::forget(self::CACHE_KEY_TREE_ACTIVE);
        Cache::forget(self::CACHE_KEY_MENU_ACTIVE);
    }

    private function clearCache(): void
    {
        // Harus memakai konstanta yang sama dengan categoryRowsCacheKey(), kalau
        // tidak, cache tree tidak pernah dibuang dan kategori baru/ubahan tidak
        // muncul di daftar (dan pencarian/filter memakai data lama).
        Cache::forget(self::CACHE_KEY_TREE_MANAGE);
        Cache::forget(self::CACHE_KEY_TREE_ACTIVE);
        Cache::forget(self::CACHE_KEY_MENU_ACTIVE);

        // Bersihkan juga kunci versi lama agar tidak menyisakan data basi.
        foreach (['v4', 'v5'] as $legacy) {
            Cache::forget("catalog_categories_tree_rows_manage_{$legacy}");
            Cache::forget("catalog_categories_tree_rows_active_{$legacy}");
            Cache::forget("catalog_categories_menu_rows_active_{$legacy}");
        }
    }
}
