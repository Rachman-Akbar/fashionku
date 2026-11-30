import { useDeferredValue, useMemo, useState } from "react";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { DataGrid } from "@/features/advanced/components/DataGrid";
import "@/shared/charts/ChartPanels";
import { Bar } from "react-chartjs-2";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { ExcelActionButtons } from "@/shared/excel";
import { useListTotalCount } from "@/shared/hooks/useListTotalCount";
import { useColumnVisibility, useTableSelection, useViewMode } from "@/shared/hooks";
import { toolbarControlClassName } from "@/shared/components/crud/toolbarControlClassName";
import { StockStatusBadge, getStockStatus, stockStatusLabel, STOCK_STATUS_OPTIONS } from "@/shared/utils/stockStatus";
import { useManageableProducts, useRawMaterials, useRawMaterialCostImpacts, useAdjustStock, useAdjustRawMaterial, useDeleteRawMaterial } from "@/features/advanced/services/advancedMarketplaceService";
import { apiClient, getApiMessage } from "@/core/utils/apiClient";
import { FormModal, Field } from "@/features/advanced/components/FormModal";
import { Input } from "@/shared/components/ui/Input";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { QuantityInput } from "@/shared/components/form/QuantityInput";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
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

// Panel grafik khusus halaman Stok. Menerima `data` berupa array baris yang
// SUDAH terfilter (DataGrid mengirim sortedRows), sehingga grafik ikut terfilter
// oleh pencarian & filter header sama seperti tabel. Menampilkan ringkasan
// kartu + grafik produk (3 seri: Fisik, PO, Terjadwal) dan bahan baku.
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
        <div className="grid gap-4 lg:grid-cols-2">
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
  const [viewMode, setViewMode] = useViewMode("stock");
  const [query, setQuery] = useState("");
  const [jenisFilter, setJenisFilter] = useState("semua");
  const [entryForm, setEntryForm] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [busy, setBusy] = useState(false);
  const deferred = useDeferredValue(query.trim());

  const products = useManageableProducts({ per_page: 100, is_active: true });
  const materials = useRawMaterials({ per_page: 100, ...(deferred ? { search: deferred } : {}) });
  const costImpacts = useRawMaterialCostImpacts({ per_page: 100 });
  const adjustStock = useAdjustStock();
  const adjustMaterial = useAdjustRawMaterial();
  const deleteMaterial = useDeleteRawMaterial();

  // HPP terbaru per produk dari histori dampak biaya bahan baku.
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
    if (jenisFilter === "produk") rows = rows.filter((row) => row.__kind === "product");
    else if (jenisFilter === "bahan-baku") rows = rows.filter((row) => row.__kind === "material");
    if (deferred) {
      const needle = deferred.toLowerCase();
      rows = rows.filter((row) => [row.name, row.variant, row.code, row.kind_label].some((value) => String(value || "").toLowerCase().includes(needle)));
    }
    return rows;
  }, [productRows, materialRows, deferred, jenisFilter]);

  const selection = useTableSelection(stockRows);
  const total = useListTotalCount(undefined, { fallbackTotal: stockRows.length, label: "Barang" });

  const entryIsMaterial = entryForm?.row?.__kind === "material";
  const currentStock = Number(entryForm?.row?.stock || 0);
  // Mode "set" = opname (target stok baru), mode "delta" = tambah/kurang.
  const entryDelta = entryForm ? (entryForm.mode === "set" ? Number(entryForm.amount || 0) - currentStock : Number(entryForm.amount || 0)) : 0;

  const openCreate = () => setEntryForm({ row: null, mode: "delta", amount: "", unitCost: "", notes: "" });

  const submitEntry = async () => {
    if (!entryForm || busy) return;
    if (!entryForm.row) {
      showError("Validasi", "Pilih produk atau bahan baku terlebih dahulu.");
      return;
    }
    const delta = entryDelta;
    if (!Number.isFinite(delta) || delta === 0) {
      showError("Validasi", "Perubahan stok tidak boleh nol.");
      return;
    }
    setBusy(true);
    try {
      if (entryIsMaterial) {
        await adjustMaterial.mutateAsync({
          id: entryForm.row.raw_id,
          values: {
            quantity_delta: delta,
            unit_cost: entryForm.unitCost !== "" ? Number(entryForm.unitCost) : null,
            reference_type: delta > 0 ? "restock" : "usage",
            notes: entryForm.notes || "Penyesuaian dari Persediaan",
          },
        });
      } else {
        await adjustStock.mutateAsync({
          variant_id: entryForm.row.raw_id,
          quantity_delta: delta,
          movement_type: delta > 0 ? "inbound" : "outbound",
          notes: entryForm.notes || "Penyesuaian dari Persediaan",
        });
      }
      showSuccess("Stok", "Stok berhasil diperbarui.");
      setEntryForm(null);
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
          <button
            type="button"
            title="Upsert Stok"
            onClick={() => setEntryForm({ row, mode: "delta", amount: "", unitCost: row.__kind === "material" ? String(row.average_cost ?? "") : "", notes: "" })}
            className="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-600 transition-colors hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700"
          >
            <span className="material-symbols-outlined text-[17px]">edit_note</span>
          </button>
          <button
            type="button"
            title="Hapus"
            onClick={() => setDeleteTarget(row)}
            className="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-600 transition-colors hover:border-red-300 hover:bg-red-50 hover:text-red-600"
          >
            <span className="material-symbols-outlined text-[17px]">delete</span>
          </button>
        </div>
      ),
    },
  ], []);

  const columnVisibility = useColumnVisibility(columns, "inventory.stock-monitor-v1");

  const filters = (
    <>
      <input
        type="text"
        value={query}
        onChange={(event) => setQuery(event.target.value)}
        placeholder="Cari produk, varian, atau bahan baku"
        className={toolbarControlClassName}
      />
      <select
        value={jenisFilter}
        onChange={(event) => setJenisFilter(event.target.value)}
        className={toolbarControlClassName}
        aria-label="Filter jenis stok"
      >
        <option value="semua">Semua Jenis</option>
        <option value="produk">Produk</option>
        <option value="bahan-baku">Bahan Baku</option>
      </select>
    </>
  );

  const selectedProductRows = selection.selectedRows.filter((row) => row.__kind === "product");
  // Data grafik: DataGrid akan menimpa prop `data` dengan baris terfilter
  // (sortedRows), sehingga grafik ikut terfilter oleh search & filter header.
  const chartPanel = (
    <StockChart data={stockRows} isLoading={products.isLoading || materials.isLoading} />
  );

  return (
    <>
      <ModuleFrame
      title="Persediaan"
      subtitle="Pantau ketersediaan stok produk dan bahan baku. Stok PO, stok terjadwal, dan stok tersedia membantu mencegah kekurangan stok."
      query={query}
      onQueryChange={setQuery}
      liveSearch
      onRefresh={() => { products.refetch(); materials.refetch(); costImpacts.refetch?.(); }}
      refreshing={products.isFetching || materials.isFetching}
      filters={filters}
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
        selectionEnabled={selection.enabled}
        selectedIds={selection.selectedIds}
        allSelected={selection.allSelected}
        onToggleRow={selection.toggleRow}
        onToggleAll={selection.toggleAll}
      />
      </ModuleFrame>

      <FormModal
        presentation="modal"
        open={Boolean(entryForm)}
        title={entryForm ? (entryForm.row ? `Upsert Stok — ${entryForm.row.label}` : "Upsert Stok") : ""}
        onClose={() => setEntryForm(null)}
        onSubmit={(event) => { event.preventDefault(); submitEntry(); }}
        busy={busy}
        submitLabel="Simpan"
      >
        {!entryForm?.row ? (
          <Field label="Pilih Produk / Bahan Baku">
            <SearchableSelect
              options={stockRows.map((row) => ({ value: row.id, label: row.label }))}
              value={entryForm?.row?.id || ""}
              onChange={(value) => {
                const picked = stockRows.find((row) => row.id === value) || null;
                setEntryForm((current) => ({ ...current, row: picked, unitCost: picked && picked.__kind === "material" ? String(picked.average_cost ?? "") : "" }));
              }}
              placeholder="Pilih item stok"
            />
          </Field>
        ) : null}
        <Field label="Jenis">
          <Input value={entryForm?.row?.kind_label || ""} disabled />
        </Field>
        <Field label="Stok Saat Ini">
          <Input value={number(currentStock)} disabled />
        </Field>
        <Field label="Mode Perubahan">
          <select
            value={entryForm?.mode || "delta"}
            onChange={(event) => setEntryForm((current) => ({ ...current, mode: event.target.value }))}
            className="h-11 w-full rounded-[10px] border border-slate-200 bg-white px-3 text-sm text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
          >
            <option value="delta">Tambah / Kurang (delta)</option>
            <option value="set">Set Stok (Opname)</option>
          </select>
        </Field>
        <Field label={entryForm?.mode === "set" ? "Stok Baru" : "Perubahan Stok"}>
          <QuantityInput
            value={entryForm?.amount ?? ""}
            onChange={(value) => setEntryForm((current) => ({ ...current, amount: value }))}
            ariaLabel="Nilai stok"
          />
        </Field>
        {entryIsMaterial ? (
          <Field label="Biaya per Satuan">
            <FormattedNumberInput
              decimal
              min="0"
              value={entryForm?.unitCost ?? ""}
              onChange={(value) => setEntryForm((current) => ({ ...current, unitCost: value }))}
            />
          </Field>
        ) : null}
        <Field label="Catatan">
          <Input
            value={entryForm?.notes || ""}
            onChange={(event) => setEntryForm((current) => ({ ...current, notes: event.target.value }))}
            placeholder="Alasan penyesuaian (opsional)"
          />
        </Field>
      </FormModal>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Hapus Data Stok"
        message={`Hapus ${deleteTarget?.label || "data ini"}? Tindakan ini tidak dapat dibatalkan.`}
        pending={busy}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
      />
    </>
  );
}