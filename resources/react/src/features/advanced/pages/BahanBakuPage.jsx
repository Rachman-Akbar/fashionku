import { useSearchParams } from "react-router-dom";
import { useDeferredValue, useEffect, useMemo, useState } from "react";
import {
  advancedError,
  useAdjustRawMaterial,
  useDeleteRawMaterial,
  useRawMaterials,
  useSaveRawMaterial,
} from "@/features/advanced/services/advancedMarketplaceService";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { DataGrid } from "@/features/advanced/components/DataGrid";
import { buildDatabaseColumns } from "@/shared/utils/tableData";
import { useListTotalCount } from "@/shared/hooks/useListTotalCount";
import { FormModal } from "@/features/advanced/components/FormModal";
import { Input } from "@/shared/components/ui/Input";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { FormField, inputClassName } from "@/shared/components/form/FormField";
import { QuantityInput } from "@/shared/components/form/QuantityInput";
import { StockStatusBadge, getStockStatus, stockStatusLabel, STOCK_STATUS_OPTIONS } from "@/shared/utils/stockStatus";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { ImageFilePicker } from "@/shared/components/form/ImageFilePicker";
import { EditorTabs } from "@/shared/components/ui/EditorTabs";
import { MaterialStockHistory } from "@/features/advanced/components/MaterialStockHistory";
import { useViewMode } from "@/shared/hooks/useViewMode";
import { useEntityEditor, useRefreshOnListActivation, useTableSelection, useColumnVisibility } from "@/shared/hooks";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";
import { toastError, toastSuccess } from "@/shared/utils/userFeedback";
import { ExcelActionButtons } from "@/shared/excel";

const MATERIAL_EMPTY = { code: "", name: "", unit: "pcs", minimum_stock: 0, average_cost: 0, is_active: true, image: "", stock: 0 };
const DEFAULT_UNITS = ["pcs", "kg", "gram", "liter", "ml", "meter", "cm", "dus", "botol", "sachet", "lusin", "pack", "rim", "unit", "buah"];

function money(value) {
  return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value || 0));
}

function number(value, digits = 4) {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: digits }).format(Number(value || 0));
}

export default function BahanBakuPage() {
  const [viewMode, setViewMode] = useViewMode("raw-materials");
  const [query, setQuery] = useState("");
  const deferred = useDeferredValue(query.trim());
  const [materialForm, setMaterialForm] = useState(null);
  const [materialInitial, setMaterialInitial] = useState(null);
  // Tab aktif pada form bahan baku: "umum" | "gambar" | "stok". Riwayat stok
  // berada di tab Stok, jadi deep link ?riwayat=<id> membuka tab tersebut.
  const [materialTab, setMaterialTab] = useState("umum");
  // Sama seperti halaman Product: tambah/edit bahan baku membuka tab data
  // sendiri di samping tab daftar (hijau), bukan lapisan di atas daftar.
  const editor = useEntityEditor({ getEditLabel: (row) => row.name || row.code || "Bahan Baku" });
  const [materialAdjust, setMaterialAdjust] = useState(null);
  const [materialDelete, setMaterialDelete] = useState(null);
  const [extraUnits, setExtraUnits] = useState([]);
  const [delta, setDelta] = useState("");
  const [stockReference, setStockReference] = useState("");
  const [unitCost, setUnitCost] = useState("");
  const [unitCostInitial, setUnitCostInitial] = useState("");
  const [activeToggleId, setActiveToggleId] = useState(null);
  const [optimisticMaterialStates, setOptimisticMaterialStates] = useState({});

  const materials = useRawMaterials({ per_page: 100, ...(deferred ? { search: deferred } : {}) });
  const saveMaterial = useSaveRawMaterial();
  const deleteMaterial = useDeleteRawMaterial();
  const adjustMaterial = useAdjustRawMaterial();

  const materialRows = useMemo(() => materials.data?.rows || [], [materials.data?.rows]);
  useRefreshOnListActivation({ isListActive: editor.isListActive, listRevision: editor.listRevision, refetch: materials.refetch });
  // Pemilihan baris memakai hook yang sama dengan halaman Product: mode
  // pemilihan (enabled) terpisah dari baris terpilih (selectedIds). Sebelumnya
  // enabled dikaitkan dengan jumlah baris terpilih sehingga membuka mode
  // pemilihan langsung menyeleksi semua dan menekan header checkbox malah
  // mematikan mode.
  const selection = useTableSelection(materialRows);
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
    extraUnits.forEach(feed);
    return options;
  }, [materialRows, extraUnits]);

  const createUnit = async (name) => {
    const clean = String(name || "").trim();
    if (!clean) return null;
    setExtraUnits((current) => (current.includes(clean) ? current : [...current, clean]));
    setMaterialForm((current) => ({ ...current, unit: clean }));
    return { value: clean, label: clean };
  };

  const totalMaterials = useListTotalCount(materials.data?.meta, { label: "Bahan Baku" });

  const openMaterial = (row) => {
    setMaterialTab("umum");
    if (row?.id) editor.edit(row);
    else editor.create();
  };

  // Dipakai tombol "Bahan Baru" pada tab HPP produk: buka halaman ini dengan
  // ?new=1 agar form bahan baku langsung terbuka.
  const [searchParams, setSearchParams] = useSearchParams();
  useEffect(() => {
    if (!searchParams.has("new")) return;
    openMaterial(null);
    const next = new URLSearchParams(searchParams);
    next.delete("new");
    setSearchParams(next, { replace: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams, setSearchParams]);

  // Isi form disemai ulang setiap tab entitas aktif berubah (create/edit).
  useEffect(() => {
    if (!editor.open) {
      setMaterialForm(null);
      setMaterialInitial(null);
      return;
    }
    const draft = editor.entity ? { ...editor.entity } : { ...MATERIAL_EMPTY };
    setMaterialInitial({ ...draft });
    setMaterialForm(draft);
  }, [editor.open, editor.activeTab?.id]);

  const openStock = (row) => {
    setMaterialAdjust(row);
    setDelta("");
    setUnitCost(String(row?.average_cost || ""));
    setUnitCostInitial(String(row?.average_cost || ""));
    setStockReference("");
  };

  // Deep link dari menu Stock: ?stock=<id> membuka form stok, ?biaya=<id>
  // membuka form biaya bahan baku, ?riwayat=<id> membuka tab riwayat stok.
  // Parameter langsung dibersihkan agar refresh tidak membuka form lagi.
  useEffect(() => {
    const stockId = searchParams.get("stock");
    const costId = searchParams.get("biaya");
    const historyId = searchParams.get("riwayat");
    const targetId = stockId || costId || historyId;
    if (!targetId || !materialRows.length) return;
    const row = materialRows.find((item) => String(item.id) === String(targetId));
    if (!row) return;
    const next = new URLSearchParams(searchParams);
    ["stock", "biaya", "riwayat"].forEach((key) => next.delete(key));
    setSearchParams(next, { replace: true });
    if (stockId) {
      openStock(row);
      return;
    }
    openMaterial(row);
    setMaterialTab(historyId ? "stok" : "umum");
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams, setSearchParams, materialRows]);

  const materialDirty = useMemo(() => {
    if (!materialForm || !materialInitial) return true;
    const keys = ["code", "name", "unit", "stock", "minimum_stock", "average_cost", "is_active", "image"];
    return keys.some((key) => String(materialForm[key] ?? "") !== String(materialInitial[key] ?? ""));
  }, [materialForm, materialInitial]);

  const stockDirty = Number(delta) !== 0 || String(unitCost || "") !== String(unitCostInitial || "") || String(stockReference || "").trim() !== "";

  const materialColumns = [
    { key: "code", label: "Kode", filterType: "text" },
    { key: "name", label: "Bahan Baku", filterType: "text" },
    { key: "image", label: "Gambar", filterType: "text", render: (row) => row.image ? <img src={resolveMediaUrl(row.image)} alt="" className="h-10 w-10 rounded object-cover ring-1 ring-slate-200" /> : <span className="text-slate-400 text-xs">—</span> },
    { key: "unit", label: "Satuan", filterType: "select", options: unitOptions },
    { key: "stock", label: "Stok", filterType: "range", render: (row) => (
      <span className="inline-flex items-center gap-1.5">
        <span className={getStockStatus(row.stock, row.minimum_stock) === "safe" ? "" : "font-extrabold text-red-600"}>{number(row.stock)}</span>
        <StockStatusBadge stock={row.stock} minimum={row.minimum_stock} />
      </span>
    ) },
    { key: "stock_status", label: "Status Stok", filterType: "select", options: STOCK_STATUS_OPTIONS, valueOf: (row) => getStockStatus(row.stock, row.minimum_stock), render: (row) => {
      const status = getStockStatus(row.stock, row.minimum_stock);
      return <span className={status === "safe" ? "rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700" : "rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-extrabold text-red-600"}>{stockStatusLabel(status)}</span>;
    } },
    { key: "minimum_stock", label: "Minimum", filterType: "range" },
    { key: "average_cost", label: "Biaya Rata-rata", filterType: "range", render: (row) => money(row.average_cost), align: "right" },
    { key: "is_active", label: "Status", filterType: "select", options: [{ value: "true", label: "Aktif" }, { value: "false", label: "Non-Aktif" }], render: (row) => <InlineActiveSwitch checked={optimisticMaterialStates[String(row.id)] ?? (row.is_active !== false)} pending={activeToggleId === row.id} activeLabel="Aktif" inactiveLabel="Non-Aktif" compact showLabel={false} onChange={(next) => toggleMaterialActive(row, next)} /> },
    {
      key: "actions",
      label: "Aksi",
      defaultVisible: false,
      filterable: false,
      width: 132,
      render: (row) => (
        <div className="flex items-center gap-1" onClick={(event) => event.stopPropagation()}>
          <button type="button" title="Stock / Restock" onClick={() => openStock(row)} className="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-600 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700"><span className="material-symbols-outlined text-[17px]">add_box</span></button>
          <button type="button" title="Edit" onClick={() => openMaterial(row)} className="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-600 hover:border-amber-300 hover:bg-amber-50 hover:text-amber-700"><span className="material-symbols-outlined text-[17px]">edit</span></button>
          <button type="button" title="Hapus" onClick={() => setMaterialDelete(row)} className="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-600 hover:border-red-300 hover:bg-red-50 hover:text-red-600"><span className="material-symbols-outlined text-[17px]">delete</span></button>
        </div>
      ),
    },
    // Sisa kolom database bahan baku (timestamp & soft delete) tampil otomatis.
    ...buildDatabaseColumns(materialRows, {
      omit: ["id", "code", "name", "image", "unit", "stock", "minimum_stock", "average_cost", "is_active"],
      labels: { created_at: "Dibuat", updated_at: "Diubah", deleted_at: "Dihapus" },
    }),
  ];

  // Visibilitas & urutan kolom dikelola langsung halaman (sama seperti halaman
  // Product), lalu diteruskan eksplisit ke ModuleFrame (toolbar "Pilih kolom")
  // dan DataGrid. Pendekatan ini menggantikan registrasi context yang rapuh
  // ketika kolom dinamis (timestamp/soft delete) berubah.
  const columnVisibility = useColumnVisibility(materialColumns, "inventory.raw-materials-v2");

  const materialCard = {
    title: (row) => row.name || row.code || "Bahan Baku",
    subtitle: (row) => row.code || "-",
    badges: [(row) => (
      <span className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold ${row.is_active ? "bg-emerald-50 text-emerald-700" : "bg-slate-100 text-slate-600"}`}>
        {row.is_active ? "Aktif" : "Non-Aktif"}
      </span>
    )],
    fields: [
      { label: "Gambar", render: (row) => row.image ? <img src={resolveMediaUrl(row.image)} alt="" className="h-16 w-16 rounded object-cover ring-1 ring-slate-200" /> : <span className="text-slate-400 text-xs">—</span> },
      { label: "Satuan", render: (row) => row.unit || "-" },
      { label: "Stok", render: (row) => number(row.stock) },
      { label: "Minimum", render: (row) => number(row.minimum_stock) },
      { label: "Biaya Rata-rata", render: (row) => money(row.average_cost) },
    ],
  };

  const toggleMaterialActive = async (row, next) => {
    if (saveMaterial.isPending) return;
    const id = String(row.id);
    const previous = row.is_active !== false;
    setActiveToggleId(id);
    setOptimisticMaterialStates((prev) => ({ ...prev, [id]: next }));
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
      toastSuccess("Status Bahan Baku", `${row.name || row.code} ditandai ${next ? "aktif" : "non-aktif"}.`);
      setOptimisticMaterialStates((prev) => { const { [id]: _removed, ...rest } = prev; return rest; });
    } catch (error) {
      setOptimisticMaterialStates((prev) => ({ ...prev, [id]: previous }));
      toastError("Status Bahan Baku", advancedError(error));
    } finally {
      setActiveToggleId(null);
    }
  };

  const submitMaterial = async () => {
    if (!materialForm || saveMaterial.isPending || !materialDirty) return;
    try {
      await saveMaterial.mutateAsync({ id: materialForm?.id, values: materialForm });
      setMaterialForm(null);
      setMaterialInitial(null);
      toastSuccess("Simpan Bahan Baku", "Bahan baku berhasil disimpan.");
      editor.completeSave();
      materials.refetch();
    } catch (error) {
      toastError("Simpan Bahan Baku", advancedError(error));
    }
  };

  const removeMaterial = async () => {
    if (!materialDelete || deleteMaterial.isPending) return;
    try {
      await deleteMaterial.mutateAsync(materialDelete.id);
      setMaterialDelete(null);
      selection.clear();
      if (editor.entity && String(editor.entity.id) === String(materialDelete.id)) editor.close({ force: true });
      toastSuccess("Hapus Bahan Baku", `Bahan baku ${materialDelete.name || materialDelete.code} berhasil dihapus.`);
      materials.refetch();
    } catch (error) {
      toastError("Hapus Bahan Baku", advancedError(error));
    }
  };

  const submitMaterialStock = async () => {
    if (!materialAdjust || adjustMaterial.isPending || !stockDirty) return;
    try {
      await adjustMaterial.mutateAsync({ id: materialAdjust.id, values: { quantity_delta: Number(delta), unit_cost: unitCost ? Number(unitCost) : null, reference_type: Number(delta) > 0 ? "restock" : "usage", reference_number: String(stockReference || "").trim() || null, notes: "Pergerakan dari Persediaan" } });
      setMaterialAdjust(null);
      setDelta("");
      setUnitCost("");
      setUnitCostInitial("");
      setStockReference("");
      toastSuccess("Stock / Restock Bahan Baku", "Stok bahan baku berhasil diperbarui.");
      materials.refetch();
    } catch (error) {
      toastError("Stock / Restock Bahan Baku", advancedError(error));
    }
  };

  const openMaterialStock = () => {
    const row = materialForm;
    if (!row?.id) return;
    setMaterialForm(null);
    setMaterialInitial(null);
    editor.close();
    openStock(row);
  };

  // Isi tiap tab form bahan baku, disusun seperti tab editor produk: satu
  // kartu per bagian, grid dua kolom yang sejajar di layar lebar.
  const materialTabContent = {
    umum: (
      <section className="rounded-[10px] bg-white p-5 ring-1 ring-slate-200">
        <div className="flex items-center gap-[5px]">
          <span className="material-symbols-outlined text-slate-400">description</span>
          <h2 className="text-sm font-extrabold uppercase tracking-wide text-slate-500">Informasi Umum</h2>
        </div>
        <p className="mt-0.5 text-xs text-slate-500">Identitas bahan baku yang dipakai pada resep produk dan daftar persediaan.</p>

        <div className="mt-3 grid grid-cols-1 gap-4 md:grid-cols-2">
          <FormField label="Kode" hint="Kosongkan agar dibuat otomatis oleh sistem (mis. RM-GULA), atau isi kode manual."><Input value={materialForm?.code || ""} onChange={(event) => setMaterialForm((current) => ({ ...current, code: event.target.value }))} placeholder="Otomatis bila dikosongkan" /></FormField>
          <FormField label="Nama" required><Input value={materialForm?.name || ""} onChange={(event) => setMaterialForm((current) => ({ ...current, name: event.target.value }))} required /></FormField>
          <FormField label="Satuan" required hint="Pilih satuan yang sudah ada, atau ketik satuan baru untuk menambah langsung ke daftar."><SearchableSelect value={materialForm?.unit || ""} onChange={(nextValue) => setMaterialForm((current) => ({ ...current, unit: nextValue }))} options={unitOptions} clearable={false} onCreate={createUnit} createLabel={(name) => `Satuan “${name}” belum ada, tambahkan sekarang`} placeholder="Pilih / ketik satuan" searchPlaceholder="Cari atau ketik satuan baru" /></FormField>
          <FormField label="Biaya Rata-rata" hint={materialForm?.id ? "Perubahan biaya di sini tercatat sebagai histori biaya dan menghitung ulang HPP produk yang memakai bahan ini." : "Biaya awal bahan sebelum transaksi restock pertama."}><FormattedNumberInput decimal min="0" value={materialForm?.average_cost || 0} onChange={(value) => setMaterialForm((current) => ({ ...current, average_cost: value }))} /></FormField>
        </div>
      </section>
    ),
    gambar: (
      <section className="rounded-[10px] bg-white p-5 ring-1 ring-slate-200">
        <div className="flex items-center gap-[5px]">
          <span className="material-symbols-outlined text-slate-400">image</span>
          <h2 className="text-sm font-extrabold uppercase tracking-wide text-slate-500">Gambar Bahan Baku</h2>
        </div>
        <p className="mt-0.5 text-xs text-slate-500">Unggah satu gambar (JPG, PNG, atau WEBP, maks. 5 MB) sebagai penanda visual bahan baku.</p>

        <div className="mt-3 grid gap-4 md:grid-cols-2">
          <div className="md:col-span-2 sm:max-w-sm">
            <ImageFilePicker value={materialForm?.image || ""} onChange={(url) => setMaterialForm((current) => ({ ...current, image: url }))} scope="materials" />
          </div>
        </div>
      </section>
    ),
    stok: (
      <div className="space-y-4">
        <section className="rounded-[10px] bg-white p-4 ring-1 ring-slate-200">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-[5px]">
              <span className="material-symbols-outlined text-slate-400">warehouse</span>
              <h2 className="text-sm font-extrabold uppercase tracking-wide text-slate-500">Stok</h2>
            </div>
            <div className="rounded-[8px] bg-slate-50 px-3 py-1.5 text-right ring-1 ring-inset ring-slate-200">
              <p className="text-[10px] font-extrabold uppercase tracking-wide text-slate-400">Tersedia</p>
              <p className="text-base font-extrabold leading-6 text-slate-900">{number(materialForm?.stock || 0)} {materialForm?.unit || ""}</p>
            </div>
          </div>
          <div className="mt-3 space-y-2">
            <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
              {materialForm?.id ? (
                <FormField label="Stok" hint="Saldo stok hanya dapat diubah melalui Stock / Restock.">
                  <button type="button" onClick={openMaterialStock} className="flex h-10 w-full items-center justify-between gap-1.5 rounded-[8px] border border-emerald-200 bg-emerald-50 px-3 text-sm font-extrabold text-emerald-700 transition-colors hover:bg-emerald-100">
                    {number(materialForm?.stock)} {materialForm?.unit || ""}
                    <span className="material-symbols-outlined text-[16px]">arrow_forward</span>
                  </button>
                </FormField>
              ) : (
                <FormField label="Stok awal" hint="Stok awal saat bahan baku dibuat.">
                  <QuantityInput min="0" value={materialForm?.stock || 0} onChange={(value) => setMaterialForm((current) => ({ ...current, stock: value }))} className={`${inputClassName} h-10`} />
                </FormField>
              )}
              <FormField label="Minimal stok" hint="Batas stok minimum untuk pengingat restock.">
                <QuantityInput min="0" value={materialForm?.minimum_stock || 0} onChange={(value) => setMaterialForm((current) => ({ ...current, minimum_stock: value }))} className={`${inputClassName} h-10`} />
              </FormField>
            </div>
          </div>
        </section>
        <section className="rounded-[10px] border border-slate-200 bg-white">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-2">
            <div className="flex items-center gap-[5px]">
              <span className="material-symbols-outlined text-slate-400 text-[18px]">history</span>
              <h2 className="text-xs font-extrabold uppercase tracking-wide text-slate-500">Riwayat Pergerakan Stok</h2>
            </div>
          </div>
          <MaterialStockHistory materialId={materialForm?.id || ""} />
        </section>
      </div>
    ),
  };

  const materialTabs = [
    { id: "umum", label: "Umum", icon: "description" },
    { id: "gambar", label: "Gambar", icon: "image" },
    { id: "stok", label: "Stok", icon: "inventory_2" },
  ];

  return (
    <>
      {editor.isListActive ? <ModuleFrame
        title="Bahan Baku (Master Data)"
        subtitle="Kelola master data bahan baku yang digunakan oleh produk. Stok berkurang otomatis saat produk dengan resep bahan baku diproduksi."
        query={query}
        onQueryChange={setQuery}
        onRefresh={() => { materials.refetch(); }}
        refreshing={false}
        totalCount={totalMaterials?.totalCount}
        totalLabel={totalMaterials?.totalLabel}
        totalTitle={totalMaterials?.totalTitle}
        onCreate={() => openMaterial(null)}
        createLabel="Bahan Baku"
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
        viewMode={viewMode}
        onChangeViewMode={setViewMode}
        extraActions={
          <ExcelActionButtons
            module="raw-material"
            label="Bahan Baku"
            selection={selection}
            rows={materialRows}
            onRefresh={() => { materials.refetch(); }}
            onCompleted={() => {}}
            getRowId={(row) => row.id}
            allowImport={true}
            allowExport={true}
            allowDelete={true}
          />
        }
      >
        <DataGrid viewMode={viewMode} card={materialCard} storageKey="inventory.raw-materials-v2" columnVisibility={columnVisibility} onFilterStateChange={totalMaterials.onFilterStateChange} columns={materialColumns} rows={materialRows} emptyText="Bahan baku belum tersedia." onRowClick={(row) => (row.id ? openMaterial(row) : undefined)} selectionEnabled={selection.enabled} selectedIds={selection.selectedIds} allSelected={selection.allSelected} onToggleRow={selection.toggleRow} onToggleAll={selection.toggleAll} />
      </ModuleFrame> : null}

      <FormModal presentation="page" open={Boolean(materialForm)} title={materialForm?.id ? "Edit Bahan Baku" : "Data Baru Bahan Baku"} onClose={() => { setMaterialForm(null); setMaterialInitial(null); }} onSubmit={submitMaterial} busy={saveMaterial.isPending} dirty={materialDirty} submitLabel="Simpan" onDelete={materialForm?.id ? () => { setMaterialDelete(materialForm); setMaterialForm(null); setMaterialInitial(null); } : undefined} extraActions={materialForm?.id ? [{ icon: "add_box", label: "Stock / Restock", tone: "teal", onClick: openMaterialStock }] : []}
        header={<EditorTabs tabs={materialTabs} active={materialTab} onChange={setMaterialTab} />}
      >
        {materialTabContent[materialTab] || materialTabContent.umum}
      </FormModal>

      <FormModal presentation="modal" open={Boolean(materialAdjust)} title="Stock / Restock Bahan Baku" onClose={() => setMaterialAdjust(null)} onSubmit={submitMaterialStock} busy={adjustMaterial.isPending} dirty={stockDirty} submitLabel="Simpan">
        <FormField label="Perubahan Stok" required hint="Positif untuk restock, negatif untuk pemakaian."><QuantityInput value={delta} onChange={(value) => setDelta(value)} ariaLabel="Perubahan stok" /></FormField>
        <FormField label="Biaya per Satuan" hint="Saat restock, nilai ini dipakai untuk average cost tertimbang."><FormattedNumberInput decimal step="0.0001" min="0" value={unitCost} onChange={(value) => setUnitCost(value)} /></FormField>
        <FormField label="No. Referensi Stok" hint="Boleh diisi manual, atau kosongkan agar sistem membuat nomor otomatis."><Input value={stockReference} onChange={(event) => setStockReference(event.target.value)} placeholder="Kosongkan untuk nomor otomatis" /></FormField>
      </FormModal>

      <ConfirmDialog open={Boolean(materialDelete)} title="Hapus Bahan Baku" message={`Bahan baku “${materialDelete?.name || materialDelete?.code || ""}” akan dihapus dari master. Riwayat pergerakan stok tetap tersimpan.`} pending={deleteMaterial.isPending} onClose={() => setMaterialDelete(null)} onConfirm={removeMaterial} />
    </>
  );
}
