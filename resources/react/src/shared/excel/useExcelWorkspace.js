import { useMemo } from "react";
import { usePanelTabs } from "@/shared/layout/tabs";
import { exportExcel } from "./excelService";
import { toastErrorLocal } from "@/shared/utils/userFeedback";

// ID baris bisa berupa UUID (mis. pengguna) atau angka. Jangan diubah ke
// Number: Number(uuid) = NaN lalu dibuang filter, sehingga "export terpilih"
// berakhir tanpa id dan mengekspor semua data.
function rowIds(list, getRowId) {
  return list
    .map((row) => {
      const value = getRowId ? getRowId(row) : row?.id;
      return value === null || value === undefined ? "" : String(value).trim();
    })
    .filter(Boolean);
}

export function useExcelWorkspace({ module, label, selectedRows = [], onCompleted, allowImport = true, allowExport = true, getRowId, rows = [] }) {
  const tabs = usePanelTabs();
  const selectedIds = useMemo(
    () => rowIds(selectedRows, getRowId),
    [selectedRows, getRowId]
  );
  const allIds = useMemo(
    () => rowIds(rows, getRowId),
    [rows, getRowId]
  );
  const openImport = () => {
    const id = globalThis.crypto?.randomUUID?.() || `${Date.now()}-${Math.random().toString(16).slice(2)}`;
    tabs?.openOperationTab("excel-import", {
      id,
      label: `Import ${label}`,
      payload: { module, label, stage: "setup" },
    });
  };

  const openExport = async () => {
    const targetIds = selectedIds.length > 0 ? selectedIds : [];
    try {
      await exportExcel(module, targetIds);
    } catch (error) {
      toastErrorLocal(label, error?.message || "Export gagal.");
    }
  };

  return {
    selectedIds,
    openImport,
    openExport,
    close: () => tabs?.closeActiveTab(),
    complete() {
      tabs?.markListDirty();
      onCompleted?.();
    },
    actions: [
      ...(allowImport ? [{ key: `${module}-import`, label: `Import ${label}`, icon: "upload_file", requiresSelection: false, onClick: openImport }] : []),
      ...(allowExport ? [{ key: `${module}-export`, label: selectedIds.length ? `Export ${selectedIds.length} ${label}` : `Export ${label}`, icon: "download", requiresSelection: false, onClick: openExport }] : []),
    ],
  };
}