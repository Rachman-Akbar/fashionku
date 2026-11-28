<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Product\Presentation\Http\Resources;

use App\Domains\Catalog\Product\Domain\Entities\ProductVariant;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Mappers\ProductMapper;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductModel;
use App\Domains\Shared\Settings\Application\Services\AppSettingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $product = $this->resource instanceof ProductModel
            ? ProductMapper::toEntity($this->resource)
            : $this->resource;
        $variants = $product->variants();
        $targetVariant = null;

        foreach ($variants as $variant) {
            if ($variant instanceof ProductVariant && $variant->isDefault()) {
                $targetVariant = $variant;
                break;
            }
        }

        if ($targetVariant === null && $variants !== []) {
            $targetVariant = $variants[0];
        }

        $internal = ProductVariantResource::isInternalRequest($request);
        $available = $targetVariant ? $targetVariant->availableStock() : 0;
        $targetMaxOrderQty = $targetVariant ? $targetVariant->maxOrderQty() : 999999;
        $targetAllowsPreorder = $targetVariant ? $targetVariant->allowsPreorder() : false;
        $targetMinStock = $targetVariant ? $targetVariant->minStock() : 0;
        // Marketplace single-store: profil toko diambil dari `app_settings`
        // (di-cache per-request oleh AppSettingService), bukan dari tabel multi-store.
        $storeProfile = app(AppSettingService::class)->storeProfile();

        return [
            'id' => $product->id(),
            'code' => $product->code(),
            'store_name' => (string) ($storeProfile['name'] ?? ''),
            'store_city' => $storeProfile['city'] ?? null,
            'store_province' => $storeProfile['province'] ?? null,
            'primary_category_id' => $product->primaryCategoryId(),
            'name' => $product->name(),
            'slug' => $product->slug(),
            'sku' => $targetVariant ? $targetVariant->sku() : null,
            'price' => $targetVariant ? $targetVariant->price() : 0.0,
            'stock' => $targetVariant ? $targetVariant->stock() : 0,
            'available_stock' => $available,
            'allows_preorder' => (bool) $targetAllowsPreorder,
            'max_order_qty' => $targetMaxOrderQty,
            'min_stock' => $targetMinStock,
            'po_stock' => $internal && $targetVariant ? $targetVariant->poStock() : null,
            'preorder_limit' => $internal && $targetVariant ? $targetVariant->preorderLimit() : null,
            'total_stock' => $internal && $targetVariant ? $targetVariant->totalStock() : $available,
            'average_rating' => $product->averageRating(),
            'review_count' => $product->reviewCount(),
            'sold_count' => $product->soldCount(),
            'description' => $product->description(),
            'brand' => $product->brand(),
            'unit' => $product->unit(),
            'thumbnail' => $product->thumbnail(),
            'is_active' => $product->isActive(),
            'category_ids' => $product->categoryIds(),
            'images' => ProductImageResource::collection($product->images()),
            'attribute_values' => ProductAttributeValueResource::collection($product->attributeValues()),
            'variants' => ProductVariantResource::collection($product->variants()),
            'created_at' => $product->createdAt(),
            'updated_at' => $product->updatedAt(),
            'created_by_user' => $this->auditUser($request, 'created_by'),
            'updated_by_user' => $this->auditUser($request, 'updated_by'),
        ];
    }

    /**
     * Kolom audit `created_by`/`updated_by` ditampilkan sebagai nama user,
     * bukan UUID. Peta nama disiapkan oleh query daftar produk.
     */
    private function auditUser(Request $request, string $column): ?array
    {
        $id = $this->resource instanceof ProductModel ? $this->resource->getAttribute($column) : null;

        if ((! is_string($id) || $id === '') && $this->resource instanceof \App\Domains\Catalog\Product\Domain\Entities\Product) {
            $id = $column === 'created_by' ? $this->resource->createdBy() : $this->resource->updatedBy();
        }

        if (! is_string($id) || $id === '') {
            return null;
        }

        $names = $request->attributes->get('audit_user_names', []);

        return ['id' => $id, 'name' => is_array($names) ? ($names[$id] ?? null) : null];
    }
}
