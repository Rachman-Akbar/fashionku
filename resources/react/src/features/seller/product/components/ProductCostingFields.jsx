import { forwardRef, useEffect, useImperativeHandle, useMemo, useState } from "react";
import { advancedError, useProductCosting, useRawMaterials, useSaveProductCosting, useSaveProductVariantCosting } from "@/features/advanced/services/advancedMarketplaceService";
import { Button } from "@/shared/components/ui/Button";
import { inputClassName } from "@/shared/components/form/FormField";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { QuantityInput } from "@/shared/components/form/QuantityInput";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { useFormDirty } from "@/shared/hooks/useFormDirty";
import { computeCostingTotals, computeVariantCostingTotals } from "@/features/seller/product/utils/costingMath";
import { toTitleCase } from "@/shared/utils/textFormatter";
import { toastError, toastSuccess } from "@/shared/utils/userFeedback";

const DEFAULT_COSTING = { materials: [], variant_costings: {}, labor_cost: 0, overhead_cost: 0, other_cost: 0, yield_quantity: 1, margin_percent: 30, apply_to_variants: false };

const COSTING_NUMERIC_KEYS = ["quantity", "labor_cost", "overhead_cost", "other_cost", "yield_quantity", "margin_percent"];

const compactInput = `${inputClassName} h-9`;

// Angka margin disimpan sebagai desimal ("29.0000"); tampilan dirapikan jadi
// "29" tanpa menghilangkan koma yang sedang diketik pengguna.
function trimZeros(raw) {
  const text = String(raw ?? "");
  if (!text.includes(".")) return text;
  return text.replace(/(\.\d*?)0+$/, "$1").replace(/\.$/, "");
}

function money(value) {
  return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value || 0));
}

function percent(value, digits = 2) {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: digits }).format(Number(value || 0));
}

function qty(value) {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: 4 }).format(Number(value || 0));
}

function variantCostingKey(variant, index) {
  if (variant.id) return `id:${variant.id}`;
  if (variant.clientId) return `client:${variant.clientId}`;
  return `index:${index}`;
}

function SectionTitle({ icon, title, action }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-2">
      <h2 className="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wide text-slate-500">
        <span className="material-symbols-outlined text-[16px] text-slate-400">{icon}</span>
        {title}
      </h2>
      {action ? <div className="flex items-center gap-1">{action}</div> : null}
    </div>
  );
}

function Stat({ label, value, hint, tone = "text-slate-900", size = "text-sm" }) {
  return (
    <div className="min-w-0">
      <p className="truncate text-[10px] font-extrabold uppercase tracking-wide text-slate-400">{label}</p>
      <p className={`truncate font-extrabold ${size} ${tone}`}>{value}</p>
      {hint ? <p className="truncate text-[10px] font-semibold text-slate-400">{hint}</p> : null}
    </div>
  );
}

function CompactField({ label, children, className = "" }) {
  return (
    <label className={`block ${className}`}>
      <span className="mb-1 block truncate text-[10px] font-extrabold uppercase tracking-wide text-slate-400">{label}</span>
      {children}
    </label>
  );
}

// Satu baris bahan baku dipakai bersama oleh resep umum dan resep varian.
// Stok & biaya satuan tidak lagi jadi kolom sendiri, cukup catatan kecil di
// bawah nama bahan supaya baris tetap ringkas di layar sempit.
function MaterialRow({ value, options, quantity, material, onSelect, onQuantityChange, onAddNext, onRemove, ariaLabel }) {
  const rowTotal = Number(quantity || 0) * Number(material?.average_cost || 0);
  const unit = material?.unit || "";
  const meta = material
    ? `Stok ${qty(material.stock ?? 0)} ${unit} · ${money(material.average_cost || 0)}${unit ? `/${unit}` : ""}`
    : "Pilih bahan untuk menghitung biaya";

  return (
    <div className="rounded-[10px] border border-slate-200 bg-white p-2 transition-colors hover:border-slate-300 sm:grid sm:grid-cols-[minmax(0,1fr)_104px_112px_32px] sm:items-start sm:gap-1.5">
      <div className="flex min-w-0 items-start gap-1.5 sm:block">
        <div className="min-w-0 flex-1">
          <SearchableSelect
            value={value}
            onChange={onSelect}
            options={options}
            placeholder="Pilih bahan"
            searchPlaceholder="Cari kode atau nama bahan"
            emptyText="Semua bahan aktif sudah dipakai"
            buttonClassName="h-9 text-xs"
            clearable
          />
          <p className="mt-1 truncate text-[10px] font-semibold text-slate-400" title={meta}>{meta}</p>
        </div>
        <button
          type="button"
          onClick={onRemove}
          className="flex h-9 w-8 shrink-0 items-center justify-center rounded-[8px] text-slate-300 transition-colors hover:bg-red-50 hover:text-red-600 sm:hidden"
          aria-label={`Hapus ${ariaLabel}`}
          title="Hapus bahan"
        >
          <span className="material-symbols-outlined text-[18px]">delete</span>
        </button>
      </div>

      <div className="mt-1.5 flex items-center gap-1.5 sm:mt-0 sm:contents">
        <QuantityInput
          decimal
          step="0.0001"
          min="0.0001"
          value={quantity}
          onChange={onQuantityChange}
          onKeyDown={(event) => {
            if (event.key === "Enter" && !event.defaultPrevented) {
              event.preventDefault();
              onAddNext?.();
            }
          }}
          className="h-9 text-xs"
          wrapperClassName="w-24 shrink-0 sm:w-auto"
          ariaLabel={ariaLabel}
        />
        <div className={`flex h-9 items-center justify-end rounded-[8px] px-2 text-xs font-extrabold ${rowTotal > 0 ? "bg-emerald-50 text-emerald-800" : "bg-slate-50 text-slate-400"}`} title="Jumlah × biaya satuan">
          {money(rowTotal)}
        </div>
        <button
          type="button"
          onClick={onRemove}
          className="hidden h-9 w-8 shrink-0 items-center justify-center rounded-[8px] text-slate-300 transition-colors hover:bg-red-50 hover:text-red-600 sm:flex"
          aria-label={`Hapus ${ariaLabel}`}
          title="Hapus bahan"
        >
          <span className="material-symbols-outlined text-[18px]">delete</span>
        </button>
      </div>
    </div>
  );
}

export const ProductCostingFields = forwardRef(function ProductCostingFields({ productId, value, onChange, onDirtyChange, onCreateRawMaterial, draftCosting = null, onStateChange, variants = [], mode = "simple", simplePrice = 0, simpleSku = "", unitLabel = "", onApplyPrice }, ref) {
  const createMode = !productId && typeof onChange === "function";
  const materialsQuery = useRawMaterials({ per_page: 100 });
  const costingQuery = useProductCosting(productId, Boolean(productId));
  const save = useSaveProductCosting();
  const saveVariantCosting = useSaveProductVariantCosting();
  const [form, setForm] = useState(DEFAULT_COSTING);
  const [baseline, setBaseline] = useState(DEFAULT_COSTING);
  const data = costingQuery.data || {};
  const hasLoadedCosting = Boolean(data.costing) || (data.materials && data.materials.length > 0);

  useEffect(() => {
    if (createMode || (!data.costing && !data.materials && !data.variant_costings)) return;
    const loaded = {
      materials: (data.materials || []).map((row) => ({ raw_material_id: row.raw_material_id, quantity: row.quantity })),
      variant_costings: Object.fromEntries((data.variant_costings || []).map((row) => [
        `id:${row.variant_id}`,
        { materials: (row.materials || []).map((material) => ({ raw_material_id: material.raw_material_id, quantity: material.quantity })) },
      ])),
      labor_cost: data.costing?.labor_cost || 0,
      overhead_cost: data.costing?.overhead_cost || 0,
      other_cost: data.costing?.other_cost || 0,
      yield_quantity: Number(data.costing?.yield_quantity) > 0 ? Number(data.costing.yield_quantity) : 1,
      margin_percent: data.costing?.margin_percent || 30,
      apply_to_variants: false,
    };
    // Draft dari tab editor (kalau ada) dipulihkan di atas data server supaya
    // perubahan HPP yang belum disimpan tidak hilang saat pindah tab.
    setForm(draftCosting ? { ...loaded, ...draftCosting } : loaded);
    setBaseline(loaded);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [createMode, data.costing, data.materials]);

  const activeForm = useMemo(() => (createMode ? { ...DEFAULT_COSTING, ...(value || {}) } : form), [createMode, form, value]);
  const dirty = useFormDirty(baseline, activeForm, { numericKeys: COSTING_NUMERIC_KEYS });
  const variantCostingDirty = useFormDirty(
    baseline.variant_costings || {},
    activeForm.variant_costings || {},
    { numericKeys: ["quantity"] },
  );

  function updateForm(updater) {
    if (createMode) {
      onChange(typeof updater === "function" ? updater(activeForm) : updater);
      return;
    }
    setForm(updater);
  }

  // Perhitungan biaya & harga harus dihitung lebih dulu sebelum dipakai hook
  // lain (dependency array React dievaluasi saat render, jadi urutan deklarasi
  // ini penting agar tidak kena "Cannot access before initialization").
  const materialOptions = useMemo(() => materialsQuery.data?.rows || [], [materialsQuery.data?.rows]);
  const activeMaterialOptions = useMemo(
    () => materialOptions.filter((item) => item.is_active !== false),
    [materialOptions],
  );
  const materialCost = useMemo(() => activeForm.materials.reduce((sum, row) => {
    const material = materialOptions.find((item) => Number(item.id) === Number(row.raw_material_id));
    return sum + Number(row.quantity || 0) * Number(material?.average_cost || 0);
  }, 0), [activeForm.materials, materialOptions]);
  const totals = useMemo(
    () => computeCostingTotals({
      materialCost,
      laborCost: activeForm.labor_cost,
      overheadCost: activeForm.overhead_cost,
      otherCost: activeForm.other_cost,
      marginPercent: activeForm.margin_percent,
      yieldQuantity: activeForm.yield_quantity,
    }),
    [materialCost, activeForm.labor_cost, activeForm.margin_percent, activeForm.other_cost, activeForm.overhead_cost, activeForm.yield_quantity],
  );
  const { hpp, marginPercent, suggestedWhole, profitPerUnit, batchCost, yieldQuantity } = totals;
  const applyToAll = Boolean(activeForm.apply_to_variants);
  const effectiveSellingPrice = suggestedWhole;
  const variantCostingTotals = useMemo(
    () => variants.map((variant, index) => {
      const key = variantCostingKey(variant, index);
      const recipe = activeForm.variant_costings?.[key] || {};
      const variantMaterialCost = (recipe.materials || []).reduce((sum, row) => {
        const material = materialOptions.find((item) => Number(item.id) === Number(row.raw_material_id));
        return sum + Number(row.quantity || 0) * Number(material?.average_cost || 0);
      }, 0);
      return {
        ...computeVariantCostingTotals({ generalHpp: hpp, variantMaterialCost, marginPercent }),
        materialCost: materialCost / yieldQuantity,
        laborCost: Number(activeForm.labor_cost || 0) / yieldQuantity,
        overheadCost: Number(activeForm.overhead_cost || 0) / yieldQuantity,
        otherCost: Number(activeForm.other_cost || 0) / yieldQuantity,
        variantMaterialCost,
      };
    }),
    [activeForm.labor_cost, activeForm.other_cost, activeForm.overhead_cost, activeForm.variant_costings, hpp, marginPercent, materialCost, materialOptions, variants, yieldQuantity],
  );
  const variantSellingPrices = useMemo(
    () => variantCostingTotals.map((row) => row.suggestedWhole),
    [variantCostingTotals],
  );
  const additionalCost = Number(activeForm.labor_cost || 0)
    + Number(activeForm.overhead_cost || 0)
    + Number(activeForm.other_cost || 0);

  useEffect(() => {
    if (createMode) return;
    onDirtyChange?.(dirty);
  }, [createMode, dirty, onDirtyChange]);

  useEffect(() => {
    if (createMode) return;
    onStateChange?.(activeForm);
  }, [activeForm, createMode, onStateChange]);

  // Sinkron ke tab Variant/Umum; tiap variant memakai saran dari HPP-nya sendiri.
  useEffect(() => {
    const hasSuggestedPrice = mode === "variant"
      ? variantSellingPrices.some((price) => price > 0)
      : effectiveSellingPrice > 0;
    if (!applyToAll || !hasSuggestedPrice) return;
    onApplyPrice?.(effectiveSellingPrice, variantSellingPrices);
  }, [applyToAll, effectiveSellingPrice, mode, onApplyPrice, variantSellingPrices]);

  const pricePreviewRows = useMemo(() => {
    if (mode === "variant" && variants.length) {
      return variants.map((variant, index) => ({
        key: variant.clientId || variant.id || `variant-${index}`,
        label: toTitleCase(variant.name) || `Variant ${index + 1}`,
        sku: variant.sku || "-",
        current: Number(variant.price || 0),
        suggested: variantSellingPrices[index] > 0 ? variantSellingPrices[index] : Number(variant.price || 0),
        hasSuggestion: variantSellingPrices[index] > 0,
      }));
    }

    return [{
      key: "default",
      label: "Tanpa variant",
      sku: simpleSku || "-",
      current: Number(simplePrice || 0),
      suggested: effectiveSellingPrice > 0 ? effectiveSellingPrice : Number(simplePrice || 0),
      hasSuggestion: effectiveSellingPrice > 0,
    }];
  }, [effectiveSellingPrice, mode, simplePrice, simpleSku, variantSellingPrices, variants]);

  // Total keseluruhan = jumlah semua harga jual saran pada daftar harga
  // (satu produk bila tanpa varian, atau seluruh varian bila produk bervarian).
  const totalSuggested = useMemo(
    () => pricePreviewRows.reduce((sum, row) => sum + (row.hasSuggestion ? Number(row.suggested || 0) : 0), 0),
    [pricePreviewRows],
  );

  const pricesAlreadyMatch = useMemo(
    () => pricePreviewRows.some((row) => row.hasSuggestion)
      && pricePreviewRows.length > 0
      && pricePreviewRows.filter((row) => row.hasSuggestion).every((row) => Number(row.current) === Number(row.suggested)),
    [pricePreviewRows],
  );

  function toggleApplyPrice(checked) {
    const nextSelling = suggestedWhole;
    const hasSuggestedPrice = mode === "variant"
      ? variantSellingPrices.some((price) => price > 0)
      : nextSelling > 0;

    if (checked && !hasSuggestedPrice) {
      toastError("Harga jual belum ada", "Isi biaya resep/margin HPP terlebih dahulu.");
      return;
    }

    updateForm((current) => ({ ...current, apply_to_variants: checked }));

    if (checked) onApplyPrice?.(nextSelling, variantSellingPrices);
  }

  function hasContent(current) {
    const hasMaterials = (current.materials || []).some((row) => String(row.raw_material_id || "").trim() !== "");
    const hasVariableCost = [current.labor_cost, current.overhead_cost, current.other_cost].some((value) => Number(value || 0) > 0);
    return hasMaterials || hasVariableCost;
  }

  useImperativeHandle(ref, () => ({
    save: async ({ targetProductId = productId, savedVariants = variants } = {}) => {
      if (!targetProductId) return true;

      const shouldSaveProductCosting = createMode
        ? hasContent(activeForm)
        : hasLoadedCosting || hasContent(activeForm);
      const variantRows = mode === "variant"
        ? variants.map((variant, index) => {
            const recipe = activeForm.variant_costings?.[variantCostingKey(variant, index)] || {};
            const savedVariant = savedVariants[index] || variant;
            return {
              variant_id: Number(savedVariant.id || variant.id || 0),
              materials: (recipe.materials || [])
                .filter((row) => String(row.raw_material_id || "").trim() !== "")
                .map((row) => ({ raw_material_id: Number(row.raw_material_id), quantity: Number(row.quantity || 0) })),
            };
          })
        : [];
      const savedVariantPrices = (savedVariants || variants)
        .map((variant, index) => ({
          variant_id: Number(variant.id || 0),
          selling_price: mode === "variant" ? (variantSellingPrices[index] ?? suggestedWhole) : suggestedWhole,
        }))
        .filter((row) => row.variant_id > 0);
      const shouldSaveVariantCosting = mode === "variant" && (
        createMode
          ? variantRows.some((row) => row.materials.length > 0)
          : variantCostingDirty
      );
      if (!shouldSaveProductCosting && !shouldSaveVariantCosting) return true;

      const rows = activeForm.materials.filter((row) => String(row.raw_material_id || "").trim() !== "");
      const ids = rows.map((row) => Number(row.raw_material_id));
      if (ids.length !== new Set(ids).size) {
        toastError("Bahan baku duplikat", "Bahan baku yang sama tidak boleh dipilih lebih dari satu kali.");
        return false;
      }
      if (rows.some((row) => Number(row.quantity || 0) <= 0)) {
        toastError("Jumlah pemakaian tidak valid", "Jumlah pemakaian setiap bahan baku harus lebih besar dari nol.");
        return false;
      }
      if (shouldSaveVariantCosting && variantRows.some((row) => !row.variant_id)) {
        toastError("Varian belum tersimpan", "Simpan varian produk terlebih dahulu sebelum menyimpan HPP per varian.");
        return false;
      }
      if (shouldSaveVariantCosting && variantRows.some((row) => row.materials.some((material) => material.quantity <= 0))) {
        toastError("Jumlah bahan tidak valid", "Jumlah bahan untuk setiap varian harus lebih besar dari nol.");
        return false;
      }

      try {
        if (shouldSaveProductCosting) {
          await save.mutateAsync({
            productId: targetProductId,
            values: {
              materials: rows.map((row) => ({ raw_material_id: Number(row.raw_material_id), quantity: Number(row.quantity || 0) })),
              labor_cost: Number(activeForm.labor_cost || 0),
              overhead_cost: Number(activeForm.overhead_cost || 0),
              other_cost: Number(activeForm.other_cost || 0),
              yield_quantity: yieldQuantity,
              margin_percent: Number(activeForm.margin_percent || 0),
              selling_price: createMode ? null : suggestedWhole,
              apply_to_variants: Boolean(activeForm.apply_to_variants),
              variant_selling_prices: savedVariantPrices,
            },
          });
          toastSuccess("HPP dan harga jual tersimpan", "HPP dan harga jual berhasil disimpan menggunakan biaya bahan baku terbaru dari database.");
        }

        if (shouldSaveVariantCosting) {
          await saveVariantCosting.mutateAsync({
            productId: targetProductId,
            values: { variant_costings: variantRows },
          });
          toastSuccess("HPP varian tersimpan", "Resep bahan dan HPP tiap varian berhasil disimpan.");
        }

        if (!createMode) costingQuery.refetch();
        return true;
      } catch (error) {
        toastError("HPP gagal disimpan", advancedError(error));
        return false;
      }
    },
  }), [activeForm, costingQuery, createMode, hasLoadedCosting, mode, productId, save, saveVariantCosting, suggestedWhole, variantCostingDirty, variantSellingPrices, variants, yieldQuantity]);

  if (!productId && !createMode) return <div className="rounded-[8px] border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">Simpan produk terlebih dahulu. Setelah produk memiliki ID, tab HPP dapat digunakan.</div>;

  function updateMaterial(index, field, fieldValue) {
    updateForm((current) => ({ ...current, materials: current.materials.map((row, rowIndex) => rowIndex === index ? { ...row, [field]: fieldValue } : row) }));
  }

  /**
   * Satu bahan baku hanya boleh muncul sekali pada resep. Kalau bahan yang
   * sudah dipakai dipilih lagi, kuantitasnya yang bertambah (bukan membuat
   * baris baru), sehingga HPP tidak terhitung ganda.
   */
  function selectMaterial(index, rawMaterialId) {
    const selectedId = String(rawMaterialId || "").trim();

    if (!selectedId) {
      updateMaterial(index, "raw_material_id", "");
      return;
    }

    const duplicateIndex = activeForm.materials.findIndex(
      (row, rowIndex) => rowIndex !== index && String(row.raw_material_id || "") === selectedId,
    );

    if (duplicateIndex < 0) {
      updateMaterial(index, "raw_material_id", selectedId);
      return;
    }

    const mergedQuantity = Number(activeForm.materials[duplicateIndex].quantity || 0)
      + Number(activeForm.materials[index].quantity || 0);

    updateForm((current) => ({
      ...current,
      materials: current.materials
        .map((row, rowIndex) => (rowIndex === duplicateIndex ? { ...row, quantity: mergedQuantity } : row))
        .filter((_, rowIndex) => rowIndex !== index),
    }));

    toastSuccess(
      "Jumlah bahan digabung",
      "Bahan baku yang sama sudah ada di resep, jadi jumlah pemakaiannya yang ditambahkan.",
    );
  }

  function addMaterialRow() {
    updateForm((current) => {
      if ((current.materials || []).some((row) => !String(row.raw_material_id || "").trim())) {
        return current;
      }

      return { ...current, materials: [...(current.materials || []), { raw_material_id: "", quantity: 1 }] };
    });
  }

  function optionsForMaterials(materials, index) {
    const usedIds = new Set(
      materials
        .map((row, rowIndex) => (rowIndex === index ? "" : String(row.raw_material_id || "")))
        .filter(Boolean),
    );

    return activeMaterialOptions
      .filter((item) => !usedIds.has(String(item.id)))
      .map((item) => ({
        value: String(item.id),
        label: `${item.code} - ${item.name}`,
        keywords: `${item.code || ""} ${item.name || ""} ${item.unit || ""}`,
      }));
  }

  function optionsForRow(index) {
    return optionsForMaterials(activeForm.materials, index);
  }

  function updateVariantRecipe(variantKey, updater) {
    updateForm((current) => {
      const currentRecipe = current.variant_costings?.[variantKey] || { materials: [] };
      return {
        ...current,
        variant_costings: {
          ...(current.variant_costings || {}),
          [variantKey]: typeof updater === "function" ? updater(currentRecipe) : updater,
        },
      };
    });
  }

  function selectVariantMaterial(variantKey, rowIndex, rawMaterialId) {
    const selectedId = String(rawMaterialId || "").trim();
    const materials = activeForm.variant_costings?.[variantKey]?.materials || [];

    if (!selectedId) {
      updateVariantRecipe(variantKey, (recipe) => ({
        ...recipe,
        materials: recipe.materials.map((row, index) => index === rowIndex ? { ...row, raw_material_id: "" } : row),
      }));
      return;
    }

    const duplicateIndex = materials.findIndex(
      (row, index) => index !== rowIndex && String(row.raw_material_id || "") === selectedId,
    );
    if (duplicateIndex < 0) {
      updateVariantRecipe(variantKey, (recipe) => ({
        ...recipe,
        materials: recipe.materials.map((row, index) => index === rowIndex ? { ...row, raw_material_id: selectedId } : row),
      }));
      return;
    }

    const mergedQuantity = Number(materials[duplicateIndex].quantity || 0)
      + Number(materials[rowIndex].quantity || 0);
    updateVariantRecipe(variantKey, (recipe) => ({
      ...recipe,
      materials: recipe.materials
        .map((row, index) => (index === duplicateIndex ? { ...row, quantity: mergedQuantity } : row))
        .filter((_, index) => index !== rowIndex),
    }));
    toastSuccess("Jumlah bahan digabung", "Bahan yang sama sudah ada di resep varian, jadi jumlah pemakaiannya ditambahkan.");
  }

  function addVariantMaterialRow(variantKey) {
    updateVariantRecipe(variantKey, (recipe) => {
      if (recipe.materials.some((row) => !String(row.raw_material_id || "").trim())) return recipe;
      return { ...recipe, materials: [...recipe.materials, { raw_material_id: "", quantity: 1 }] };
    });
  }

  const variantCostingSection = mode === "variant" && variants.length ? (
    <section className="rounded-[10px] bg-white p-4 ring-1 ring-slate-200">
      <SectionTitle
        icon="tune"
        title="Bahan Tambahan Varian"
        action={(
          <Button type="button" size="sm" variant="outline" onClick={() => onCreateRawMaterial?.()}>
            <span className="material-symbols-outlined text-[16px]">add_box</span>
            Bahan Baru
          </Button>
        )}
      />

      <div className="mt-2.5 space-y-2">
        {variants.map((variant, variantIndex) => {
          const key = variantCostingKey(variant, variantIndex);
          const recipe = activeForm.variant_costings?.[key] || { materials: [] };
          const variantMaterials = recipe.materials || [];
          const variantTotals = variantCostingTotals[variantIndex] || { hpp, suggestedWhole };

          return (
            <div key={key} className="rounded-[10px] border border-slate-200 bg-slate-50/70 p-2.5">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="min-w-0">
                  <p className="truncate text-xs font-extrabold text-slate-800">{toTitleCase(variant.name) || `Varian ${variantIndex + 1}`}</p>
                  <p className="truncate font-mono text-[10px] text-slate-400">{variant.sku || "SKU otomatis"}</p>
                </div>
                <div className="flex items-center gap-3">
                  <Stat label="HPP" value={money(variantTotals.hpp)} size="text-xs" />
                  <Stat label="Saran" value={money(variantTotals.suggestedWhole)} size="text-xs" tone="text-emerald-700" />
                  <button
                    type="button"
                    onClick={() => addVariantMaterialRow(key)}
                    className="flex h-8 shrink-0 items-center gap-0.5 rounded-[8px] border border-slate-200 bg-white px-2 text-[11px] font-extrabold text-slate-600 transition-colors hover:border-emerald-300 hover:text-emerald-700"
                  >
                    <span className="material-symbols-outlined text-[15px]">add</span>
                    Bahan
                  </button>
                </div>
              </div>

              {variantMaterials.length ? (
                <div className="mt-2 space-y-1.5">
                  {variantMaterials.map((row, rowIndex) => (
                    <MaterialRow
                      key={`${row.raw_material_id}-${rowIndex}`}
                      value={row.raw_material_id}
                      options={optionsForMaterials(variantMaterials, rowIndex)}
                      quantity={row.quantity}
                      material={materialOptions.find((item) => Number(item.id) === Number(row.raw_material_id))}
                      onSelect={(nextValue) => selectVariantMaterial(key, rowIndex, nextValue)}
                      onQuantityChange={(nextValue) => updateVariantRecipe(key, (current) => ({ ...current, materials: current.materials.map((item, index) => (index === rowIndex ? { ...item, quantity: nextValue } : item)) }))}
                      onAddNext={() => addVariantMaterialRow(key)}
                      onRemove={() => updateVariantRecipe(key, (current) => ({ ...current, materials: current.materials.filter((_, index) => index !== rowIndex) }))}
                      ariaLabel={`bahan varian ${variant.name || variantIndex + 1}`}
                    />
                  ))}
                </div>
              ) : null}
            </div>
          );
        })}
      </div>
    </section>
  ) : null;

  return (
    <div className="space-y-3">
      <section className="rounded-[10px] bg-white p-4 ring-1 ring-slate-200">
        <SectionTitle
          icon="layers"
          title="Biaya Produksi"
          action={(
            <>
              <Button type="button" size="sm" variant="ghost" onClick={() => onCreateRawMaterial?.()} className="text-slate-500">
                <span className="material-symbols-outlined text-[16px]">add_box</span>
                Bahan Baru
              </Button>
              <Button type="button" size="sm" variant="outline" onClick={addMaterialRow}>
                <span className="material-symbols-outlined text-[16px]">add</span>
                Tambah Bahan
              </Button>
            </>
          )}
        />

        <div className="mt-2.5 grid grid-cols-2 gap-2 lg:grid-cols-4">
          <CompactField label={unitLabel ? `Hasil / produksi (${unitLabel})` : "Hasil / produksi"}>
            <QuantityInput
              decimal
              step="0.0001"
              min="0.0001"
              value={activeForm.yield_quantity}
              onChange={(nextValue) => updateForm((current) => ({ ...current, yield_quantity: nextValue }))}
              className={compactInput}
              ariaLabel="Hasil jadi per produksi"
              placeholder="1"
            />
          </CompactField>
          <CompactField label="Tenaga kerja">
            <FormattedNumberInput min="0" value={activeForm.labor_cost} onChange={(nextValue) => updateForm((current) => ({ ...current, labor_cost: nextValue }))} className={compactInput} placeholder="0" />
          </CompactField>
          <CompactField label="Overhead">
            <FormattedNumberInput min="0" value={activeForm.overhead_cost} onChange={(nextValue) => updateForm((current) => ({ ...current, overhead_cost: nextValue }))} className={compactInput} placeholder="0" />
          </CompactField>
          <CompactField label="Biaya lain">
            <FormattedNumberInput min="0" value={activeForm.other_cost} onChange={(nextValue) => updateForm((current) => ({ ...current, other_cost: nextValue }))} className={compactInput} placeholder="0" />
          </CompactField>
        </div>

        <div className="mt-2.5 space-y-1.5">
          {activeForm.materials.map((row, index) => (
            <MaterialRow
              key={`${row.raw_material_id}-${index}`}
              value={row.raw_material_id}
              options={optionsForRow(index)}
              quantity={row.quantity}
              material={materialOptions.find((item) => Number(item.id) === Number(row.raw_material_id))}
              onSelect={(nextValue) => selectMaterial(index, nextValue)}
              onQuantityChange={(nextValue) => updateMaterial(index, "quantity", nextValue)}
              onAddNext={addMaterialRow}
              onRemove={() => updateForm((current) => ({ ...current, materials: current.materials.filter((_, rowIndex) => rowIndex !== index) }))}
              ariaLabel="bahan resep"
            />
          ))}
          {!activeForm.materials.length ? (
            <p className="rounded-[10px] border border-dashed border-slate-200 px-3 py-4 text-center text-[11px] font-semibold text-slate-400">
              Belum ada bahan. Tambah bahan untuk menghitung HPP.
            </p>
          ) : null}
        </div>

        <div className="mt-2.5 flex flex-wrap items-center justify-end gap-x-4 gap-y-1 border-t border-slate-100 pt-2.5 text-[11px] font-semibold text-slate-500">
          <span>Biaya bahan <strong className="font-extrabold text-slate-700">{money(materialCost)}</strong></span>
          <span>Total 1× produksi <strong className="font-extrabold text-slate-900">{money(batchCost)}</strong></span>
        </div>
      </section>

      {variantCostingSection}

      <section className="rounded-[10px] bg-white p-4 ring-1 ring-slate-200">
        <SectionTitle
          icon="sell"
          title="HPP & Harga Jual"
          action={(
            <label className="inline-flex cursor-pointer items-center gap-2">
              <span className="text-[11px] font-bold text-slate-500">Harga saran</span>
              <span className="relative inline-flex shrink-0">
                <input
                  type="checkbox"
                  checked={applyToAll}
                  onChange={(event) => toggleApplyPrice(event.target.checked)}
                  className="peer sr-only"
                  aria-label="Pakai harga saran sebagai harga jual"
                />
                <span className="block h-5 w-9 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-600 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-300" />
                <span className="pointer-events-none absolute left-0.5 top-0.5 block h-4 w-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4" />
              </span>
            </label>
          )}
        />

        {mode === "variant" && variants.length ? (
          <>
            <label className="mt-2.5 flex w-fit items-center gap-2 text-[11px] font-semibold text-slate-500">
              Margin untuk semua variant
              <input
                type="text"
                inputMode="decimal"
                value={trimZeros(activeForm.margin_percent)}
                onChange={(event) => {
                  const raw = event.target.value.replace(/[^\d.,]/g, "").replace(",", ".");
                  updateForm((current) => ({ ...current, margin_percent: raw }));
                }}
                className="h-8 w-20 rounded-[8px] border border-slate-200 px-2 text-right text-xs font-extrabold tabular-nums text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                aria-label="Margin % semua variant"
                placeholder="0"
              />
              <span>%</span>
            </label>

            <div className="hide-scrollbar mt-2.5 flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-smooth pb-1">
              {variants.map((variant, index) => {
                const totalsForVariant = variantCostingTotals[index] || { hpp, suggestedWhole, profitPerUnit };
                const row = pricePreviewRows[index];
                const currentSellingPrice = Number(row?.current || 0);
                const sellingPrice = applyToAll && totalsForVariant.suggestedWhole > 0
                  ? totalsForVariant.suggestedWhole
                  : currentSellingPrice;

                return (
                  <article
                    key={variantCostingKey(variant, index)}
                    className="w-[min(82vw,340px)] min-w-[260px] shrink-0 snap-start rounded-[10px] border border-slate-200 bg-slate-50/70 p-3"
                  >
                    <div className="flex items-start justify-between gap-2 border-b border-slate-200 pb-2">
                      <div className="min-w-0">
                        <p className="truncate text-sm font-extrabold text-slate-800">{toTitleCase(variant.name) || `Variant ${index + 1}`}</p>
                        <p className="truncate font-mono text-[10px] text-slate-400">{variant.sku || "SKU otomatis"}</p>
                      </div>
                      <span className="shrink-0 rounded-full bg-white px-2 py-1 text-[10px] font-bold text-slate-500">Variant {index + 1}</span>
                    </div>

                    <div className="mt-2 space-y-1.5">
                      {[
                        ["Bahan baku / unit", totalsForVariant.materialCost],
                        ["Tenaga kerja / unit", totalsForVariant.laborCost],
                        ["Overhead / unit", totalsForVariant.overheadCost],
                        ["Biaya lainnya / unit", totalsForVariant.otherCost],
                        ["Bahan tambahan variant", totalsForVariant.variantMaterialCost],
                      ].map(([label, amount]) => (
                        <div key={label} className="flex items-center justify-between gap-2 text-xs">
                          <span className="text-slate-500">{label}</span>
                          <span className="font-bold tabular-nums text-slate-700">{money(amount)}</span>
                        </div>
                      ))}
                    </div>

                    <div className="mt-2 grid grid-cols-2 gap-2">
                      <div className="rounded-[8px] bg-white p-2">
                        <Stat label="HPP / unit" value={money(totalsForVariant.hpp)} size="text-sm" />
                      </div>
                      <div className="rounded-[8px] bg-white p-2">
                        <Stat label="Laba / unit" value={money(totalsForVariant.profitPerUnit)} size="text-sm" tone="text-slate-700" />
                      </div>
                    </div>

                    <div className="mt-2 rounded-[8px] bg-emerald-50 p-2">
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-[10px] font-extrabold uppercase tracking-wide text-emerald-800">Harga jual</span>
                        {applyToAll ? (
                          <span className="text-[10px] font-bold text-emerald-700">Harga saran diterapkan</span>
                        ) : null}
                      </div>
                      <p className="mt-0.5 text-base font-extrabold tabular-nums text-emerald-700">{money(sellingPrice)}</p>
                      <p className="text-[10px] font-semibold text-emerald-800/70">Saran: {money(totalsForVariant.suggestedWhole)}</p>
                    </div>
                  </article>
                );
              })}
            </div>

            <div className="mt-2.5 flex items-center justify-between gap-2 rounded-[8px] bg-emerald-50 px-3 py-2">
              <span className="text-xs font-extrabold text-emerald-800">
                Total harga saran semua variant
                <span className="ml-1 text-[10px] font-semibold text-emerald-700/70">{pricePreviewRows.length} variant</span>
              </span>
              <span className="text-sm font-extrabold tabular-nums text-emerald-700">{money(totalSuggested)}</span>
            </div>
          </>
        ) : (
        <div className="mt-2.5 overflow-hidden rounded-[10px] border border-slate-200">
          <table className="w-full text-xs">
            <tbody className="divide-y divide-slate-100">
              <tr>
                <td className="px-3 py-1.5 font-semibold text-slate-500">Biaya bahan</td>
                <td className="px-3 py-1.5 text-right font-extrabold tabular-nums text-slate-700">{money(materialCost)}</td>
              </tr>
              <tr>
                <td className="px-3 py-1.5 font-semibold text-slate-500">Tenaga kerja, overhead &amp; lain</td>
                <td className="px-3 py-1.5 text-right font-extrabold tabular-nums text-slate-700">{money(additionalCost)}</td>
              </tr>
              <tr className="bg-slate-50">
                <td className="px-3 py-1.5 font-extrabold text-slate-700">Total 1× produksi</td>
                <td className="px-3 py-1.5 text-right font-extrabold tabular-nums text-slate-900">{money(batchCost)}</td>
              </tr>
              <tr>
                <td className="px-3 py-1.5 font-semibold text-slate-500">
                  {mode === "variant" ? "HPP umum / unit" : "HPP / unit"}
                  {yieldQuantity > 1 ? (
                    <span className="ml-1 text-[10px] font-semibold text-slate-400">÷ {percent(yieldQuantity)} {unitLabel || "unit"}</span>
                  ) : null}
                </td>
                <td className="px-3 py-1.5 text-right font-extrabold tabular-nums text-slate-900">{money(hpp)}</td>
              </tr>
              <tr>
                <td className="px-3 py-1 font-semibold text-slate-500">Margin %</td>
                <td className="px-2 py-1 text-right">
                  <input
                    type="text"
                    inputMode="decimal"
                    value={trimZeros(activeForm.margin_percent)}
                    onChange={(event) => {
                      const raw = event.target.value.replace(/[^\d.,]/g, "").replace(",", ".");
                      updateForm((current) => ({ ...current, margin_percent: raw }));
                    }}
                    className="h-8 w-20 rounded-[8px] border border-slate-200 px-2 text-right text-xs font-extrabold tabular-nums text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                    aria-label="Margin %"
                    placeholder="0"
                  />
                </td>
              </tr>
              <tr>
                <td className="px-3 py-1.5 font-semibold text-slate-500">Laba / unit</td>
                <td className="px-3 py-1.5 text-right font-extrabold tabular-nums text-slate-700">{money(profitPerUnit)}</td>
              </tr>
              <tr className="bg-emerald-50">
                <td className="px-3 py-2 font-extrabold text-emerald-800">
                  Total keseluruhan
                  {pricePreviewRows.length > 1 ? (
                    <span className="ml-1 text-[10px] font-semibold text-emerald-700/70">{pricePreviewRows.length} harga</span>
                  ) : null}
                </td>
                <td className="px-3 py-2 text-right text-sm font-extrabold tabular-nums text-emerald-700">{money(totalSuggested)}</td>
              </tr>
            </tbody>
          </table>
        </div>
        )}

        {mode !== "variant" || !variants.length ? (
          <div className="mt-3 rounded-[10px] border border-slate-200 bg-white px-3 py-1.5">
              <div className="flex items-center justify-between gap-2">
                <p className="text-[10px] font-extrabold uppercase tracking-wide text-slate-400">
                  Harga jual {mode === "variant" ? "varian" : "produk"}
                </p>
                {applyToAll ? (
                  <span className="text-[10px] font-extrabold text-emerald-600">Diterapkan</span>
                ) : pricesAlreadyMatch ? (
                  <span className="text-[10px] font-extrabold text-slate-400">Sudah sesuai</span>
                ) : null}
              </div>
              <div className={pricePreviewRows.length > 3 ? "max-h-24 overflow-y-auto" : undefined}>
                {pricePreviewRows.map((row) => {
                  const changed = applyToAll && row.hasSuggestion && Number(row.current) !== Number(row.suggested);

                  return (
                    <div key={row.key} className="flex items-center justify-between gap-2 py-0.5 text-xs">
                      <span className="min-w-0 truncate font-semibold text-slate-500" title={`${row.label} · ${row.sku}`}>{row.label}</span>
                      <span className="flex shrink-0 items-center gap-1.5">
                        {changed ? <span className="font-semibold text-slate-300 line-through">{money(row.current)}</span> : null}
                        <span className={`font-extrabold ${applyToAll ? "text-emerald-700" : "text-slate-600"}`}>
                          {money(applyToAll ? row.suggested : row.current)}
                        </span>
                      </span>
                    </div>
                  );
                })}
              </div>
          </div>
        ) : null}

        <p className="mt-2 text-[10px] font-semibold text-slate-400">
          HPP = total biaya produksi ÷ hasil jadi. Stok bahan dipotong otomatis saat produksi.
        </p>
      </section>
    </div>
  );
});
