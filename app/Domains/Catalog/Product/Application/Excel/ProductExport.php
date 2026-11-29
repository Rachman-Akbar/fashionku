<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Product\Application\Excel;

use App\Domains\Catalog\Product\Costing\Infrastructure\Persistence\Models\ProductCostingModel;
use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductModel;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Export produk dalam SATU sheet dengan susunan kolom yang sama persis seperti
 * template impor (ProductTemplateExport::PRODUCT_HEADINGS), sehingga file hasil
 * export dapat langsung diedit lalu diimpor kembali tanpa kehilangan data.
 *
 * Kolom mencakup data umum, stok, HPP (biaya & resep tingkat produk), serta
 * harga jual tiap varian.
 */
class ProductExport implements Export, WithMultipleSheets
{
    public function __construct(protected ?Collection $products = null) {}

    public function sheets(): array
    {
        $products = $this->products ?? ProductModel::query()
            ->with([
                'primaryCategory.parent.parent',
                'attributeValues.attribute',
                'variants.values.attribute',
            ])
            ->orderBy('name')
            ->get();

        return [
            'produk' => new ProductSheet($products),
        ];
    }
}

final class ProductSheet extends BaseExport implements WithTitle
{
    public function title(): string
    {
        return 'produk';
    }

    protected int $imageColumnIndex = 1;

    protected string $imagePathColumn = 'thumbnail';

    protected int $imageWidth = 80;

    protected int $imageHeight = 80;

    public function __construct(private Collection $products) {}

    private ?Collection $cachedRows = null;

    public function collection(): Collection
    {
        // collection() dipanggil beberapa kali oleh PhpSpreadsheet (FromCollection
        // + WithDrawings). Tanpa cache, seluruh produk direkonstruksi 2x lipat
        // sehingga export besar jadi lambat.
        if ($this->cachedRows !== null) {
            return $this->cachedRows;
        }

        $rows = collect();

        $productIds = $this->products->pluck('id')->filter()->values();
        $variantIds = $this->products->flatMap(fn ($product) => $product->variants->pluck('id'))->filter()->values();

        $costingByProduct = ProductCostingModel::query()
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy('product_id');

        $productMaterials = $productIds->isEmpty()
            ? collect()
            : DB::table('product_materials as pm')
                ->join('raw_materials as rm', 'rm.id', '=', 'pm.raw_material_id')
                ->whereIn('pm.product_id', $productIds)
                ->select('pm.product_id', 'rm.code as code', 'pm.quantity')
                ->get()
                ->groupBy('product_id');

        $variantMaterials = $variantIds->isEmpty()
            ? collect()
            : DB::table('product_variant_materials as pvm')
                ->join('raw_materials as rm', 'rm.id', '=', 'pvm.raw_material_id')
                ->whereIn('pvm.variant_id', $variantIds)
                ->select('pvm.variant_id', 'rm.code as code', 'pvm.quantity')
                ->get()
                ->groupBy('variant_id');

        foreach ($this->products as $product) {
            $costing = $costingByProduct->get($product->id);

            [$recipeCodes, $recipeQuantities] = $this->recipeLists($productMaterials->get($product->id, collect()));

            $productAttributes = $this->attributesToString($product->attributeValues ?? collect());

            $variants = $product->variants->isNotEmpty() ? $product->variants : collect([null]);

            foreach ($variants as $variant) {
                $variantAttributes = $variant
                    ? $this->attributesToString($variant->values)
                    : '';

                $rows->push([
                    // 'thumbnail' = path lokal mentah (dipakai WithDrawings),
                    // 'image_cell' = nilai sel yang bisa dibaca ulang saat import.
                    'thumbnail' => $product->thumbnail ?? '',
                    'image_cell' => $this->imageCellValue($product->thumbnail),
                    'name' => $product->name ?? '',
                    'kategori' => $product->primaryCategory?->name ?? '',
                    'sku' => $variant?->sku ?? '',
                    'variant_name' => $variant?->name ?? '',
                    'variant_attributes' => $variantAttributes,
                    'price' => $variant?->price ?? 0,
                    'brand' => $product->brand ?? '',
                    'unit' => $product->unit ?? '',
                    'description' => $product->description ?? '',
                    'active' => $product->is_active ? 'ya' : 'tidak',
                    'product_attributes' => $productAttributes,
                    'stock' => $variant?->stock ?? '',
                    'po_stock' => $variant?->po_stock ?? '',
                    'min_stock' => $variant?->min_stock ?? '',
                    'max_order' => $variant?->max_order_qty ?? '',
                    'labor' => $costing?->labor_cost ?? '',
                    'overhead' => $costing?->overhead_cost ?? '',
                    'other' => $costing?->other_cost ?? '',
                    'yield' => $costing?->yield_quantity ?? '',
                    'margin' => $costing?->margin_percent ?? '',
                    'recipe_codes' => $recipeCodes,
                    'recipe_quantities' => $recipeQuantities,
                ]);

                // Resep bahan khusus varian ditulis pada baris terpisah (satu
                // bahan per baris) mengikuti format template impor.
                if ($variant) {
                    foreach ($variantMaterials->get($variant->id, collect()) as $material) {
                        $rows->push([
                            'thumbnail' => '',
                            'image_cell' => '',
                            'name' => $product->name ?? '',
                            'kategori' => '',
                            'sku' => $variant->sku ?? '',
                            'variant_name' => '',
                            'variant_attributes' => '',
                            'price' => '',
                            'brand' => '',
                            'unit' => '',
                            'description' => '',
                            'active' => '',
                            'product_attributes' => '',
                            'stock' => '',
                            'po_stock' => '',
                            'min_stock' => '',
                            'max_order' => '',
                            'labor' => '',
                            'overhead' => '',
                            'other' => '',
                            'yield' => '',
                            'margin' => '',
                            'recipe_codes' => '',
                            'recipe_quantities' => '',
                            'variant_material_code' => (string) $material->code,
                            'variant_material_qty' => (float) $material->quantity,
                        ]);
                    }
                }
            }
        }

        return $this->cachedRows = $rows;
    }

    /**
     * Kolom gambar harus bisa dibaca ulang saat import. Gambar yang tersimpan
     * di disk lokal ditulis sebagai URL absolut (selain tetap disematkan
     * sebagai drawing), dan thumbnail berupa URL eksternal ditulis apa adanya.
     */
    private function imageCellValue(?string $thumbnail): string
    {
        $thumbnail = trim((string) $thumbnail);
        if ($thumbnail === '') {
            return '';
        }
        if (str_starts_with($thumbnail, 'http://') || str_starts_with($thumbnail, 'https://')) {
            return $thumbnail;
        }

        return url('storage/'.ltrim($thumbnail, '/'));
    }

    private function attributesToString(Collection $values): string
    {
        return $values
            ->map(fn ($value): string => Str::lower(trim((string) $value->attribute?->name)).':'.trim((string) $value->value))
            ->implode(', ');
    }

    /**
     * @return array{0: string, 1: string} daftar kode & kuantitas resep tingkat
     *                                           produk, dipisah titik koma (;).
     */
    private function recipeLists(Collection $materials): array
    {
        $codes = [];
        $quantities = [];

        foreach ($materials as $material) {
            $codes[] = (string) $material->code;
            $quantities[] = (string) (float) $material->quantity;
        }

        return [implode('; ', $codes), implode('; ', $quantities)];
    }

    public function headings(): array
    {
        return ProductTemplateExport::PRODUCT_HEADINGS;
    }

    public function map($row): array
    {
        return [
            $row['name'],
            $row['image_cell'],
            $row['kategori'],
            $row['sku'],
            $row['variant_name'],
            $row['variant_attributes'],
            $row['price'],
            $row['brand'],
            $row['unit'],
            $row['description'],
            $row['active'],
            $row['product_attributes'],
            $row['stock'],
            $row['po_stock'],
            $row['min_stock'],
            $row['max_order'],
            $row['labor'],
            $row['overhead'],
            $row['other'],
            $row['yield'],
            $row['margin'],
            'tidak',
            'tidak',
            $row['recipe_codes'],
            $row['recipe_quantities'],
            $row['variant_material_code'] ?? '',
            $row['variant_material_qty'] ?? '',
        ];
    }
}