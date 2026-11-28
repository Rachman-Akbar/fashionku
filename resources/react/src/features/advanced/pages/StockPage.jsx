import { useDeferredValue, useEffect, useMemo, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { useAuth } from "@/features/auth/context/AuthContext";
import { advancedError, useDeleteRawMaterial, useManageableProducts, useRawMaterialCostImpacts, useRawMaterials, useSaveRawMaterial } from "@/features/advanced/services/advancedMarketplaceService";
import { normalizeSellerProduct } from "@/features/seller/product/services/sellerProductService";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { DataGrid } from "@/features/advanced/components/DataGrid";
import { buildDatabaseColumns } from "@/shared/utils/tableData";
import { useListTotalCount } from "@/shared/hooks/useListTotalCount";
import { StockChartPanel } from "@/shared/charts/ChartPanels";
import { Field, FormModal } from "@/features/advanced/components/FormModal";
import { Input } from "@/shared/components/ui/Input";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { QuantityInput } from "@/shared/components/form/QuantityInput";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
import { toolbarControlClassName } from "@/shared/components/crud/toolbarControlClassName";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { useEntityEditor } from "@/shared/hooks";
import { ExcelActionButtons } from "@/shared/excel";
import { showSuccess, showError, showLoading, closeLoading } from "@/shared/utils/sweetAlert";
import { StockStatusBadge, getStockStatus, stockStatusLabel, STOCK_STATUS_OPTIONS } from "@/shared/utils/stockStatus";

const MATERIAL_EMPTY = { code: "", name: "", unit: "pcs", minimum_stock: 0, average_cost: 0, is_active: true };

const DEFAULT_UNITS = ["pcs", "kg", "gram", "liter", "ml", "meter", "cm", "dus", "botol", "sachet", "lusin", "pack", "rim", "unit", "buah"];

function number(value, digits = 4) {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: digits }).format(Number(value || 0));
}

function money(value) {
  return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value || 0));
}

// Minimum stok: bahan baku memakai `minimum_stock`, varian produk memakai
// `min_stock`. Dulu nilai produk di-hardcode null sehingga kolom Minimum
// selalu tampil "-".
function minimumOf(row) {
  const value = row?.minimum_stock ?? row?.min_stock;
  return value === null || value === undefined ? null : Number(value);
}

function orderStockQuantity(row, type) {
  if (row.__kind !== "product") return null;

  const reserved = Number(row.stock_reserved || 0);
  const scheduled = Number(row.stock_booked || 0);
  // Pesanan terjadwal ikut tercatat di reserved dan booked; kurangi overlap-nya.
  if (type === "regular") return Math.max(0, reserved - scheduled);
  if (type === "scheduled") return scheduled;
  return Number(row.stock_preorder || 0);
}

function MaterialFormContent({ materialForm, setMaterialForm, unitOptions, createUnit }) {
  return (
    <div className="grid gap-4 md:grid-cols-2">
      <Field label="Kode" hint="Kosongkan agar dibuat otomatis oleh sistem (mis. RM-GULA), atau isi kode manual."><Input value={materialForm?.code || ""} onChange={(event) => setMaterialForm((current) => ({ ...current, code: event.target.value }))} placeholder="Otomatis bila dikosongkan" /></Field>
      <Field label="Nama" required><Input value={materialForm?.name || ""} onChange={(event) => setMaterialForm((current) => ({ ...current, name: event.target.value }))} required /></Field>
      <Field label="Satuan" required hint="Pilih satuan yang sudah ada, atau ketik satuan baru untuk menambah langsung ke daftar."><SearchableSelect value={materialForm?.unit || ""} onChange={(nextValue) => setMaterialForm((current) => ({ ...current, unit: nextValue }))} options={unitOptions} clearable={false} onCreate={createUnit} createLabel={(name) => `Satuan “${name}” belum ada, tambahkan sekarang`} placeholder="Pilih / ketik satuan" searchPlaceholder="Cari atau ketik satuan baru" /></Field>
      <Field label="Minimum Stok" hint="Batas bawah stok untuk peringatan restock. Bukan pembatas transaksi."><QuantityInput min="0" value={materialForm?.minimum_stock || 0} onChange={(value) => setMaterialForm((current) => ({ ...current, minimum_stock: value }))} ariaLabel="Minimum stok" /></Field>
      <Field label="Biaya Rata-rata" hint={materialForm?.id ? "Perubahan biaya lebih tepat lewat halaman Bahan Baku agar weight average dan histori HPP tercatat." : "Biaya awal bahan sebelum transaksi restock pertama."}><FormattedNumberInput decimal min="0" value={materialForm?.average_cost || 0} onChange={(value) => setMaterialForm((current) => ({ ...current, average_cost: value }))} /></Field>
    </div>
  );
}

export default function StockPage() {
  // Hanya dua mode tampilan yang benar-benar didukung halaman ini.
  const [viewMode, setViewMode] = useState("list");
  // ViewModeToggle membaca `key` (bukan `value`), jadi opsi mode tampilan
  // harus memakai `key` agar tombol Daftar/Grafik benar-benar berpindah.
  const viewModeOptions = [
    { key: "list", label: "Daftar", icon: "view_list" },
    { key: "chart", label: "Grafik", icon: "insert_chart" },
  ];
  const { activeRole } = useAuth();
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const [query, setQuery] = useState(() => searchParams.get("q") || "");
  const deferred = useDeferredValue(query.trim());
  const [activeToggleId, setActiveToggleId] = useState(null);
  const [materialForm, setMaterialForm] = useState(null);
  const [materialDelete, setMaterialDelete] = useState(null);
  const [materialSelected, setMaterialSelected] = useState(new Set());
  const [extraUnits, setExtraUnits] = useState([]);
  const editor = useEntityEditor({ getEditLabel: (row) => row.name || row.code || "Bahan Baku" });

  const products = useManageableProducts({ per_page: 100, is_active: true });
  const materials = useRawMaterials({ per_page: 100, ...(deferred ? { search: deferred } : {}) });
  // Dipakai kolom "Kenaikan HPP": nilai HPP terbaru per produk dari histori
  // dampak biaya bahan baku.
  const costImpacts = useRawMaterialCostImpacts({ per_page: 100 });
  const saveMaterial = useSaveRawMaterial();
  const deleteMaterial = useDeleteRawMaterial();

  const materialRows = useMemo(() => materials.data?.rows || [], [materials.data?.rows]);

  useEffect(() => {
    if (!editor.open) {
      setMaterialForm(null);
      return;
    }
    setMaterialForm(editor.entity ? { ...editor.entity } : { ...MATERIAL_EMPTY });
  }, [editor.open, editor.activeTab?.id]);

  // Dipakai tombol "Bahan Baru" pada tab HPP produk: buka halaman Persediaan
  // dengan ?new=material agar form bahan baku langsung terbuka.
  useEffect(() => {
    if (searchParams.get("new") !== "material") return;
    editor.create();
    const next = new URLSearchParams(searchParams);
    next.delete("new");
    setSearchParams(next, { replace: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams, setSearchParams]);

  const unitOptions = useMemo(() => {
    const seen = new Set();
    const options = [];
    const feed = (unit) => {
      const value = String(unit || "").trim();
      if (value && !seen.has(value)) {
        seen.add(value);
        options.push({ value, label: value });
      }
    };
    DEFAULT_UNITS.forEach(feed);
    materialRows.forEach((row) => feed(row.unit));
    (products.data?.rows || []).forEach((product) => feed(product.unit));
    extraUnits.forEach(feed);
    return options;
  }, [materialRows, extraUnits, products.data?.rows]);

  const toggleMaterialRow = (id) => setMaterialSelected((current) => {
    const next = new Set(current);
    const key = String(id);
    if (next.has(key)) next.delete(key);
    else next.add(key);
    return next;
  });

  const createUnit = async (name) => {
    const clean = String(name || "").trim();
    if (!clean) return null;
    setExtraUnits((current) => (current.includes(clean) ? current : [...current, clean]));
    setMaterialForm((current) => ({ ...current, unit: clean }));
    return { value: clean, label: clean };
  };

  const allProductVariants = useMemo(
    () => (products.data?.rows || []).flatMap((product) => (product.variants || []).map((variant) => ({
      ...variant,
      product_name: product.name,
      product_id: product.id,
      product_unit: product.unit,
    }))),
    [products.data?.rows],
  );

  const variants = useMemo(() => {
    const rows = allProductVariants;
    if (!deferred) return rows;
    const needle = deferred.toLowerCase();
    return rows.filter((row) => [row.product_name, row.name, row.sku].some((value) => String(value || "").toLowerCase().includes(needle)));
  }, [deferred, allProductVariants]);

  // Peta dampak HPP terakhir per bahan baku (kolom "Kenaikan HPP").
  const hppImpactByMaterial = useMemo(() => {
    const map = new Map();
    (costImpacts.data?.rows || []).forEach((impact) => {
      const materialId = impact.raw_material_id ?? impact.material?.id;
      if (!materialId) return;
      const percent = Number(impact.hpp_change_percent ?? (Number(impact.old_hpp) > 0 ? ((Number(impact.new_hpp) - Number(impact.old_hpp)) / Number(impact.old_hpp)) * 100 : 0));
      const current = map.get(String(materialId));
      if (!current || Math.abs(percent) > Math.abs(current.percent)) {
        map.set(String(materialId), { percent, newHpp: impact.new_hpp, product: impact.product?.name || "" });
      }
    });
    return map;
  }, [costImpacts.data?.rows]);

  // HPP terbaru per produk dari histori dampak biaya (dipakai kolom biaya/HPP).
  const hppByProduct = useMemo(() => {
    const map = new Map();
    (costImpacts.data?.rows || []).forEach((impact) => {
      const productId = impact.product_id ?? impact.product?.id;
      if (!productId || impact.new_hpp === null || impact.new_hpp === undefined) return;
      map.set(String(productId), Number(impact.new_hpp));
    });
    return map;
  }, [costImpacts.data?.rows]);

  const productRows = useMemo(
    () => variants.map((row) => {
      const hpp = hppByProduct.get(String(row.product_id));
      return {
        ...row,
        __kind: "product",
        id: `v-${row.id}`,
        raw_id: row.id,
        kind_label: "Produk",
        // Label grafik & tooltip: nama produk + varian.
        label: [row.product_name, row.name].filter(Boolean).join(" · ") || row.sku || "Produk",
        code: row.sku || "",
        name: row.product_name || "-",
        variant: row.name || "-",
        unit: row.product_unit || "pcs",
        minimum_stock: minimumOf(row),
        average_cost: hpp ?? null,
        is_active: true,
      };
    }),
    [variants, hppByProduct],
  );

  const materialOutRows = useMemo(
    () => materialRows.map((row) => ({
      ...row,
      __kind: "material",
      id: `m-${row.id}`,
      raw_id: row.id,
      kind_label: "Bahan Baku",
      label: row.name || row.code || "Bahan Baku",
      variant: "-",
      minimum_stock: minimumOf(row),
      is_active: row.is_active !== false,
    })),
    [materialRows],
  );

  const stockRows = useMemo(() => {
    const rows = [...productRows, ...materialOutRows];
    if (!deferred) return rows;
    const needle = deferred.toLowerCase();
    return rows.filter((row) => [row.name, row.variant, row.code, row.kind_label].some((value) => String(value || "").toLowerCase().includes(needle)));
  }, [productRows, materialOutRows, deferred]);

  const totalStock = useListTotalCount(undefined, { fallbackTotal: stockRows.length, label: "Barang" });
  const activeTotal = totalStock;

  const rawMaterial = (row) => materialRows.find((item) => String(item.id) === String(row?.raw_id ?? row?.id)) || row;
  const hppImpactOf = (row) => (row.__kind !== "material" ? null : hppImpactByMaterial.get(String(row.raw_id)) || null);

  const openRowDetail = (row) => {
    if (row.__kind === "material") {
      editor.edit(rawMaterial(row));
      return;
    }
    openProductPage(row, "general");
  };

  // Halaman tujuan aksi kolom: produk di halaman Product (tab tertentu),
  // bahan baku di halaman Bahan Baku (form stok / biaya / riwayat).
  const productPageHref = activeRole === "admin" ? "/admin/products" : "/seller/products";
  const materialPageHref = "/admin/bahan-baku";

  function openProductPage(row, section) {
    const raw = (products.data?.rows || []).find((product) => Number(product.id) === Number(row.product_id));
    if (!raw) return;
    navigate(productPageHref, { state: { editProduct: normalizeSellerProduct(raw), initialSection: section } });
  }

  function openMaterialPage(row, param) {
    navigate(`${materialPageHref}?${param}=${row.raw_id ?? row.id}`);
  }

  const stockColumns = [
    { key: "kind_label", label: "Jenis", filterType: "select", options: [{ value: "Produk", label: "Produk" }, { value: "Bahan Baku", label: "Bahan Baku" }] },
    { key: "code", label: "Kode / SKU", filterType: "text" },
    { key: "name", label: "Nama", filterType: "text" },
    { key: "variant", label: "Varian", filterType: "text" },
    { key: "unit", label: "Satuan", filterType: "select", options: unitOptions },
    { key: "stock", label: "Stok", filterType: "range", render: (row) => (
      <span className="inline-flex items-center gap-1.5">
        <span className={getStockStatus(row.stock, minimumOf(row)) === "safe" ? "" : "font-extrabold text-red-600"}>{number(row.stock)}</span>
        <StockStatusBadge stock={row.stock} minimum={minimumOf(row)} />
      </span>
    ) },
    { key: "order_regular", label: "Order Reguler", filterType: "range", valueOf: (row) => orderStockQuantity(row, "regular"), render: (row) => {
      const quantity = orderStockQuantity(row, "regular");
      return quantity === null ? <span className="text-slate-400">-</span> : number(quantity);
    } },
    { key: "order_scheduled", label: "Order Terjadwal", filterType: "range", valueOf: (row) => orderStockQuantity(row, "scheduled"), render: (row) => {
      const quantity = orderStockQuantity(row, "scheduled");
      return quantity === null ? <span className="text-slate-400">-</span> : number(quantity);
    } },
    { key: "order_preorder", label: "Order Preorder", filterType: "range", valueOf: (row) => orderStockQuantity(row, "preorder"), render: (row) => {
      const quantity = orderStockQuantity(row, "preorder");
      return quantity === null ? <span className="text-slate-400">-</span> : number(quantity);
    } },
    { key: "stock_status", label: "Status Stok", filterType: "select", options: STOCK_STATUS_OPTIONS, valueOf: (row) => getStockStatus(row.stock, minimumOf(row)), render: (row) => {
      const status = getStockStatus(row.stock, minimumOf(row));
      return <span className={status === "safe" ? "rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700" : "rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-extrabold text-red-600"}>{stockStatusLabel(status)}</span>;
    } },
    { key: "minimum_stock", label: "Minimum", filterType: "range", render: (row) => (minimumOf(row) === null ? "-" : number(minimumOf(row))) },
    { key: "average_cost", label: "Biaya / HPP", filterType: "range", align: "right", render: (row) => (row.average_cost === null || row.average_cost === undefined ? <span className="text-slate-400">-</span> : money(row.average_cost)) },
    { key: "hpp_impact", label: "Kenaikan HPP", filterType: "range", valueOf: (row) => hppImpactOf(row)?.percent ?? "", align: "right", render: (row) => {
      const impact = hppImpactOf(row);
      if (!impact) return <span className="text-slate-400">-</span>;
      const positive = impact.percent >= 0;
      return (
        <span className={positive ? "rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-extrabold text-amber-700" : "rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-extrabold text-emerald-700"}>
          {positive ? "+" : ""}{number(impact.percent, 2)}%
        </span>
      );
    } },
    { key: "is_active", label: "Status", filterType: "select", options: [{ value: "true", label: "Aktif" }, { value: "false", label: "Non-Aktif" }], valueOf: (row) => String(row.is_active !== false), render: (row) => (row.__kind === "material"
      ? <InlineActiveSwitch checked={row.is_active !== false} pending={activeToggleId === row.raw_id} activeLabel="Aktif" inactiveLabel="Non-Aktif" compact showLabel={false} onChange={(next) => toggleMaterialActive(rawMaterial(row), next)} />
      : <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700">Aktif</span>) },
    // Sisa kolom database varian produk & bahan baku (kolom ID otomatis dibuang).
    ...buildDatabaseColumns(stockRows, {
      omit: ["__kind", "raw_id", "kind_label", "label", "code", "name", "variant", "unit", "stock", "stock_status", "minimum_stock", "average_cost", "hpp_impact", "is_active", "product_id", "product_name", "product_unit", "stock_reserved", "stock_booked", "stock_preorder"],
      labels: {
        sku: "SKU",
        price: "Harga",
        price_original: "Harga Awal",
        price_sale: "Harga Diskon",
        hpp: "HPP",
        po_stock: "Stok PO",
        available_stock: "Stok Tersedia",
        total_stock: "Total Stok",
        max_order_qty: "Maks. Order",
        min_stock: "Min. Stok",
        is_default: "Varian Utama",
        image: "Gambar",
        created_at: "Dibuat",
        updated_at: "Diubah",
        deleted_at: "Dihapus",
      },
    }),
  ];

  // Satu kolom aksi per baris. Semua aksi berpindah halaman (tidak ada modal
  // upsert stok di halaman ini):
  // - Restock / Stock Opname -> form stok di halaman Bahan Baku / tab Stok produk
  // - Biaya -> form biaya bahan baku / tab HPP & Harga Jual produk
  // - Riwayat -> tab riwayat stok bahan baku / tab Stok (riwayat pergerakan) produk
  const rowSpecialActions = (row) => {
    const isMaterial = row.__kind === "material";
    return (
      <div className="flex items-center justify-end gap-1">
        <button
          type="button"
          title={isMaterial ? "Restock / Stock Opname bahan baku" : "Restock / Stock Opname produk"}
          onClick={() => (isMaterial ? openMaterialPage(row, "stock") : openProductPage(row, "stock"))}
          className="inline-flex h-8 items-center gap-1 rounded-md bg-emerald-50 px-2 text-[11px] font-extrabold text-emerald-700 ring-1 ring-inset ring-emerald-200 transition hover:bg-emerald-100"
        >
          <span className="material-symbols-outlined text-[16px]">warehouse</span>
          Restock
        </button>
        <button
          type="button"
          title={isMaterial ? "Ubah biaya bahan baku" : "Ubah biaya / HPP produk"}
          onClick={() => (isMaterial ? openMaterialPage(row, "biaya") : openProductPage(row, "costing"))}
          className="inline-flex h-8 items-center gap-1 rounded-md bg-amber-50 px-2 text-[11px] font-extrabold text-amber-700 ring-1 ring-inset ring-amber-200 transition hover:bg-amber-100"
        >
          <span className="material-symbols-outlined text-[16px]">attach_money</span>
          Biaya
        </button>
        <button
          type="button"
          title={isMaterial ? "Riwayat stok bahan baku" : "Riwayat stok produk"}
          onClick={() => (isMaterial ? openMaterialPage(row, "riwayat") : openProductPage(row, "stock"))}
          className="inline-flex h-8 items-center gap-1 rounded-md bg-slate-100 px-2 text-[11px] font-extrabold text-slate-700 ring-1 ring-inset ring-slate-200 transition hover:bg-slate-200"
        >
          <span className="material-symbols-outlined text-[16px]">history</span>
          Riwayat
        </button>
      </div>
    );
  };

  async function toggleMaterialActive(row, next) {
    if (saveMaterial.isPending) return;
    setActiveToggleId(row.id);
    try {
      await saveMaterial.mutateAsync({
        id: row.id,
        values: {
          code: row.code || null,
          name: row.name,
          unit: row.unit,
          minimum_stock: Number(row.minimum_stock || 0),
          average_cost: Number(row.average_cost || 0),
          is_active: next,
        },
      });
      showSuccess("Berhasil", `${row.name || row.code} ditandai ${next ? "aktif" : "non-aktif"}.`);
    } catch (error) {
      showError("Gagal", advancedError(error));
    } finally {
      setActiveToggleId(null);
    }
  }

  async function submitMaterial(event) {
    event.preventDefault();
    if (saveMaterial.isPending) return;
    showLoading("Menyimpan...", "Bahan baku sedang disimpan");
    try {
      await saveMaterial.mutateAsync({ id: materialForm?.id, values: materialForm });
      setMaterialForm(null);
      editor.completeSave();
      closeLoading();
      showSuccess("Berhasil", "Bahan baku berhasil disimpan. Jika biaya berubah, HPP produk terkait telah dihitung ulang.");
    } catch (error) {
      closeLoading();
      showError("Gagal", advancedError(error));
    }
  }

  const removeMaterial = async () => {
    if (!materialDelete || deleteMaterial.isPending) return;
    showLoading("Menghapus...", "Bahan baku sedang dihapus");
    try {
      await deleteMaterial.mutateAsync(materialDelete.id);
      setMaterialDelete(null);
      setMaterialSelected(new Set());
      closeLoading();
      showSuccess("Berhasil", `Bahan baku ${materialDelete.name || materialDelete.code} berhasil dihapus.`);
      materials.refetch();
    } catch (error) {
      closeLoading();
      showError("Gagal", advancedError(error));
    }
  };

  const filters = (
    <>
      <input
        type="text"
        value={query}
        onChange={(event) => setQuery(event.target.value)}
        placeholder="Cari produk, varian, atau bahan baku"
        className={toolbarControlClassName}
      />
    </>
  );

  return <>
    {editor.isListActive ? <ModuleFrame
      title="Persediaan"
      subtitle="Stok produk & bahan baku serta jumlah order reguler, terjadwal, dan preorder. Restock, perubahan biaya, dan riwayat dikelola di halaman Product / Bahan Baku."
      query={query}
      onQueryChange={setQuery}
      onRefresh={() => { products.refetch(); materials.refetch(); costImpacts.refetch?.(); }}
      refreshing={false}
      filters={filters}
      totalCount={activeTotal?.totalCount}
      totalLabel={activeTotal?.totalLabel}
      totalTitle={activeTotal?.totalTitle}
      onCreate={() => editor.create()}
      createLabel="Bahan Baku"
      selectionEnabled={materialSelected.size > 0}
      selectedCount={materialSelected.size}
      onToggleSelection={() => (materialSelected.size ? setMaterialSelected(new Set()) : setMaterialSelected(new Set(materialRows.map((row) => `m-${row.id}`))))}
      bulkActions={[]}
      extraActions={
        <ExcelActionButtons
          module="stock"
          label="Stok Produk"
          selection={{ enabled: materialSelected.size > 0, selectedCount: materialSelected.size, selectedRows: stockRows.filter((row) => row.__kind === "product" && materialSelected.has(row.id)), toggleEnabled: () => (materialSelected.size ? setMaterialSelected(new Set()) : setMaterialSelected(new Set(materialRows.map((row) => `m-${row.id}`)))) }}
          rows={productRows}
          onRefresh={() => { products.refetch(); }}
          onCompleted={() => {}}
          getRowId={(row) => row.raw_id}
          allowImport={true}
          allowExport={true}
          allowDelete={false}
        />
      }
      viewMode={viewMode}
      onChangeViewMode={setViewMode}
      viewModeOptions={viewModeOptions}
    >
      {viewMode === "chart" ? (
        <StockChartPanel data={{ products: productRows, materials: materialOutRows }} isLoading={products.isLoading || materials.isLoading} />
      ) : (
        <DataGrid
          viewMode="list"
          renderSpecialActions={rowSpecialActions}
          storageKey="inventory.stock-all-v2"
          onFilterStateChange={totalStock.onFilterStateChange}
          columns={stockColumns}
          rows={stockRows}
          emptyText="Belum ada stok produk maupun bahan baku."
          onRowClick={openRowDetail}
          selectionEnabled
          selectedIds={materialSelected}
          allSelected={stockRows.length > 0 && materialSelected.size === stockRows.length}
          onToggleRow={toggleMaterialRow}
          onToggleAll={() => setMaterialSelected((current) => (stockRows.length && current.size === stockRows.length ? new Set() : new Set(stockRows.map((row) => String(row.id)))))}
        />
      )}
    </ModuleFrame> : null}

    <FormModal presentation="page" open={Boolean(materialForm)} title={materialForm?.id ? "Edit Bahan Baku" : "Data Baru Bahan Baku"} onClose={() => setMaterialForm(null)} onSubmit={submitMaterial} busy={saveMaterial.isPending} submitLabel="Simpan" extraActions={materialForm?.id ? [{ icon: "add_box", label: "Stock / Restock", tone: "teal", onClick: () => { const row = materialForm; setMaterialForm(null); editor.close(); openMaterialPage(row, "stock"); } }] : []}>
      <MaterialFormContent materialForm={materialForm} setMaterialForm={setMaterialForm} unitOptions={unitOptions} createUnit={createUnit} />
    </FormModal>

    <ConfirmDialog open={Boolean(materialDelete)} title="Hapus Bahan Baku" message={`Bahan baku “${materialDelete?.name || materialDelete?.code || ""}” akan dihapus dari master. Riwayat pergerakan stok tetap tersimpan.`} pending={deleteMaterial.isPending} onClose={() => setMaterialDelete(null)} onConfirm={removeMaterial} />
  </>;
}
