import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
  MAX_CATEGORY_LEVEL,
  buildCategoryIndex,
  computeLevelMap,
  planCategoryIndent,
  planCategoryMove,
  planCategoryOutdent,
  planCategoryReorder,
} from "../utils/categoryPlotting";
import { toastError } from "@/shared/utils/userFeedback";
import { cn } from "@/shared/utils/utils";

const LEVEL_STYLE = {
  1: "bg-emerald-50 text-emerald-700 ring-emerald-100",
  2: "bg-sky-50 text-sky-700 ring-sky-100",
  3: "bg-violet-50 text-violet-700 ring-violet-100",
};

function LevelChip({ level }) {
  return (
    <span
      className={cn(
        "inline-flex shrink-0 items-center rounded px-1.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wide ring-1 ring-inset",
        LEVEL_STYLE[level] || "bg-slate-100 text-slate-600 ring-slate-200",
      )}
      title={`Level ${level}`}
    >
      L{level}
    </span>
  );
}

function RowAction({ icon, title, onClick, disabled, tone = "default" }) {
  return (
    <button
      type="button"
      title={title}
      aria-label={title}
      onClick={onClick}
      disabled={disabled}
      className={cn(
        "flex h-7 w-7 items-center justify-center rounded-[6px] text-slate-500 ring-1 ring-inset ring-slate-200 transition-colors",
        tone === "open" ? "hover:bg-emerald-50 hover:text-emerald-700 hover:ring-emerald-200" : "hover:bg-slate-100 hover:text-slate-900",
        disabled && "cursor-not-allowed opacity-35 hover:bg-transparent hover:text-slate-500",
      )}
    >
      <span className="material-symbols-outlined text-[16px] leading-none">{icon}</span>
    </button>
  );
}

/**
 * Papan plotting kategori: susun hierarki (induk, level, urutan) dengan
 * drag & drop. Setiap perubahan direncanakan dulu oleh `planCategoryMove`
 * sehingga batas level 3, siklus, dan urutan tetap valid sebelum disimpan.
 *
 * Tarik baris mana pun di dalam baris data (tidak hanya di ikon kiri) lalu
 * lepas pada:
 *  - tepi atas baris  → jadi sejajar, tepat di atas baris tujuan
 *  - tepi bawah baris → jadi sejajar, tepat di bawah baris tujuan
 *  - tengah baris     → jadi subkategori (naik satu level)
 *
 * Setiap kategori yang punya anak bisa dibuka/ditutup seperti dropdown pada
 * tampilan list.
 */
export function CategoryPlottingBoard({ rows = [], saving = false, onApply, onEdit }) {
  const [dragId, setDragId] = useState(null);
  const [dropTarget, setDropTarget] = useState(null);
  const [expandedIds, setExpandedIds] = useState(() => new Set());
  const dragRef = useRef(null);

  const { byId } = useMemo(() => buildCategoryIndex(rows), [rows]);
  const levels = useMemo(() => computeLevelMap(rows), [rows]);

  const childrenByParent = useMemo(() => {
    const map = new Map();
    for (const row of rows) {
      const parentId = row.parentId === null || row.parentId === undefined || row.parentId === "" ? null : String(row.parentId);
      if (!map.has(parentId)) map.set(parentId, []);
      map.get(parentId).push(row);
    }
    for (const [key, children] of map) {
      map.set(key, [...children].sort((a, b) => (a.sortOrder ?? 0) - (b.sortOrder ?? 0) || String(a.name || "").localeCompare(String(b.name || ""), "id")));
    }
    return map;
  }, [rows]);

  // Auto-expand semua induk pada render awal.
  useEffect(() => {
    const unseen = [...childrenByParent.keys()].filter((id) => id !== null && !expandedIds.has(id));
    if (unseen.length) {
      setExpandedIds((current) => new Set([...current, ...unseen]));
    }
  }, [childrenByParent, expandedIds]);

  const resetDrag = useCallback(() => {
    dragRef.current = null;
    setDragId(null);
    setDropTarget(null);
  }, []);

  const applyPlan = useCallback(
    (plan) => {
      if (!plan.ok) {
        toastError("Plotting kategori", plan.reason);
        return;
      }
      if (!plan.updates.length) {
        toastError("Plotting kategori", "Posisi tidak berubah.");
        return;
      }
      onApply?.(plan);
    },
    [onApply],
  );

  const positionFor = (event, element) => {
    const rect = element.getBoundingClientRect();
    const ratio = (event.clientY - rect.top) / Math.max(rect.height, 1);
    if (ratio < 0.3) return "before";
    if (ratio > 0.7) return "after";
    return "inside";
  };

  const handleDragStart = (event, id) => {
    if (saving) {
      event.preventDefault();
      return;
    }
    dragRef.current = String(id);
    setDragId(String(id));
    event.dataTransfer.effectAllowed = "move";
    try {
      event.dataTransfer.setData("text/plain", String(id));
    } catch {
      // Safari/privasi ketat bisa menolak setData; drag tetap berjalan.
    }
  };

  const handleDragOver = (event, id) => {
    if (!dragRef.current || saving || String(id) === dragRef.current) return;
    event.preventDefault();
    event.stopPropagation();
    event.dataTransfer.dropEffect = "move";
    const position = positionFor(event, event.currentTarget);
    const plan = planCategoryMove(rows, { dragId: dragRef.current, targetId: id, position });
    setDropTarget((current) =>
      current && current.id === String(id) && current.position === position
        ? current
        : { id: String(id), position, valid: plan.ok, reason: plan.reason },
    );
  };

  const handleDragLeave = (event, id) => {
    if (event.currentTarget.contains(event.relatedTarget)) return;
    setDropTarget((current) => (current && current.id === String(id) ? null : current));
  };

  const handleDrop = (event, id) => {
    event.preventDefault();
    event.stopPropagation();
    const dragged = dragRef.current;
    if (!dragged) return;
    const position = positionFor(event, event.currentTarget);
    const plan = planCategoryMove(rows, { dragId: dragged, targetId: id, position });
    resetDrag();
    applyPlan(plan);
  };

  const toggleExpanded = (id) => {
    const key = String(id);
    setExpandedIds((current) => {
      const next = new Set(current);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  const treeRows = useMemo(() => {
    const flattened = [];
    const walk = (list, depth) => {
      for (const row of list) {
        const id = String(row.id);
        const children = childrenByParent.get(id) || [];
        const expanded = expandedIds.has(id);
        flattened.push({ category: row, depth, hasChildren: children.length > 0, expanded, childrenCount: children.length, level: levels.get(id) || depth + 1 });
        if (children.length && expanded) walk(children, depth + 1);
      }
    };
    const roots = childrenByParent.get(null) || [];
    walk(roots, 0);
    return flattened;
  }, [childrenByParent, expandedIds, levels]);

  if (!treeRows.length) {
    return (
      <div className="border border-slate-200 bg-white p-8 text-center text-sm font-semibold text-slate-500">
        Belum ada kategori yang bisa diplot.
      </div>
    );
  }

  return (
    <div className="border border-slate-200 bg-white">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-slate-200 bg-slate-50 px-3 py-2">
        <span className="flex items-center gap-1 text-[11px] font-extrabold uppercase tracking-wide text-slate-600">
          <span className="material-symbols-outlined text-[16px] leading-none text-emerald-600">account_tree</span>
          Plotting kategori
        </span>
        <p className="text-[11px] font-semibold text-slate-500">
          Tarik baris data ke{" "}
          <span className="font-extrabold text-slate-700">tepi atas/bawah</span> untuk mengubah urutan, atau ke{" "}
          <span className="font-extrabold text-slate-700">tengah baris</span> untuk menjadikannya subkategori (maksimal level{" "}
          {MAX_CATEGORY_LEVEL}).
        </p>
        {saving ? (
          <span className="ml-auto flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-emerald-700 ring-1 ring-inset ring-emerald-100">
            <span className="material-symbols-outlined animate-spin text-[13px] leading-none">progress_activity</span>
            Menyimpan
          </span>
        ) : null}
      </div>

      <div className="overflow-x-auto border-b border-slate-100">
        <table className="table-fixed border-collapse text-left text-sm min-w-full" style={{ width: 900 }}>
          <thead className="sticky top-0 z-10 bg-slate-50">
            <tr className="bg-slate-50">
              <th className="w-12 bg-slate-50 px-2 py-3 text-center shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col" />
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                Nama
              </th>
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                Induk
              </th>
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0] text-center" scope="col">
                Level
              </th>
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0] text-center" scope="col">
                Urutan
              </th>
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0] text-center" scope="col">
                Status
              </th>
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0] text-center" scope="col">
                Aksi
              </th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {treeRows.map(({ category, depth, hasChildren, expanded, childrenCount, level }) => {
              const id = String(category.id);
              const isDragging = dragId === id;
              const target = dropTarget && dropTarget.id === id ? dropTarget : null;
              const dropBefore = target && target.position === "before";
              const dropAfter = target && target.position === "after";
              const dropInside = target && target.position === "inside";

              const parentRow = category.parentId ? byId.get(String(category.parentId)) : null;
              const parentName = parentRow?.name || (category.parentId ? "Tidak diketahui" : "-");

              return (
                <tr
                  key={id}
                  draggable={!saving}
                  onDragStart={(event) => handleDragStart(event, id)}
                  onDragOver={(event) => handleDragOver(event, id)}
                  onDragLeave={(event) => handleDragLeave(event, id)}
                  onDrop={(event) => handleDrop(event, id)}
                  className={cn(
                    "group cursor-pointer border-b border-slate-100 transition-colors",
                    depth === 0 ? "bg-white" : "bg-slate-50/40",
                    isDragging && "opacity-40",
                    target && !target.valid && "bg-rose-50/70",
                  )}
                >
                  <td className="px-2 py-3 text-center" onClick={(event) => event.stopPropagation()}>
                    {dropBefore ? (
                      <span className={cn("absolute inset-x-0 top-0 h-[3px]", target.valid ? "bg-emerald-500" : "bg-rose-400")} />
                    ) : null}
                    {dropAfter ? (
                      <span className={cn("absolute inset-x-0 bottom-0 h-[3px]", target.valid ? "bg-emerald-500" : "bg-rose-400")} />
                    ) : null}
                    {hasChildren ? (
                      <button
                        type="button"
                        onClick={(event) => {
                          event.stopPropagation();
                          toggleExpanded(id);
                        }}
                        aria-expanded={expanded}
                        title={expanded ? "Tutup subkategori" : `Buka ${childrenCount} subkategori`}
                        className="mx-auto flex h-7 w-7 items-center justify-center text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900"
                      >
                        <span className={`material-symbols-outlined text-[20px] leading-none transition-transform duration-200 ${expanded ? "rotate-180" : ""}`}>expand_more</span>
                      </button>
                    ) : (
                      <div className="mx-auto flex h-7 w-7 items-center justify-center text-slate-300" />
                    )}
                  </td>

                  <td className="px-4 py-3 text-slate-700" onClick={(event) => event.stopPropagation()}>
                    <div className="flex min-w-0 items-center gap-1.5" style={{ paddingLeft: depth * 20 }}>
                      {depth > 0 ? <span className="material-symbols-outlined shrink-0 text-[14px] leading-none text-slate-300" aria-hidden="true">subdirectory_arrow_right</span> : null}
                      <span className={`truncate ${depth === 0 ? "font-extrabold text-slate-900" : "font-semibold text-slate-700"}`}>{category.name}</span>
                      {depth > 0 ? (
                        <span className="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">
                          {depth === 1 ? "Subinduk" : "Anak"}
                        </span>
                      ) : null}
                      {childrenCount ? (
                        <span className="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">
                          {childrenCount} sub
                        </span>
                      ) : null}
                      {category.isActive === false ? (
                        <span className="shrink-0 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-inset ring-amber-100">
                          Nonaktif
                        </span>
                      ) : null}
                      {dropInside ? (
                        <span className={cn("shrink-0 text-[10px] font-extrabold uppercase tracking-wide", target.valid ? "text-emerald-600" : "text-rose-500")}>
                          {target.valid ? `Jadikan L${level + 1}` : "Tidak bisa"}
                        </span>
                      ) : null}
                    </div>
                  </td>

                  <td className="px-4 py-3 text-slate-700 truncate" onClick={(event) => event.stopPropagation()}>
                    {parentName}
                  </td>

                  <td className="px-4 py-3 text-center" onClick={(event) => event.stopPropagation()}>
                    <LevelChip level={level} />
                  </td>

                  <td className="px-4 py-3 text-center text-slate-700 font-semibold" onClick={(event) => event.stopPropagation()}>
                    {category.sortOrder ?? 0}
                  </td>

                  <td className="px-4 py-3 text-center" onClick={(event) => event.stopPropagation()}>
                    <span className={cn("inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-extrabold", category.isActive === false ? "bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-100" : "bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-100")}>
                      {category.isActive === false ? "Nonaktif" : "Aktif"}
                    </span>
                  </td>

                  <td className="px-4 py-3 text-center" onClick={(event) => event.stopPropagation()}>
                    <div className="flex items-center justify-center gap-1">
                      <RowAction icon="arrow_upward" title="Naikkan urutan" disabled={saving} onClick={() => applyPlan(planCategoryReorder(rows, id, "up"))} />
                      <RowAction icon="arrow_downward" title="Turunkan urutan" disabled={saving} onClick={() => applyPlan(planCategoryReorder(rows, id, "down"))} />
                      <RowAction icon="format_indent_increase" title="Turunkan level (jadikan anak dari kategori di atasnya)" disabled={saving} onClick={() => applyPlan(planCategoryIndent(rows, id))} />
                      <RowAction icon="format_indent_decrease" title="Naikkan level (sejajar dengan induknya)" disabled={saving} onClick={() => applyPlan(planCategoryOutdent(rows, id))} />
                      <RowAction icon="open_in_new" title="Buka detail kategori" tone="open" disabled={saving || !onEdit} onClick={() => onEdit?.(category)} />
                    </div>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>

      {dropTarget && !dropTarget.valid ? (
        <p className="border-t border-rose-100 bg-rose-50 px-3 py-1.5 text-[11px] font-semibold text-rose-700">{dropTarget.reason}</p>
      ) : null}
    </div>
  );
}

export default CategoryPlottingBoard;
