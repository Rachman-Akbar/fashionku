import { useCallback, useEffect, useMemo, useState } from "react";
import { CategoryPlottingBoard } from "@/features/admin/category/components/CategoryPlottingBoard";
import { updateCategory, useCategories } from "@/features/admin/category/services/categoryService";
import { usePanelTabs } from "@/shared/layout/tabs";
import { AsyncState } from "@/shared/components/feedback/AsyncState";
import { confirmDiscardChanges, toastError, toastSuccess } from "@/shared/utils/userFeedback";
import { cn } from "@/shared/utils/utils";

function parentIdOf(row) {
  return row?.parentId === null || row?.parentId === undefined || row?.parentId === "" ? null : String(row.parentId);
}

/**
 * Isi tab "Plotting Kategori".
 *
 * Tarik satu baris bisa mengubah urutan (vertikal) sekaligus level
 * (horizontal). Semua perubahan ditahan di sisi klien dan baru dikirim saat
 * tombol Simpan ditekan, sehingga Batal benar-benar membuang perubahannya.
 */
export function CategoryPlottingView({ tab }) {
  const tabs = usePanelTabs();
  const categoriesQuery = useCategories({ per_page: 100 });
  const sourceRows = useMemo(() => categoriesQuery.data || [], [categoriesQuery.data]);

  // null = draft belum dibuat (data server masih dimuat). Setelah terisi,
  // draft tidak ditimpa refetch supaya pekerjaan pengguna tidak hilang.
  const [draftRows, setDraftRows] = useState(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (draftRows === null && categoriesQuery.data) setDraftRows(categoriesQuery.data);
  }, [categoriesQuery.data, draftRows]);

  const workingRows = useMemo(() => draftRows ?? [], [draftRows]);
  const sourceById = useMemo(() => new Map(sourceRows.map((row) => [String(row.id), row])), [sourceRows]);

  const changedRows = useMemo(
    () =>
      workingRows.filter((row) => {
        const source = sourceById.get(String(row.id));
        if (!source) return false;
        return parentIdOf(row) !== parentIdOf(source) || Number(row.sortOrder ?? 0) !== Number(source.sortOrder ?? 0);
      }),
    [workingRows, sourceById],
  );

  const dirty = changedRows.length > 0;

  // Tandai tab kotor supaya menutup tab lewat [x] juga meminta konfirmasi.
  useEffect(() => {
    if (!tab?.id) return;
    tabs?.setTabDirty?.(tab.id, dirty);
  }, [dirty, tab?.id, tabs]);

  // Terapkan rencana drop ke draft lokal saja (belum ke server).
  const applyPlan = useCallback((plan) => {
    if (!plan?.ok || !plan.updates?.length) return;
    const updates = new Map(plan.updates.map((item) => [String(item.id), item]));

    setDraftRows((current) =>
      (current ?? []).map((row) => {
        const update = updates.get(String(row.id));
        if (!update) return row;
        return {
          ...row,
          parentId: update.parentId === null || update.parentId === undefined ? null : update.parentId,
          sortOrder: Number(update.sortOrder) || 0,
        };
      }),
    );
  }, []);

  const closeTab = useCallback(() => {
    if (tab?.id) tabs?.closeTab?.(tab.id, { force: true });
  }, [tab?.id, tabs]);

  const cancel = useCallback(async () => {
    if (!dirty) {
      closeTab();
      return;
    }

    const confirmed = await confirmDiscardChanges("plotting kategori");
    if (!confirmed.isConfirmed) return;
    closeTab();
  }, [closeTab, dirty]);

  const save = useCallback(async () => {
    if (!dirty || saving) return;
    setSaving(true);
    let saved = 0;

    try {
      for (const row of changedRows) {
        await updateCategory(row.id, {
          parent_id: row.parentId === null || row.parentId === undefined || row.parentId === "" ? null : Number(row.parentId),
          sort_order: Number(row.sortOrder) || 0,
        });
        saved += 1;
      }

      toastSuccess("Plotting kategori", `${saved} baris tersimpan.`);
      tabs?.setTabDirty?.(tab.id, false);
      tabs?.markListDirty?.(tab.parentId);
      await categoriesQuery.refetch();
      closeTab();
    } catch (error) {
      const message = error?.response?.data?.message || "Perubahan struktur kategori gagal disimpan.";
      toastError("Plotting kategori", saved ? `${message} ${saved} perubahan sebelumnya sudah tersimpan.` : message);
    } finally {
      setSaving(false);
    }
  }, [categoriesQuery, changedRows, closeTab, dirty, saving, tab?.id, tab?.parentId, tabs]);

  return (
    <div className="w-full min-w-0">
      <div className="flex flex-wrap items-center gap-3 rounded-[10px] border border-slate-200 bg-slate-50 px-4 py-3">
        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-[10px] bg-white text-emerald-600 ring-1 ring-inset ring-slate-200">
          <span className="material-symbols-outlined text-[19px] leading-none">account_tree</span>
        </span>

        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-extrabold text-slate-950">Plotting Kategori</p>
          <p className="truncate text-[11px] font-semibold text-slate-500">
            Tarik baris untuk mengubah urutan; geser ke kanan/kiri untuk memindahkan level.
          </p>
        </div>

        <span
          className={cn(
            "rounded-full px-2 py-1 text-[10px] font-extrabold uppercase tracking-wide ring-1 ring-inset",
            dirty ? "bg-amber-50 text-amber-700 ring-amber-100" : "bg-white text-slate-500 ring-slate-200",
          )}
        >
          {dirty ? `${changedRows.length} perubahan` : "Belum ada perubahan"}
        </span>

        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={cancel}
            disabled={saving}
            className="inline-flex h-9 items-center justify-center gap-1.5 rounded-[10px] bg-white px-3 text-xs font-extrabold text-slate-700 ring-1 ring-inset ring-slate-200 hover:bg-slate-100 disabled:opacity-60"
          >
            <span className="material-symbols-outlined text-[18px] leading-none">close</span>
            Batal
          </button>
          <button
            type="button"
            onClick={save}
            disabled={!dirty || saving}
            className="inline-flex h-9 items-center justify-center gap-1.5 rounded-[10px] bg-emerald-600 px-3.5 text-xs font-extrabold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
          >
            <span className={cn("material-symbols-outlined text-[18px] leading-none", saving && "animate-spin")}>
              {saving ? "progress_activity" : "save"}
            </span>
            {saving ? "Menyimpan" : "Simpan"}
          </button>
        </div>
      </div>

      <div className="mt-3">
        <AsyncState
          loading={categoriesQuery.isLoading && !workingRows.length}
          error={categoriesQuery.error ? categoriesQuery.error?.message || "Gagal memuat kategori." : ""}
          empty={!categoriesQuery.isLoading && !categoriesQuery.error && !workingRows.length}
          emptyText="Kategori belum tersedia."
        />

        {workingRows.length ? <CategoryPlottingBoard rows={workingRows} saving={saving} onApply={applyPlan} /> : null}
      </div>
    </div>
  );
}

export default CategoryPlottingView;
