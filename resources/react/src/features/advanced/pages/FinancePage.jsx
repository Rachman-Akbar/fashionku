import { useDeferredValue, useEffect, useMemo, useRef, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { advancedError, useDeleteFinance, useFinance, useFinanceDashboard } from "@/features/advanced/services/advancedMarketplaceService";
import { useListTotalCount } from "@/shared/hooks/useListTotalCount";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { DataGrid } from "@/features/advanced/components/DataGrid";
import { buildDatabaseColumns } from "@/shared/utils/tableData";
import { FinanceChartPanel } from "@/shared/charts/ChartPanels";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
import { useColumnFilterAutoLoad, useEntityEditor, useRefreshOnListActivation, useTableSelection, useColumnVisibility } from "@/shared/hooks";
import { closeLoading, showError, showLoading, showSuccess } from "@/shared/utils/sweetAlert";
import { ExcelActionButtons } from "@/shared/excel";
import { FinanceEditor } from "@/features/advanced/finance/FinanceEditor";
import {
  ALL_FINANCE_TYPES,
  DEBT_TYPES,
  TYPE_BADGE,
  canRecordPayment,
  isDebtTransaction,
  money,
  outstandingOf,
  paidPercent,
  ProofImageThumbs,
  typeLabel,
} from "@/features/advanced/finance/financeShared";

// Konstanta jenis transaksi tetap diekspor dari halaman agar pemakai lama
// (test & pintasan dashboard) tidak perlu tahu lokasi modulnya.
export { ALL_FINANCE_TYPES, DEBT_TYPES, isDebtTransaction };
export { typeLabel, money } from "@/features/advanced/finance/financeShared";

export default function FinancePage({ mode = "cashflow" }) {
  // Halaman Keuangan menampilkan seluruh jenis transaksi; halaman Hutang/Piutang
  // hanyalah pintasan yang menyaring dua jenis hutang-piutang.
  const allowedTypes = useMemo(() => (mode === "cashflow" ? ALL_FINANCE_TYPES : DEBT_TYPES), [mode]);
  const isDebtMode = mode !== "cashflow";
  const [viewMode, setViewMode] = useState("list");
  const viewModeOptions = [
    { key: "list", label: "Daftar", icon: "view_list" },
    { key: "chart", label: "Grafik", icon: "insert_chart" },
  ];

  const financeCard = {
    title: (row) => row.title || row.reference_number || "Data Keuangan",
    subtitle: (row) => [row.reference_number, row.occurred_at ? new Date(row.occurred_at).toLocaleDateString("id-ID") : null].filter(Boolean).join(" · ") || "-",
    badges: [
      (row) => (
        <span className={`inline-flex items-center rounded-[10px] px-2 py-0.5 text-[10px] font-extrabold uppercase ring-1 ring-inset ${TYPE_BADGE[row.type] || "bg-slate-50 text-slate-600 ring-slate-200"}`}>
          {typeLabel(row.type)}
        </span>
      ),
    ],
    fields: [
      { label: "Nominal", render: (row) => money(row.amount) },
      {
        label: "Terbayar / Sisa",
        render: (row) => `${money(row.paid_amount)} / ${money(row.amount)} (Sisa ${money(outstandingOf(row))})`,
      },
      { label: "Pesanan", render: (row) => row.order_number || "-" },
      { label: "Bukti", render: (row) => <ProofImageThumbs row={row} size={28} /> },
    ],
  };

  const [query, setQuery] = useState("");
  // Aksi cepat dashboard (mis. /admin/cashflow?new=expense) membuka formulir
  // dengan jenis tertentu; jenis pilihan disimpan di ref agar efek reset
  // formulir tidak perlu bergantung pada state tambahan.
  const [searchParams, setSearchParams] = useSearchParams();
  const presetTypeRef = useRef(null);
  const [pendingType, setPendingType] = useState(null);
  const [pendingSection, setPendingSection] = useState("detail");
  const [deleteTarget, setDeleteTarget] = useState(null);
  // Dipakai kolom tabel (dirender DataGrid) agar tombol Bayar bisa membuka
  // editor pada subtab Pembayaran tanpa bergantung pada urutan deklarasi.
  const openPaymentRef = useRef(null);
  const deferredQuery = useDeferredValue(query.trim());
  const editor = useEntityEditor({ getEditLabel: (row) => row.reference_number || row.title });

  const listQuery = useFinance({
    per_page: 20,
    type: allowedTypes.join(","),
    ...(deferredQuery ? { search: deferredQuery } : {}),
  });
  const chartQuery = useFinanceDashboard({ type: allowedTypes.join(",") });
  const deleteMutation = useDeleteFinance();
  const rows = listQuery.data?.rows || [];
  const selection = useTableSelection(rows);
  const total = useListTotalCount(listQuery.data?.meta, { label: "Transaksi" });
  // Filter kolom berjalan di client, jadi sisa halaman dimuat dulu saat filter aktif.
  useColumnFilterAutoLoad({ activeCount: total.filterState.activeCount, query: listQuery });

  useRefreshOnListActivation({ isListActive: editor.isListActive, listRevision: editor.listRevision, refetch: listQuery.refetch });

  // Dashboard mengirim `?new=<jenis>` (mis. expense) untuk membuka formulir
  // "Tambah" langsung: parameter dihapus dari URL lalu formulir dibuka pada
  // render berikutnya agar tab induk halaman sudah terdaftar di PanelTabs.
  useEffect(() => {
    const requested = searchParams.get("new");
    if (!requested || !allowedTypes.includes(requested)) return;
    setPendingType(requested);
    const nextParams = new URLSearchParams(searchParams);
    nextParams.delete("new");
    setSearchParams(nextParams, { replace: true });
  }, [allowedTypes, searchParams, setSearchParams]);

  useEffect(() => {
    if (!pendingType) return;
    presetTypeRef.current = pendingType;
    setPendingSection("detail");
    editor.create();
    setPendingType(null);
  }, [pendingType, editor]);

  // Tombol Bayar pada baris membuka tab data transaksi langsung di subtab
  // Pembayaran, sehingga pembayaran dicatat pada halaman yang sama dan
  // riwayatnya bisa dilihat pada subtab Riwayat Bayar.
  function openPayment(row) {
    presetTypeRef.current = null;
    setPendingSection("payment");
    editor.edit(row);
  }

  useEffect(() => {
    if (editor.isListActive) setPendingSection("detail");
  }, [editor.isListActive]);

  openPaymentRef.current = openPayment;

  const columns = useMemo(() => {
    const typeColumn = {
      key: "type",
      label: "Jenis",
      width: 120,
      minWidth: 110,
      filterType: "select",
      options: allowedTypes.map((item) => ({ value: item, label: typeLabel(item) })),
      render: (row) => (
        <span className={`inline-flex items-center rounded-[10px] px-2 py-0.5 text-[11px] font-extrabold uppercase ring-1 ring-inset ${TYPE_BADGE[row.type] || "bg-slate-50 text-slate-600 ring-slate-200"}`}>
          {typeLabel(row.type)}
        </span>
      ),
    };

    const list = [
      { key: "reference_number", label: "Referensi" },
      { key: "title", label: "Keterangan" },
      ...(isDebtMode ? [{
        key: "counterparty_name",
        label: "Yang Bersangkutan",
        valueOf: (row) => row.counterparty_name || "",
        render: (row) => row.counterparty_name || "-",
      }] : []),
      { key: "order_number", label: "Pesanan" },
      { key: "amount", label: "Nominal", render: (row) => <span className="font-bold text-slate-900">{money(row.amount)}</span> },
      {
        key: "paid_progress",
        label: "Terbayar / Sisa",
        width: 200,
        minWidth: 160,
        valueOf: (row) => `${money(row.paid_amount)} / ${money(row.amount)} · ${paidPercent(row)}%`,
        render: (row) => {
          const percent = paidPercent(row);
          const outstanding = outstandingOf(row);
          const done = !isDebtTransaction(row.type) || outstanding <= 0;
          return (
            <div className="flex flex-col gap-1.5">
              <div className="flex items-center justify-between text-xs text-slate-600">
                <span>{money(row.paid_amount)} / {money(row.amount)}</span>
                <span className={`font-bold ${done ? "text-emerald-700" : percent >= 50 ? "text-amber-700" : "text-rose-700"}`}>{percent}%</span>
              </div>
              <div className="h-2 overflow-hidden rounded-full bg-slate-200">
                <div className={`h-full transition-all duration-300 ${done ? "bg-emerald-500" : percent >= 50 ? "bg-amber-500" : "bg-rose-500"}`} style={{ width: `${percent}%` }} />
              </div>
              {!done && outstanding > 0 ? <span className="text-[10px] font-bold text-rose-600">Sisa {money(outstanding)}</span> : null}
            </div>
          );
        },
      },
      { key: "occurred_at", label: "Tanggal", valueOf: (row) => (row.occurred_at ? new Date(row.occurred_at).toLocaleDateString("id-ID") : ""), render: (row) => (row.occurred_at ? new Date(row.occurred_at).toLocaleDateString("id-ID") : "-") },
      {
        key: "proof_images",
        label: "Bukti",
        width: 150,
        minWidth: 120,
        filterable: false,
        valueOf: (row) => (Array.isArray(row.proof_images) ? row.proof_images.length : 0),
        render: (row) => <ProofImageThumbs row={row} />,
      },
      // Sisa kolom database transaksi (kategori, deskripsi, audit, relasi).
      ...buildDatabaseColumns(rows, {
        omit: ["id", "order_id", "user_id", "type", "reference_number", "title", "order_number", "counterparty_name", "counterparty_email", "amount", "paid_amount", "outstanding_amount", "status", "occurred_at", "order", "counterparty", "proof_images", "proof_image_count"],
        labels: {
          category: "Kategori",
          description: "Deskripsi",
          due_date: "Jatuh Tempo",
          settled_at: "Lunas Pada",
          is_active: "Aktif",
          metadata: "Metadata",
          created_by_user: "Dibuat Oleh",
          updated_by_user: "Diubah Oleh",
          created_at: "Dibuat",
          updated_at: "Diubah",
          deleted_at: "Dihapus",
        },
      }),
    ];

    return [typeColumn, ...list];
  }, [allowedTypes, isDebtMode, rows]);

  const tableColumns = useMemo(() => {
    const bayarColumn = {
      key: "bayar",
      label: "Bayar",
      defaultVisible: true,
      filterable: false,
      render: (row) => {
        if (!isDebtTransaction(row.type)) return null;
        const canPay = canRecordPayment(row);
        return (
          <button
            type="button"
            disabled={!canPay}
            onClick={(event) => { event.stopPropagation(); openPaymentRef.current?.(row); }}
            className="inline-flex h-8 items-center gap-1.5 px-3 text-xs font-extrabold text-emerald-700 transition-colors hover:text-emerald-800 disabled:cursor-not-allowed disabled:text-slate-300"
            title={canPay ? "Catat pembayaran/cicilan" : "Transaksi sudah lunas"}
          >
            <span className="material-symbols-outlined text-[16px]">payments</span>
            Bayar
          </button>
        );
      },
    };
    return [...columns, bayarColumn];
  }, [columns]);

  const columnVisibility = useColumnVisibility(tableColumns, `advanced.finance.${mode}-v2`);
  const cardView = {
    ...financeCard,
    fields: isDebtMode
      ? [{ label: "Yang Bersangkutan", render: (row) => row.counterparty_name || "-" }, ...financeCard.fields]
      : financeCard.fields,
    footer: (row) => {
      const payColumn = tableColumns.find((column) => column.key === "bayar");
      if (isDebtTransaction(row.type) && payColumn?.render) return payColumn.render(row);
      return <span className="text-[11px] font-bold text-slate-500">Klik untuk edit</span>;
    },
  };

  async function remove() {
    if (!deleteTarget) return;
    const loading = showLoading("Menghapus...", "Data keuangan sedang dihapus");
    try {
      await deleteMutation.mutateAsync(deleteTarget.id);
      closeLoading();
      showSuccess("Berhasil", "Data keuangan berhasil dihapus.");
      editor.markListDirty();
      setDeleteTarget(null);
      listQuery.refetch();
    } catch (error) {
      closeLoading();
      showError("Gagal", advancedError(error));
    }
  }

  const title = isDebtMode ? "Hutang-Piutang" : "Keuangan";

  return (
    <>
      {editor.isListActive ? (
        <ModuleFrame
          title={title}
          subtitle="Kelola pemasukan, pengeluaran, surat hutang, dan surat piutang beserta bukti transparansinya."
          query={query}
          onQueryChange={setQuery}
          onRefresh={() => { listQuery.refetch(); chartQuery.refetch(); }}
          refreshing={listQuery.isFetching}
          totalCount={total.totalCount}
          totalLabel={total.totalLabel}
          totalTitle={total.totalTitle}
          onCreate={editor.create}
          createLabel="Tambah Data Keuangan"
          placeholder={isDebtMode ? "Cari hutang/piutang, referensi, atau pesanan" : "Cari transaksi, referensi, atau pesanan"}
          selectionEnabled={selection.enabled}
          selectedCount={selection.selectedCount}
          onToggleSelection={selection.toggleEnabled}
          bulkActions={[]}
          columns={tableColumns}
          visibleColumns={columnVisibility.visibleKeys}
          onToggleColumn={columnVisibility.toggleColumn}
          onMoveColumn={columnVisibility.moveColumn}
          onShowAllColumns={columnVisibility.showAll}
          onResetColumns={columnVisibility.reset}
          onApplyDefaultColumns={columnVisibility.applyAsDefault}
          extraActions={(
            <ExcelActionButtons
              module="finance"
              label="Keuangan"
              selection={selection}
              rows={rows}
              onRefresh={() => listQuery.refetch()}
              onCompleted={() => {}}
              getRowId={(row) => row.id}
              allowImport={true}
              allowExport={true}
              allowDelete={true}
            />
          )}
          viewMode={viewMode}
          onChangeViewMode={setViewMode}
          viewModeOptions={viewModeOptions}
        >
          {viewMode === "chart" ? (
            <FinanceChartPanel data={chartQuery.data} isLoading={chartQuery.isLoading} />
          ) : (
            <DataGrid
              viewMode={viewMode}
              chart={null}
              card={cardView}
              onFilterStateChange={total.onFilterStateChange}
              columns={tableColumns}
              rows={rows}
              storageKey={`advanced.finance.${mode}-v2`}
              emptyText={listQuery.isLoading ? "" : isDebtMode ? "Belum ada data hutang atau piutang." : "Belum ada data keuangan."}
              selectionEnabled={selection.enabled}
              selectedIds={selection.selectedIds}
              allSelected={selection.allSelected}
              onToggleRow={selection.toggleRow}
              onToggleAll={selection.toggleAll}
              onRowClick={editor.edit}
              hasNextPage={listQuery.hasNextPage}
              isFetchingNextPage={listQuery.isFetchingNextPage}
              onLoadMore={() => listQuery.fetchNextPage()}
            />
          )}
        </ModuleFrame>
      ) : null}

      <FinanceEditor
        open={editor.open}
        entity={editor.entity}
        presetType={presetTypeRef.current}
        initialSection={pendingSection}
        allowedTypes={allowedTypes}
        onClose={editor.close}
        onDelete={(row) => { setDeleteTarget(row); editor.close(); }}
        onSaved={() => {
          editor.markListDirty();
          editor.completeSave();
          listQuery.refetch();
        }}
        onPaymentRecorded={() => {
          editor.markListDirty();
          listQuery.refetch();
          chartQuery.refetch();
        }}
      />

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title={`Hapus ${deleteTarget ? typeLabel(deleteTarget.type) : "Data Keuangan"}`}
        message={deleteTarget ? `${deleteTarget.reference_number || deleteTarget.title} akan dihapus.` : "Data akan dihapus."}
        pending={deleteMutation.isPending}
        onClose={() => setDeleteTarget(null)}
        onConfirm={remove}
      />
    </>
  );
}
