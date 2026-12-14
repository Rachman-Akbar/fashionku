import { useCallback, useDeferredValue, useEffect, useMemo, useRef, useState } from "react";
import "@/shared/charts/ChartPanels";
import { Bar } from "react-chartjs-2";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { DataGrid } from "@/features/advanced/components/DataGrid";
import { ExcelActionButtons } from "@/shared/excel";
import { useListTotalCount } from "@/shared/hooks/useListTotalCount";
import { useColumnVisibility, useTableSelection, useViewMode } from "@/shared/hooks";
import { StockStatusBadge, getStockStatus, stockStatusLabel, STOCK_STATUS_OPTIONS } from "@/shared/utils/stockStatus";
import { useManageableProducts, useRawMaterials, useRawMaterialCostImpacts, useDeleteRawMaterial } from "@/features/advanced/services/advancedMarketplaceService";
import { apiClient, getApiMessage } from "@/core/utils/apiClient";
import { FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";
import { FormPageLayout } from "@/shared/components/crud/FormPageLayout";
import { FormEditorSection, FormEditorTabs } from "@/shared/components/crud/FormEditorTabs";
import { FormField, inputClassName } from "@/shared/components/form/FormField";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { QuantityInput } from "@/shared/components/form/QuantityInput";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
import { usePanelTabs } from "@/shared/layout/tabs";
import { showSuccess, showError } from "@/shared/utils/sweetAlert";

function number(value, digits = 4) {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: digits }).format(Number(value || 0));
}

function money(value) {
  return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value || 0));
}

function minimumOf(row) {
  const value = row?.minimum_stock ?? row?.min_stock;
  return value === null || value === undefined ? null : Number(value);
}

// Stok tersedia = stok fisik dikurangi yang sudah dipesan (reserved) dan yang
// sudah dijadwalkan (booked). Dipakai untuk mencegah kekurangan stok.
function availableOf(row) {
  return Math.max(0, Number(row?.stock || 0) - Number(row?.stock_reserved || 0) - Number(row?.stock_booked || 0));
}

const VIEW_MODE_OPTIONS = [
  { key: "list", label: "Daftar", icon: "view_list" },
  { key: "chart", label: "Grafik", icon: "insert_chart" },
];

const EMPTY_FORM = { jenis: null, row: null, mode: "delta", amount: "", unitCost: "", notes: "", image: null, preview: "" };

// Panel grafik khusus halaman Stok. Menerima `data` berupa array baris yang
// SUDAH terfilter (DataGrid mengirim sortedRows), sehingga grafik ikut terfilter
// oleh pencarian & filter header sama seperti tabel.
function StockChart({ data = [], isLoading }) {
  const rows = Array.isArray(data) ? data : [];
  const products = rows.filter((row) => row.__kind === "product");
  const materials = rows.filter((row) => row.__kind === "material");
  const sum = (list, key) => list.reduce((total, row) => total + Number(row[key] || 0), 0);

  const productMap = new Map();
  products.forEach((row) => {
    const key = row.product_name || row.name || "Produk";
    const current = productMap.get(key) || { label: key, fisik: 0, po: 0, booked: 0 };
    current.fisik += Number(row.stock || 0);
    current.po += Number(row.po_stock || 0);
    current.booked += Number(row.stock_booked || 0);
    productMap.set(key, current);
  });
  const productData = [...productMap.values()];
  const materialData = materials.map((row) => ({ label: row.name || row.code || "Bahan", stock: Number(row.stock || 0) }));

  const cards = [
    { label: "Produk", value: products.length },
    { label: "Bahan Baku", value: materials.length },
    { label: "Stok Fisik", value: sum(rows, "stock") },
    { label: "Stok Tersedia", value: products.reduce((total, row) => total + availableOf(row), 0) },
    { label: "Stok PO", value: sum(products, "po_stock") },
    { label: "Stok Terjadwal", value: sum(products, "stock_booked") },
  ];

  const baseOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { position: "bottom" } },
    scales: { y: { beginAtZero: true } },
  };

  return (
    <div className="space-y-4 border-x border-b border-slate-200 bg-white p-4">
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        {cards.map((card) => (
          <div key={card.label} className="rounded-[10px] border border-slate-200 bg-slate-50 px-3 py-2">
            <p className="text-[10px] font-extrabold uppercase tracking-wide text-slate-400">{card.label}</p>
            <p className="mt-0.5 text-lg font-black tabular-nums text-slate-800">{number(card.value)}</p>
          </div>
        ))}
      </div>

      {isLoading ? (
        <p className="py-6 text-center text-sm text-slate-500">Memuat grafik...</p>
      ) : !rows.length ? (
        <p className="py-6 text-center text-sm text-slate-500">Tidak ada data untuk ditampilkan.</p>
      ) : (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
          <div className="rounded-[10px] border border-slate-200 p-3">
            <h3 className="mb-2 text-xs font-extrabold uppercase tracking-wide text-slate-500">Stok Produk (Fisik / PO / Terjadwal)</h3>
            {productData.length ? (
              <div className="overflow-x-auto pb-1">
                <div style={{ height: 300, width: Math.max(560, productData.length * 170) }}>
                  <Bar
                    data={{
                      labels: productData.map((item) => item.label),
                      datasets: [
                        { label: "Fisik", data: productData.map((item) => item.fisik), backgroundColor: "#10b981" },
                        { label: "PO", data: productData.map((item) => item.po), backgroundColor: "#0ea5e9" },
                        { label: "Terjadwal", data: productData.map((item) => item.booked), backgroundColor: "#f59e0b" },
                      ],
                    }}
                    options={baseOptions}
                  />
                </div>
              </div>
            ) : (
              <p className="py-6 text-center text-xs text-slate-400">Belum ada produk.</p>
            )}
          </div>

          <div className="rounded-[10px] border border-slate-200 p-3">
            <h3 className="mb-2 text-xs font-extrabold uppercase tracking-wide text-slate-500">Stok Bahan Baku</h3>
            {materialData.length ? (
              <div className="overflow-x-auto pb-1">
                <div style={{ height: 300, width: Math.max(560, materialData.length * 150) }}>
                  <Bar
                    data={{
                      labels: materialData.map((item) => item.label),
                      datasets: [{ label: "Stok", data: materialData.map((item) => item.stock), backgroundColor: "#6366f1" }],
                    }}
                    options={{ ...baseOptions, plugins: { legend: { display: false } } }}
                  />
                </div>
              </div>
            ) : (
              <p className="py-6 text-center text-xs text-slate-400">Belum ada bahan baku.</p>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

export default function StockPage() {
  const tabs = usePanelTabs();
  const activeTab = tabs?.activeTab || null;
  const isFormOpen = activeTab?.type === "create" || activeTab?.type === "edit";
  const [viewMode, setViewMode] = useViewMode("stock");
  const [query, setQuery] = useState("");
  const [entryForm, setEntryForm] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [busy, setBusy] = useState(false);
  const fileRef = useRef(null);
  const deferred = useDeferredValue(query.trim());

  // Kata kunci pencarian dikirim ke server agar mencari SELURUH data stok
  // (produk & bahan baku), bukan hanya baris yang sudah dimuat di halaman.
  const searchParams = deferred ? { search: deferred } : {};
  const products = useManageableProducts({ per_page: 100, is_active: true, ...searchParams });
  const materials = useRawMaterials({ per_page: 100, ...searchParams });
  const costImpacts = useRawMaterialCostImpacts({ per_page: 100 });
  const deleteMaterial = useDeleteRawMaterial();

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
    () => (products.data?.rows || []).flatMap((product) => (product.variants || []).map((variant) => ({
      ...variant,
      __kind: "product",
      id: `v-${variant.id}`,
      raw_id: variant.id,
      product_id: product.id,
      product_name: product.name,
      kind_label: "Produk",
      label: [product.name, variant.name].filter(Boolean).join(" · ") || variant.sku || "Produk",
      code: variant.sku || "",
      name: product.name || "-",
      variant: variant.name || "-",
      unit: product.unit || "pcs",
      minimum_stock: minimumOf(variant),
      average_cost: hppByProduct.get(String(product.id)) ?? null,
      // Dipakai saat pencarian: server juga mencocokkan brand, deskripsi, dan
      // kode produk, jadi baris hasil server tidak boleh tersaring keluar.
      brand: product.brand || "",
      description: product.description || "",
      slug: product.slug || "",
      product_code: product.code || "",
      is_active: true,
    }))),
    [products.data?.rows, hppByProduct],
  );

  const materialRows = useMemo(
    () => (materials.data?.rows || []).map((material) => ({
      ...material,
      __kind: "material",
      id: `m-${material.id}`,
      raw_id: material.id,
      kind_label: "Bahan Baku",
      label: material.name || material.code || "Bahan Baku",
      code: material.code || "",
      name: material.name || "-",
      variant: "-",
      unit: material.unit || "pcs",
      minimum_stock: minimumOf(material),
      is_active: material.is_active !== false,
    })),
    [materials.data?.rows],
  );

  const stockRows = useMemo(() => {
    let rows = [...productRows, ...materialRows];
    if (deferred) {
      // Penyaringan tingkat baris (sinkron, instan) di atas hasil server.
      // Cakupan kolomnya mengikuti field yang dicocokkan backend.
      const needle = deferred.toLowerCase();
      const searchable = [row.name, row.variant, row.code, row.product_code, row.slug, row.label, row.kind_label, row.brand, row.description];
      rows = rows.filter((row) => searchable.some((value) => String(value || "").toLowerCase().includes(needle)));
    }
    return rows;
  }, [productRows, materialRows, deferred]);

  const selection = useTableSelection(stockRows);
  const total = useListTotalCount(undefined, { fallbackTotal: stockRows.length, label: "Barang" });

  const entryIsMaterial = entryForm?.jenis === "material";
  const currentStock = Number(entryForm?.row?.stock || 0);
  const entryDelta = entryForm ? (entryForm.mode === "set" ? Number(entryForm.amount || 0) - currentStock : Number(entryForm.amount || 0)) : 0;
  const itemOptions = useMemo(
    () => stockRows.filter((row) => !entryForm?.jenis || row.__kind === entryForm.jenis).map((row) => ({ value: row.id, label: row.label })),
    [stockRows, entryForm?.jenis],
  );

  // Bar subtab editor, satu desain dengan editor Product & Keuangan.
  const formTabs = useMemo(() => [
    { id: "detail", label: "Detail Stok", icon: "edit_note" },
  ], []);
  const readOnlyInputClassName = `${inputClassName} bg-slate-50 text-slate-600`;

  const openCreate = () => {
    setEntryForm({ ...EMPTY_FORM });
    tabs?.openCreateTab({ label: "Upsert Stok" });
  };
  const openDetail = useCallback((row) => {
    setEntryForm({ ...EMPTY_FORM, jenis: row.__kind, row, unitCost: row.__kind === "material" ? String(row.average_cost ?? "") : "" });
    tabs?.openEditTab(row, { label: row.label || "Detail Stok" });
  }, [tabs]);
  const backToList = () => { setEntryForm(null); tabs?.openList(); };

  // Bersihkan state form saat tab form ditutup / pindah ke tab lain.
  useEffect(() => {
    if (!isFormOpen) setEntryForm(null);
  }, [isFormOpen]);

  const onPickImage = (event) => {
    const file = event.target.files?.[0] || null;
    setEntryForm((current) => {
      if (current?.preview) URL.revokeObjectURL(current.preview);
      return { ...current, image: file, preview: file ? URL.createObjectURL(file) : "" };
    });
  };

  const submitEntry = async () => {
    if (!entryForm || busy) return;
    if (!entryForm.row) { showError("Validasi", "Pilih produk atau bahan baku terlebih dahulu."); return; }
    if (!entryForm.image) { showError("Validasi", "Gambar wajib diunggah saat melakukan stok."); return; }
    const delta = entryDelta;
    if (!Number.isFinite(delta) || delta === 0) { showError("Validasi", "Perubahan stok tidak boleh nol."); return; }

    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("quantity_delta", String(delta));
      fd.append("notes", entryForm.notes || "Penyesuaian dari Persediaan");
      fd.append("image", entryForm.image);
      if (entryIsMaterial) {
        if (entryForm.unitCost !== "") fd.append("unit_cost", String(Number(entryForm.unitCost)));
        fd.append("reference_type", delta > 0 ? "restock" : "usage");
        await apiClient.post(`/api/v1/seller/inventory/materials/${entryForm.row.raw_id}/stock`, fd);
      } else {
        fd.append("variant_id", String(entryForm.row.raw_id));
        fd.append("movement_type", delta > 0 ? "inbound" : "outbound");
        await apiClient.post("/api/v1/seller/stock/adjustments", fd);
      }
      showSuccess("Stok", "Stok berhasil diperbarui.");
      setEntryForm(null);
      if (tabs) {
        tabs.markListDirty?.(tabs.activeParent?.id);
        tabs.openList();
      }
      products.refetch();
      materials.refetch();
    } catch (error) {
      showError("Gagal", getApiMessage(error, "Gagal memperbarui stok."));
    } finally {
      setBusy(false);
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget || busy) return;
    setBusy(true);
    try {
      if (deleteTarget.__kind === "material") {
        await deleteMaterial.mutateAsync(deleteTarget.raw_id);
      } else {
        await apiClient.post("/api/v1/excel/stock/bulk-delete", { ids: [String(deleteTarget.raw_id)] });
      }
      showSuccess("Hapus", "Data stok berhasil dihapus.");
      setDeleteTarget(null);
      products.refetch();
      materials.refetch();
    } catch (error) {
      showError("Gagal", getApiMessage(error, "Gagal menghapus data."));
    } finally {
      setBusy(false);
    }
  };

  const columns = useMemo(() => [
    { key: "kind_label", label: "Jenis", filterType: "select", options: [{ value: "Produk", label: "Produk" }, { value: "Bahan Baku", label: "Bahan Baku" }] },
    { key: "code", label: "Kode / SKU", filterType: "text" },
    { key: "name", label: "Nama", filterType: "text" },
    { key: "variant", label: "Varian", filterType: "text" },
    { key: "unit", label: "Satuan", filterType: "select", options: [] },
    {
      key: "stock",
      label: "Stok Fisik",
      filterType: "range",
      render: (row) => (
        <span className="inline-flex items-center gap-1.5">
          <span className={getStockStatus(row.stock, minimumOf(row)) === "safe" ? "" : "font-extrabold text-red-600"}>{number(row.stock)}</span>
          <StockStatusBadge stock={row.stock} minimum={minimumOf(row)} />
        </span>
      ),
    },
    { key: "po_stock", label: "Stok PO", filterType: "range", align: "right", valueOf: (row) => (row.__kind === "product" ? Number(row.po_stock || 0) : null), render: (row) => (row.__kind !== "product" ? <span className="text-slate-400">-</span> : number(row.po_stock || 0)) },
    { key: "stock_booked", label: "Stok Terjadwal", filterType: "range", align: "right", valueOf: (row) => (row.__kind === "product" ? Number(row.stock_booked || 0) : null), render: (row) => (row.__kind !== "product" ? <span className="text-slate-400">-</span> : number(row.stock_booked || 0)) },
    { key: "available_stock", label: "Stok Tersedia", filterType: "range", align: "right", valueOf: (row) => (row.__kind === "product" ? availableOf(row) : null), render: (row) => (row.__kind !== "product" ? <span className="text-slate-400">-</span> : number(availableOf(row))) },
    { key: "minimum_stock", label: "Minimum", filterType: "range", render: (row) => (minimumOf(row) === null ? "-" : number(minimumOf(row))) },
    { key: "average_cost", label: "Biaya / HPP", filterType: "range", align: "right", render: (row) => (row.average_cost === null || row.average_cost === undefined ? <span className="text-slate-400">-</span> : money(row.average_cost)) },
    { key: "stock_status", label: "Status Stok", filterType: "select", options: STOCK_STATUS_OPTIONS, valueOf: (row) => getStockStatus(row.stock, minimumOf(row)), render: (row) => {
      const status = getStockStatus(row.stock, minimumOf(row));
      return <span className={status === "safe" ? "rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700" : "rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-extrabold text-red-600"}>{stockStatusLabel(status)}</span>;
    } },
    {
      key: "actions",
      label: "Aksi",
      filterable: false,
      align: "right",
      width: 200,
      render: (row) => (
        <div className="flex items-center justify-end gap-1" onClick={(event) => event.stopPropagation()}>
          <button type="button" title="Upsert Stok" onClick={() => openDetail(row)} className="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-600 transition-colors hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700">
            <span className="material-symbols-outlined text-[17px]">edit_note</span>
          </button>
          <button type="button" title="Hapus" onClick={() => setDeleteTarget(row)} className="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-600 transition-colors hover:border-red-300 hover:bg-red-50 hover:text-red-600">
            <span className="material-symbols-outlined text-[17px]">delete</span>
          </button>
        </div>
      ),
    },
  ], [openDetail]);

  const columnVisibility = useColumnVisibility(columns, "inventory.stock-monitor-v1");

  const selectedProductRows = selection.selectedRows.filter((row) => row.__kind === "product");
  const chartPanel = <StockChart data={stockRows} isLoading={products.isLoading || materials.isLoading} />;

  // Form upsert memakai layout editor yang sama dengan Product & Keuangan:
  // FormEditorLayout + FormPageLayout, bar subtab lengket di atas, kartu
  // bagian per grup isian, dock aksi di kanan, dan footer aksi di layar kecil.
  if (isFormOpen && entryForm) {
    const hasItem = Boolean(entryForm.row);

    return (
      <>
        <form onSubmit={(e) => { e.preventDefault(); submitEntry(); }}>
          <FormEditorLayout
            actions={(
              <FormActionDock
                tone="emerald"
                save={{ icon: hasItem ? "save" : "add", label: hasItem ? "Simpan" : "Tambah" }}
                disabled={busy}
              />
            )}
          >
            <FormPageLayout
              header={(
                <div className="sticky top-0 z-30 -mx-3 -mt-px bg-slate-50 sm:-mx-4">
                  <div className="px-3 pt-2 sm:px-4">
                    <FormEditorTabs tabs={formTabs} activeTab="detail" onChange={() => {}} />
                  </div>
                </div>
              )}
            >
              {entryForm.row ? (
                <div className="space-y-5">
                  <FormEditorSection icon="inventory_2" title="Informasi Stok" description="Produk atau bahan baku yang akan diubah stoknya.">
                    <div className="grid gap-4 md:grid-cols-2">
                      <FormField label="Jenis" required>
                        <input readOnly tabIndex={-1} value={entryForm.row.kind_label === "Produk" ? "Produk" : "Bahan Baku"} className={readOnlyInputClassName} />
                      </FormField>
                      <FormField label="Kode / SKU">
                        <input readOnly tabIndex={-1} value={entryForm.row.code || "-"} className={readOnlyInputClassName} />
                      </FormField>
                      <FormField label="Nama" required>
                        <input readOnly tabIndex={-1} value={entryForm.row.name} className={readOnlyInputClassName} />
                      </FormField>
                      <FormField label="Varian">
                        <input readOnly tabIndex={-1} value={entryForm.row.variant || "-"} className={readOnlyInputClassName} />
                      </FormField>
                    </div>
                  </FormEditorSection>

                  <FormEditorSection icon="straighten" title="Stok Saat Ini" description="Stok fisik sebelum penyesuaian.">
                    <div className="grid gap-4 md:grid-cols-2">
                      <FormField label="Stok Fisik">
                        <input readOnly tabIndex={-1} value={`${number(currentStock)} ${entryForm.row.unit || ""}`} className={`${readOnlyInputClassName} font-extrabold`} />
                      </FormField>
                      <FormField label="Stok Minimum">
                        <input readOnly tabIndex={-1} value={entryForm.row.minimum_stock !== null && entryForm.row.minimum_stock !== undefined ? number(entryForm.row.minimum_stock) : "Tidak diset"} className={readOnlyInputClassName} />
                      </FormField>
                      <FormField label="Status Stok">
                        <div className={`${inputClassName} flex items-center`}>
                          <StockStatusBadge stock={entryForm.row.stock} minimum={entryForm.row.minimum_stock} />
                          {getStockStatus(entryForm.row.stock, entryForm.row.minimum_stock) === "safe" ? <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700">Aman</span> : null}
                        </div>
                      </FormField>
                    </div>
                  </FormEditorSection>

                  <FormEditorSection icon="tune" title="Penyesuaian Stok" description="Pilih mode dan nilai perubahan stok.">
                    <div className="grid gap-4 md:grid-cols-2">
                      <FormField label="Mode Perubahan" required>
                        <select value={entryForm.mode} onChange={(event) => setEntryForm((current) => ({ ...current, mode: event.target.value }))} className={inputClassName}>
                          <option value="delta">Tambah / Kurang (delta)</option>
                          <option value="set">Set Stok (Opname)</option>
                        </select>
                      </FormField>
                      <FormField label={entryForm.mode === "set" ? "Stok Baru" : "Perubahan Stok"} required hint={entryForm.mode === "set" ? "Stok fisik yang diinginkan setelah opname." : "Nilai positif untuk menambah, negatif untuk mengurangi."}>
                        <QuantityInput value={entryForm.amount ?? ""} onChange={(value) => setEntryForm((current) => ({ ...current, amount: value }))} ariaLabel="Nilai stok" />
                      </FormField>
                      {entryIsMaterial ? (
                        <FormField label="Biaya per Satuan" hint="Hanya untuk bahan baku. Dipakai untuk perhitungan average cost tertimbang.">
                          <FormattedNumberInput decimal min="0" value={entryForm.unitCost ?? ""} onChange={(value) => setEntryForm((current) => ({ ...current, unitCost: value }))} />
                        </FormField>
                      ) : null}
                    </div>
                  </FormEditorSection>

                  <FormEditorSection icon="notes" title="Catatan & Bukti" description="Alasan penyesuaian dan bukti gambar (wajib).">
                    <div className="grid gap-4 md:grid-cols-2">
                      <FormField label="Catatan" className="md:col-span-2">
                        <input value={entryForm.notes} onChange={(event) => setEntryForm((current) => ({ ...current, notes: event.target.value }))} placeholder="Alasan penyesuaian (opsional)" className={inputClassName} />
                      </FormField>
                      <FormField label="Gambar (wajib)" className="md:col-span-2">
                        <div className="flex items-center gap-3">
                          <input ref={fileRef} type="file" accept="image/*" onChange={onPickImage} className="hidden" />
                          <button type="button" onClick={() => fileRef.current?.click()} className="inline-flex h-11 items-center gap-2 rounded-[10px] border border-slate-200 px-3 text-sm font-bold text-slate-700 hover:bg-slate-50">
                            <span className="material-symbols-outlined text-[18px]">image</span>
                            {entryForm.image ? "Ganti Gambar" : "Pilih Gambar"}
                          </button>
                          {entryForm.preview ? <img src={entryForm.preview} alt="Pratinjau" className="h-16 w-16 rounded-[8px] object-cover ring-1 ring-slate-200" /> : null}
                        </div>
                      </FormField>
                    </div>
                  </FormEditorSection>
                </div>
              ) : (
                <div className="space-y-5">
                  <FormEditorSection icon="inventory_2" title="Pilih Jenis" description="Pilih apakah Anda ingin menyesuaikan stok Produk atau Bahan Baku.">
                    <div className="grid grid-cols-2 gap-2">
                      {[{ key: "product", label: "Produk", icon: "inventory_2" }, { key: "material", label: "Bahan Baku", icon: "science" }].map((option) => (
                        <button
                          key={option.key}
                          type="button"
                          onClick={() => setEntryForm((current) => ({ ...current, jenis: option.key, row: null }))}
                          className={`flex h-11 items-center justify-center gap-2 rounded-[10px] border text-sm font-extrabold transition-colors ${entryForm.jenis === option.key ? "border-emerald-500 bg-emerald-50 text-emerald-700" : "border-slate-200 text-slate-600 hover:bg-slate-50"}`}
                        >
                          <span className="material-symbols-outlined text-[18px]">{option.icon}</span>
                          {option.label}
                        </button>
                      ))}
                    </div>
                  </FormEditorSection>

                  {entryForm.jenis ? (
                    <FormEditorSection icon="search" title="Pilih Item" description={`Pilih ${entryIsMaterial ? "bahan baku" : "produk"} yang akan diubah stoknya.`}>
                      <SearchableSelect
                        options={itemOptions}
                        value=""
                        onChange={(value) => {
                          const picked = stockRows.find((row) => row.id === value) || null;
                          setEntryForm((current) => ({ ...current, row: picked, unitCost: picked && picked.__kind === "material" ? String(picked.average_cost ?? "") : "" }));
                        }}
                        placeholder="Pilih item stok"
                      />
                    </FormEditorSection>
                  ) : null}
                </div>
              )}
            </FormPageLayout>
          </FormEditorLayout>

          <FormEditorFooter
            onCancel={backToList}
            cancelLabel="Kembali"
            submitLabel={hasItem ? "Simpan" : "Tambah"}
            submitIcon={hasItem ? "save" : "add"}
            disabled={busy}
            tone="emerald"
          />
        </form>

        <ConfirmDialog open={Boolean(deleteTarget)} title="Hapus Data Stok" message={`Hapus ${deleteTarget?.label || "data ini"}? Tindakan ini tidak dapat dibatalkan.`} pending={busy} onClose={() => setDeleteTarget(null)} onConfirm={confirmDelete} />
      </>
    );
  }

  return (
    <>
      <ModuleFrame
        title="Persediaan"
        subtitle="Pantau ketersediaan stok produk dan bahan baku. Stok PO, stok terjadwal, dan stok tersedia membantu mencegah kekurangan stok."
        query={query}
        onQueryChange={setQuery}
        liveSearch
        placeholder="Cari nama, SKU, varian, atau bahan baku"
        onRefresh={() => { products.refetch(); materials.refetch(); costImpacts.refetch?.(); }}
        refreshing={products.isFetching || materials.isFetching}
        totalCount={total.totalCount}
        totalLabel={total.totalLabel}
        totalTitle={total.totalTitle}
        onCreate={openCreate}
        createLabel="Restock Stok"
        selectionEnabled={selection.enabled}
        selectedCount={selection.selectedCount}
        onToggleSelection={selection.toggleEnabled}
        bulkActions={[]}
        columns={columnVisibility.allColumns}
        visibleColumns={columnVisibility.visibleKeys}
        onToggleColumn={columnVisibility.toggleColumn}
        onShowAllColumns={columnVisibility.showAll}
        onResetColumns={columnVisibility.reset}
        onApplyDefaultColumns={columnVisibility.applyAsDefault}
        onMoveColumn={columnVisibility.moveColumn}
        extraActions={
          <ExcelActionButtons
            module="stock"
            label="Stok Produk"
            selection={{ enabled: selection.enabled, selectedCount: selectedProductRows.length, selectedRows: selectedProductRows, toggleEnabled: selection.toggleEnabled }}
            rows={productRows}
            onRefresh={() => { products.refetch(); }}
            getRowId={(row) => row.raw_id}
            allowImport
            allowExport
            allowDelete
          />
        }
        viewMode={viewMode}
        onChangeViewMode={setViewMode}
        viewModeOptions={VIEW_MODE_OPTIONS}
      >
        <DataGrid
          viewMode={viewMode}
          chart={chartPanel}
          columnVisibility={columnVisibility}
          onFilterStateChange={total.onFilterStateChange}
          columns={columns}
          rows={stockRows}
          emptyText="Belum ada stok produk maupun bahan baku."
          onRowClick={openDetail}
          selectionEnabled={selection.enabled}
          selectedIds={selection.selectedIds}
          allSelected={selection.allSelected}
          onToggleRow={selection.toggleRow}
          onToggleAll={selection.toggleAll}
        />
      </ModuleFrame>

      <ConfirmDialog open={Boolean(deleteTarget)} title="Hapus Data Stok" message={`Hapus ${deleteTarget?.label || "data ini"}? Tindakan ini tidak dapat dibatalkan.`} pending={busy} onClose={() => setDeleteTarget(null)} onConfirm={confirmDelete} />
    </>
  );
}