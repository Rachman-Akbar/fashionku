<?php

declare(strict_types=1);

namespace App\Domains\Catalog\Product\Costing\Application\Services;

use App\Domains\Catalog\Product\Costing\Infrastructure\Persistence\Models\ProductCostingImpactModel;
use App\Domains\Catalog\Product\Costing\Infrastructure\Persistence\Models\ProductCostingModel;
use App\Domains\Seller\Inventory\Infrastructure\Persistence\Models\RawMaterialModel;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ProductCostingService
{
    public function get(int $productId): array
    {
        $product = DB::table('products')->where('id', $productId)->first();
        if (! $product) {
            throw new InvalidArgumentException('Produk tidak ditemukan.');
        }

        $costing = ProductCostingModel::query()->where('product_id', $productId)->first();
        $materials = DB::table('product_materials as pm')
            ->join('raw_materials as rm', 'rm.id', '=', 'pm.raw_material_id')
            ->where('pm.product_id', $productId)
            ->whereNull('rm.deleted_at')
            ->select('pm.*', 'rm.name as material_name', 'rm.code as material_code', 'rm.unit', 'rm.stock as material_stock', 'rm.average_cost as current_unit_cost')
            ->orderBy('rm.name')
            ->get();
        $variantCostings = [];
        $variantRows = DB::table('product_variants as pv')
            ->leftJoin('product_variant_materials as pvm', 'pvm.variant_id', '=', 'pv.id')
            ->leftJoin('raw_materials as rm', function ($join): void {
                $join->on('rm.id', '=', 'pvm.raw_material_id')
                    ->whereNull('rm.deleted_at');
            })
            ->where('pv.product_id', $productId)
            ->select([
                'pv.id as variant_id',
                'pv.name as variant_name',
                'pv.sku as variant_sku',
                'pv.hpp as variant_hpp',
                'pvm.raw_material_id',
                'pvm.quantity',
                'pvm.unit_cost',
                'pvm.total_cost',
                'rm.name as material_name',
                'rm.code as material_code',
                'rm.unit',
                'rm.stock as material_stock',
                'rm.average_cost as current_unit_cost',
            ])
            ->orderBy('pv.id')
            ->orderBy('rm.name')
            ->get();

        foreach ($variantRows as $row) {
            $variantId = (int) $row->variant_id;
            $variantCostings[$variantId] ??= [
                'variant_id' => $variantId,
                'variant_name' => $row->variant_name,
                'variant_sku' => $row->variant_sku,
                'hpp' => (float) $row->variant_hpp,
                'materials' => [],
            ];

            if ($row->raw_material_id !== null) {
                $variantCostings[$variantId]['materials'][] = [
                    'raw_material_id' => (int) $row->raw_material_id,
                    'quantity' => (float) $row->quantity,
                    'unit_cost' => (float) $row->unit_cost,
                    'total_cost' => (float) $row->total_cost,
                    'material_name' => $row->material_name,
                    'material_code' => $row->material_code,
                    'unit' => $row->unit,
                    'material_stock' => (float) ($row->material_stock ?? 0),
                    'current_unit_cost' => (float) ($row->current_unit_cost ?? 0),
                ];
            }
        }

        return [
            'costing' => $costing,
            'materials' => $materials,
            'variant_costings' => array_values($variantCostings),
        ];
    }

    public function save(int $productId, array $data): array
    {
        return DB::transaction(function () use ($productId, $data): array {
            $product = DB::table('products')->where('id', $productId)->lockForUpdate()->first();
            if (! $product) {
                throw new InvalidArgumentException('Produk tidak ditemukan.');
            }

            $existingCosting = ProductCostingModel::query()
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();
            $oldMaterialCost = (float) ($existingCosting?->material_cost ?? 0);
            $oldHpp = (float) ($existingCosting?->hpp ?? 0);
            $oldSuggestedPrice = (float) ($existingCosting?->suggested_price ?? 0);
            $defaultVariant = $existingCosting ? null : DB::table('product_variants')
                ->where('product_id', $productId)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first(['price']);
            $oldSellingPrice = $existingCosting
                ? (float) $existingCosting->selling_price
                : (float) ($defaultVariant?->price ?? 0);

            DB::table('product_materials')->where('product_id', $productId)->delete();
            $materialCost = 0.0;
            $materialIds = [];

            foreach ($data['materials'] ?? [] as $row) {
                $rawMaterialId = (int) $row['raw_material_id'];
                if (isset($materialIds[$rawMaterialId])) {
                    throw new InvalidArgumentException('Bahan baku yang sama tidak boleh dipilih lebih dari satu kali.');
                }
                $materialIds[$rawMaterialId] = true;

                $material = RawMaterialModel::query()->whereKey($rawMaterialId)->where('is_active', true)->lockForUpdate()->first();
                if (! $material) {
                    throw new InvalidArgumentException('Bahan baku produk tidak valid atau tidak aktif.');
                }

                $quantity = (float) $row['quantity'];
                if ($quantity <= 0) {
                    throw new InvalidArgumentException('Jumlah pemakaian bahan baku harus lebih besar dari nol.');
                }

                $unitCost = max(0, (float) $material->average_cost);
                $totalCost = $quantity * $unitCost;
                $materialCost += $totalCost;

                DB::table('product_materials')->insert([
                    'product_id' => $productId,
                    'raw_material_id' => $material->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'total_cost' => $totalCost,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $labor = max(0, (float) ($data['labor_cost'] ?? 0));
            $overhead = max(0, (float) ($data['overhead_cost'] ?? 0));
            $other = max(0, (float) ($data['other_cost'] ?? 0));
            // Biaya resep dihitung untuk SATU kali produksi, lalu dibagi hasil
            // jadi (yield) agar HPP yang tersimpan adalah HPP per unit.
            $yieldQuantity = max(0.0001, (float) ($data['yield_quantity'] ?? 1));
            $batchCost = $materialCost + $labor + $overhead + $other;
            $hpp = $batchCost / $yieldQuantity;
            $margin = max(0, (float) ($data['margin_percent'] ?? 0));
            $suggested = round($hpp * (1 + $margin / 100), 2);
            $selling = array_key_exists('selling_price', $data) && $data['selling_price'] !== null && $data['selling_price'] !== ''
                ? max(0, (float) $data['selling_price'])
                : $suggested;

            ProductCostingModel::query()->updateOrCreate(
                ['product_id' => $productId],
                [
                    'material_cost' => $materialCost,
                    'labor_cost' => $labor,
                    'overhead_cost' => $overhead,
                    'other_cost' => $other,
                    'yield_quantity' => $yieldQuantity,
                    'hpp' => $hpp,
                    'margin_percent' => $margin,
                    'suggested_price' => $suggested,
                    'selling_price' => $selling,
                ]
            );
            $this->refreshVariantHpps($productId);

            $changeAmount = $hpp - $oldHpp;
            $costingChanged = abs($materialCost - $oldMaterialCost) >= 0.0001
                || abs($changeAmount) >= 0.0001
                || abs($suggested - $oldSuggestedPrice) >= 0.01;
            $sellingPriceChanged = abs($selling - $oldSellingPrice) >= 0.01;

            if (! $existingCosting || $costingChanged || $sellingPriceChanged) {
                ProductCostingImpactModel::query()->create([
                    'product_id' => $productId,
                    'raw_material_id' => null,
                    'raw_material_cost_history_id' => null,
                    'old_material_cost' => $oldMaterialCost,
                    'new_material_cost' => $materialCost,
                    'old_hpp' => $oldHpp,
                    'new_hpp' => $hpp,
                    'hpp_change_amount' => $changeAmount,
                    'hpp_change_percent' => $oldHpp > 0 ? ($changeAmount / $oldHpp) * 100 : ($hpp > 0 ? 100 : 0),
                    'old_suggested_price' => $oldSuggestedPrice,
                    'new_suggested_price' => $suggested,
                    'old_selling_price' => $oldSellingPrice,
                    'new_selling_price' => $selling,
                    'trigger_type' => $costingChanged ? 'product_costing_change' : 'product_price_change',
                    'occurred_at' => now(),
                ]);
            }

            if ($data['apply_to_variants'] ?? false) {
                $variantSellingPrices = [];
                foreach ($data['variant_selling_prices'] ?? [] as $variantPrice) {
                    $variantId = (int) $variantPrice['variant_id'];
                    if (isset($variantSellingPrices[$variantId])) {
                        throw new InvalidArgumentException('Harga saran untuk varian yang sama tidak boleh dikirim lebih dari satu kali.');
                    }
                    $variantSellingPrices[$variantId] = max(0, (float) $variantPrice['selling_price']);
                }

                $variants = DB::table('product_variants')
                    ->where('product_id', $productId)
                    ->select('id', 'hpp')
                    ->get();
                $matchedVariantIds = [];

                foreach ($variants as $variant) {
                    $variantId = (int) $variant->id;
                    $variantSelling = $variantSellingPrices[$variantId]
                        ?? round((float) $variant->hpp * (1 + $margin / 100));
                    $matchedVariantIds[$variantId] = true;
                    if ($variantSelling <= 0) {
                        continue;
                    }
                    DB::table('product_variants')->where('id', $variantId)->update([
                        'price' => $variantSelling,
                        'price_original' => null,
                        'price_sale' => null,
                        'updated_at' => now(),
                    ]);
                }

                if (array_diff_key($variantSellingPrices, $matchedVariantIds) !== []) {
                    throw new InvalidArgumentException('Harga saran dikirim untuk varian yang bukan bagian dari produk ini.');
                }
            }

            return $this->get($productId);
        });
    }

    public function saveVariantCostings(int $productId, array $variantCostings): array
    {
        return DB::transaction(function () use ($productId, $variantCostings): array {
            $product = DB::table('products')->where('id', $productId)->lockForUpdate()->first();
            if (! $product) {
                throw new InvalidArgumentException('Produk tidak ditemukan.');
            }

            $savedVariantIds = [];

            foreach ($variantCostings as $variantCosting) {
                $variantId = (int) $variantCosting['variant_id'];
                if (isset($savedVariantIds[$variantId])) {
                    throw new InvalidArgumentException('Varian yang sama tidak boleh dikirim lebih dari satu kali.');
                }
                $savedVariantIds[$variantId] = true;

                $variant = DB::table('product_variants')
                    ->where('product_id', $productId)
                    ->where('id', $variantId)
                    ->lockForUpdate()
                    ->first(['id']);
                if (! $variant) {
                    throw new InvalidArgumentException('Varian HPP tidak ditemukan pada produk ini.');
                }

                DB::table('product_variant_materials')->where('variant_id', $variantId)->delete();
                $savedMaterialIds = [];

                foreach ($variantCosting['materials'] ?? [] as $materialRow) {
                    $rawMaterialId = (int) $materialRow['raw_material_id'];
                    if (isset($savedMaterialIds[$rawMaterialId])) {
                        throw new InvalidArgumentException('Bahan baku yang sama tidak boleh dipilih lebih dari satu kali pada satu varian.');
                    }
                    $savedMaterialIds[$rawMaterialId] = true;

                    $material = RawMaterialModel::query()
                        ->whereKey($rawMaterialId)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->first();
                    if (! $material) {
                        throw new InvalidArgumentException('Bahan baku varian tidak valid atau tidak aktif.');
                    }

                    $quantity = (float) $materialRow['quantity'];
                    if ($quantity <= 0) {
                        throw new InvalidArgumentException('Jumlah pemakaian bahan baku harus lebih besar dari nol.');
                    }

                    $unitCost = max(0, (float) $material->average_cost);
                    $totalCost = $quantity * $unitCost;

                    DB::table('product_variant_materials')->insert([
                        'variant_id' => $variantId,
                        'raw_material_id' => $rawMaterialId,
                        'quantity' => $quantity,
                        'unit_cost' => $unitCost,
                        'total_cost' => $totalCost,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

            }

            $this->refreshVariantHpps($productId);

            return $this->get($productId)['variant_costings'];
        });
    }

    public function refreshForRawMaterial(int $rawMaterialId, ?int $costHistoryId, mixed $occurredAt = null): int
    {
        $material = RawMaterialModel::query()->find($rawMaterialId);
        if (! $material) {
            return 0;
        }

        $productIds = DB::table('product_materials')
            ->where('raw_material_id', $rawMaterialId)
            ->pluck('product_id')
            ->merge(
                DB::table('product_variant_materials as pvm')
                    ->join('product_variants as pv', 'pv.id', '=', 'pvm.variant_id')
                    ->where('pvm.raw_material_id', $rawMaterialId)
                    ->pluck('pv.product_id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $updated = 0;

        foreach ($productIds as $productId) {
            DB::transaction(function () use ($material, $productId, $costHistoryId, $occurredAt, &$updated): void {
                $costing = ProductCostingModel::query()->where('product_id', $productId)->lockForUpdate()->first();
                $recipe = DB::table('product_materials')->where('product_id', $productId)->where('raw_material_id', $material->id)->lockForUpdate()->first();
                $variantRecipes = DB::table('product_variant_materials as pvm')
                    ->join('product_variants as pv', 'pv.id', '=', 'pvm.variant_id')
                    ->where('pv.product_id', $productId)
                    ->where('pvm.raw_material_id', $material->id)
                    ->select('pvm.*')
                    ->lockForUpdate()
                    ->get();

                if (! $recipe && $variantRecipes->isEmpty()) {
                    return;
                }

                $newUnitCost = max(0, (float) $material->average_cost);
                $productCostChanged = false;
                if ($recipe) {
                    $oldMaterialCost = (float) ($costing?->material_cost ?? 0);
                    $oldHpp = (float) ($costing?->hpp ?? 0);
                    $oldSuggested = (float) ($costing?->suggested_price ?? 0);
                    $newRecipeTotal = (float) $recipe->quantity * $newUnitCost;

                    DB::table('product_materials')->where('id', $recipe->id)->update([
                        'unit_cost' => $newUnitCost,
                        'total_cost' => $newRecipeTotal,
                        'updated_at' => now(),
                    ]);

                    if ($costing) {
                        $newMaterialCost = (float) DB::table('product_materials')->where('product_id', $productId)->sum('total_cost');
                        $yieldQuantity = max(0.0001, (float) ($costing->yield_quantity ?? 1));
                        $newHpp = ($newMaterialCost + (float) $costing->labor_cost + (float) $costing->overhead_cost + (float) $costing->other_cost) / $yieldQuantity;
                        $newSuggested = round($newHpp * (1 + (float) $costing->margin_percent / 100), 2);

                        $costing->forceFill([
                            'material_cost' => $newMaterialCost,
                            'hpp' => $newHpp,
                            'suggested_price' => $newSuggested,
                        ])->save();

                        if (abs($newHpp - $oldHpp) >= 0.0001 || abs($newMaterialCost - $oldMaterialCost) >= 0.0001) {
                            $changeAmount = $newHpp - $oldHpp;
                            $changePercent = $oldHpp > 0 ? ($changeAmount / $oldHpp) * 100 : ($newHpp > 0 ? 100 : 0);

                            ProductCostingImpactModel::query()->create([
                                'product_id' => $productId,
                                'raw_material_id' => $material->id,
                                'raw_material_cost_history_id' => $costHistoryId,
                                'old_material_cost' => $oldMaterialCost,
                                'new_material_cost' => $newMaterialCost,
                                'old_hpp' => $oldHpp,
                                'new_hpp' => $newHpp,
                                'hpp_change_amount' => $changeAmount,
                                'hpp_change_percent' => $changePercent,
                                'old_suggested_price' => $oldSuggested,
                                'new_suggested_price' => $newSuggested,
                                'trigger_type' => 'raw_material_cost_change',
                                'occurred_at' => $occurredAt ?: now(),
                            ]);
                            $productCostChanged = true;
                        }
                    }
                }

                foreach ($variantRecipes as $variantRecipe) {
                    DB::table('product_variant_materials')->where('id', $variantRecipe->id)->update([
                        'unit_cost' => $newUnitCost,
                        'total_cost' => (float) $variantRecipe->quantity * $newUnitCost,
                        'updated_at' => now(),
                    ]);
                }

                $oldVariantHpps = DB::table('product_variants')
                    ->where('product_id', $productId)
                    ->pluck('hpp', 'id');
                $this->refreshVariantHpps($productId);
                $newVariantHpps = DB::table('product_variants')
                    ->where('product_id', $productId)
                    ->pluck('hpp', 'id');
                $variantCostChanged = $newVariantHpps->contains(
                    fn ($newHpp, $variantId): bool => abs((float) $newHpp - (float) ($oldVariantHpps[$variantId] ?? 0)) >= 0.0001
                );

                if ($productCostChanged || $variantCostChanged) {
                    $updated++;
                }
            });
        }

        return $updated;
    }

    private function refreshVariantHpps(int $productId): void
    {
        $costing = ProductCostingModel::query()->where('product_id', $productId)->first();
        $yieldQuantity = max(0.0001, (float) ($costing?->yield_quantity ?? 1));
        $baseHpp = $costing
            ? ((float) $costing->material_cost + (float) $costing->labor_cost + (float) $costing->overhead_cost + (float) $costing->other_cost) / $yieldQuantity
            : 0.0;

        $variants = DB::table('product_variants')->where('product_id', $productId)->get(['id']);
        foreach ($variants as $variant) {
            $variantMaterialCost = (float) DB::table('product_variant_materials')
                ->where('variant_id', $variant->id)
                ->sum('total_cost');

            DB::table('product_variants')->where('id', $variant->id)->update([
                'hpp' => $baseHpp + $variantMaterialCost,
                'updated_at' => now(),
            ]);
        }
    }
}
