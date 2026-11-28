<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Product\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

final class ProductVariantModel extends Model
{
    protected $table = 'product_variants';

    protected $fillable = [
        'product_id',
        'sku',
        'name',
        'price',
        'price_original',
        'price_sale',
        'stock',
        'po_stock',
        'preorder_limit',
        'max_order_qty',
        'is_default',
        'min_stock',
        'hpp',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'price' => 'decimal:2',
        'price_original' => 'decimal:2',
        'price_sale' => 'decimal:2',
        'hpp' => 'decimal:4',
        'stock' => 'integer',
        'po_stock' => 'integer',
        'preorder_limit' => 'integer',
        'max_order_qty' => 'integer',
        'is_default' => 'boolean',
        'min_stock' => 'integer',
    ];

    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): string => trim((string) preg_replace('/\s+/u', ' ', (string) $value))
        );
    }

    public function product()
    {
        return $this->belongsTo(ProductModel::class, 'product_id');
    }

    public function values()
    {
        return $this->hasMany(ProductVariantValueModel::class, 'variant_id');
    }

    public function materials()
    {
        return $this->hasMany(ProductVariantMaterialModel::class, 'variant_id');
    }

    public function totalStock(): int
    {
        return (int) $this->stock + (int) $this->po_stock;
    }
}
