import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
  MAX_CATEGORY_LEVEL,
  buildCategoryIndex,
  computeLevelMap,
  normalizeParentId,
  planCategoryFreeDrop,
  planCategoryIndent,
  planCategoryOutdent,
  planCategoryReorder,
  sortCategorySiblings,
} from "../utils/categoryPlotting";
import { toastError } from "@/shared/utils/userFeedback";
import { cn } from "@/shared/utils/utils";

const LEVEL_STYLE = {
  1: "bg-emerald-50 text-emerald-700 ring-emerald-100",
  2: "bg-sky-50 text-sky-700 ring-sky-100",
  3: "bg-violet-50 text-violet-700 ring-violet-100",
};

const INDENT = 22;
const AUTO_EXPAND_DELAY = 500;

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

function RowAction({ icon, title, onClick, disabled }) {
  return (
    <button
      type="button"
      title={title}
      aria-label={title}
      onClick={onClick}
      disabled={disabled}
      className={cn(
        "flex h-7 w-7 items-center justify-center rounded-[6px] text-slate-500 ring-1 ring-inset ring-slate-200 transition-colors hover:bg-slate-100 hover:text-slate-900",
        disabled && "cursor-not-allowed opacity-35 hover:bg-transparent hover:text-slate-500",
      )}
    >
      <span className="material-symbols-outlined text-[16px] leading-none">{icon}</span>
    </button>
  );
}

/**
 * Papan plotting kategori dengan drag & drop bebas seperti memindahkan folder
 * di file manager:
 *  - sumbu Y menentukan posisi/urutan (garis drop),
 *  - sumbu X menentukan kedalaman (level) saat dilepas.
 * Satu tarikan bisa mengubah urutan dan level sekaligus; kedalaman otomatis
 * dirapikan bila melewati batas level. Ikon kecil tetap ada sebagai alternatif.
 */
export function CategoryPlottingBoard({ rows = [], saving = false, onApply, onEdit }) {
  const [dragId, setDragId] = useState(null);
  const [drop, setDrop] = useState(null);
  const [expandedIds, setExpandedIds] = useState(() => new Set());
  const dragRef = useRef(null);
  const dragOriginRef = useRef(null);
  const bodyRef = useRef(null);
  const rowRefs = useRef(new Map());
  const autoExpandTimer = useRef(null);

  const { byId, childrenByParent } = useMemo(() => buildCategoryIndex(rows), [rows]);
  const levels = useMemo(() => computeLevelMap(rows), [rows]);

  const childrenMap = useMemo(() => {
    const map = new Map();
    for (const row of rows) {
      const parentId = normalizeParentId(row.parentId);
      const key = parentId && byId.has(parentId) ? parentId : null;
      if (!map.has(key)) map.set(key, []);
      map.get(key).push(row);
    }
    for (const [key, children] of map) map.set(key, sortCategorySiblings(children));
    return map;
  }, [rows, byId]);

  // Auto-expand semua induk pada render awal.
  useEffect(() => {
    const unseen = [...childrenMap.keys()].filter((id) => id !== null && !expandedIds.has(id));
    if (unseen.length) {
      setExpandedIds((current) => new Set([...current, ...unseen]));
    }
  }, [childrenMap, expandedIds]);

  const clearAutoExpandTimer = useCallback(() => {
    if (autoExpandTimer.current) {
      clearTimeout(autoExpandTimer.current);
      autoExpandTimer.current = null;
    }
  }, []);

  useEffect(() => () => clearAutoExpandTimer(), [clearAutoExpandTimer]);

  const resetDrag = useCallback(() => {
    clearAutoExpandTimer();
    dragRef.current = null;
    dragOriginRef.current = null;
    setDragId(null);
    setDrop(null);
  }, [clearAutoExpandTimer]);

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

  // Kategori yang ditarik beserta seluruh turunannya tidak ikut menjadi
  // acuan posisi drop selama drag berlangsung.
  const movingSet = useMemo(() => {
    const set = new Set();
    if (!dragId) return set;
    const stack = [String(dragId)];
    while (stack.length) {
      const current = stack.pop();
      if (set.has(current)) continue;
      set.add(current);
      stack.push(...(childrenByParent.get(current) || []).map((row) => String(row.id)));
    }
    return set;
  }, [dragId, childrenByParent]);

  const treeRows = useMemo(() => {
    const flattened = [];
    const walk = (list, depth) => {
      for (const row of list) {
        const id = String(row.id);
        const children = childrenMap.get(id) || [];
        const expanded = expandedIds.has(id);
        flattened.push({
          category: row,
          depth,
          hasChildren: children.length > 0,
          expanded,
          childrenCount: children.length,
          level: levels.get(id) || depth + 1,
        });
        if (children.length && expanded) walk(children, depth + 1);
      }
    };
    walk(childrenMap.get(null) || [], 0);
    return flattened;
  }, [childrenMap, expandedIds, levels]);

  const scheduleAutoExpand = (parentId) => {
    clearAutoExpandTimer();
    if (!parentId || expandedIds.has(parentId)) return;
    if (!(childrenMap.get(parentId) || []).length) return;

    const key = String(parentId);
    autoExpandTimer.current = setTimeout(() => {
      setExpandedIds((current) => new Set([...current, key]));
    }, AUTO_EXPAND_DELAY);
  };

  const visibleRows = useMemo(
    () => treeRows.filter((item) => !movingSet.has(String(item.category.id))),
    [treeRows, movingSet],
  );

  const computeDrop = (event) => {
    const visible = visibleRows;
    const container = bodyRef.current;
    if (!container) return null;

    let insertAt = visible.length;

    for (let index = 0; index < visible.length; index += 1) {
      const element = rowRefs.current.get(String(visible[index].category.id));
      if (!element) continue;
      const rect = element.getBoundingClientRect();
      if (event.clientY < rect.top + rect.height / 2) {
        insertAt = index;
        break;
      }
    }

    // Sumbu horizontal = level. Diukur dari titik awal drag, jadi menyeret
    // satu indent ke kanan menambah satu level, ke kiri mengurangi satu level
    // (seperti memindahkan folder di file manager).
    const origin = dragOriginRef.current;
    const rawDepth = origin
      ? origin.depth + Math.round((event.clientX - origin.x) / INDENT)
      : 0;
    const afterId = insertAt === 0 ? null : visible[insertAt - 1].category.id;
    const plan = planCategoryFreeDrop(rows, { dragId: dragRef.current, afterId, depth: rawDepth });

    return {
      insertAt,
      afterId,
      depth: plan.depth ?? Math.max(0, rawDepth),
      level: plan.level ?? Math.max(0, rawDepth) + 1,
      valid: plan.ok,
      reason: plan.reason,
      plan,
    };
  };

  const handleDragOverBody = (event) => {
    if (!dragRef.current || saving) return;
    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = "move";

    const next = computeDrop(event);
    if (!next) return;

    setDrop((current) =>
      current && current.insertAt === next.insertAt && current.depth === next.depth
        ? current
        : next,
    );

    // Buka induk yang jadi tujuan (kalau tertutup) agar level lebih dalam
    // bisa dituju tanpa klik panah.
    scheduleAutoExpand(next.plan?.parentId ? String(next.plan.parentId) : null);
  };

  const handleDrop = (event) => {
    event.preventDefault();
    if (!dragRef.current) return;
    const next = computeDrop(event);
    resetDrag();
    if (next?.plan) applyPlan(next.plan);
  };

  const handleDragLeave = (event) => {
    if (bodyRef.current?.contains(event.relatedTarget)) return;
    clearAutoExpandTimer();
    setDrop(null);
  };

  const startDrag = (event, id) => {
    if (saving) {
      event.preventDefault();
      return;
    }
    dragRef.current = String(id);
    dragOriginRef.current = { x: event.clientX, depth: Math.max(0, (levels.get(String(id)) || 1) - 1) };
    setDragId(String(id));
    event.dataTransfer.effectAllowed = "move";
    try {
      event.dataTransfer.setData("text/plain", String(id));
    } catch {
      // Safari/privasi ketat bisa menolak setData; drag tetap berjalan.
    }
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

  if (!treeRows.length) {
    return (
      <div className="border border-slate-200 bg-white p-8 text-center text-sm font-semibold text-slate-500">
        Belum ada kategori yang bisa diplot.
      </div>
    );
  }

  const columns = { name: "Nama", parent: "Induk", level: "Level", order: "Urutan", status: "Status" };

  return (
    <div className="border border-slate-200 bg-white" aria-label="Plotting kategori" role="region">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-slate-200 bg-slate-50 px-3 py-2">
        <span className="flex items-center gap-1 text-[11px] font-extrabold uppercase tracking-wide text-slate-600">
          <span className="material-symbols-outlined text-[16px] leading-none text-emerald-600">drag_indicator</span>
          Cara memindahkan
        </span>
        <p className="text-[11px] font-semibold text-slate-500">
          Tarik baris ke <span className="font-extrabold text-slate-700">atas/bawah</span> untuk mengubah urutan. Geser{" "}
          <span className="font-extrabold text-slate-700">satu langkah ke kanan</span> untuk menurunkan satu level,{" "}
          <span className="font-extrabold text-slate-700">ke kiri</span> untuk menaikkan level. Satu tarikan menyimpan urutan dan level sekaligus
          (maksimal level {MAX_CATEGORY_LEVEL}).
        </p>
        {saving ? (
          <span className="ml-auto flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-emerald-700 ring-1 ring-inset ring-emerald-100">
            <span className="material-symbols-outlined animate-spin text-[13px] leading-none">progress_activity</span>
            Menyimpan
          </span>
        ) : null}
      </div>

      <div className="overflow-x-auto">
        <table className="table-fixed border-collapse text-left text-sm min-w-full" style={{ width: 900 }}>
          <thead className="sticky top-0 z-10 bg-slate-50">
            <tr className="bg-slate-50">
              <th className="w-10 bg-slate-50 px-1 py-3 text-center shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col" />
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                {columns.name}
              </th>
              <th className="px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                {columns.parent}
              </th>
              <th className="px-4 py-3 text-center text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                {columns.level}
              </th>
              <th className="px-4 py-3 text-center text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                {columns.order}
              </th>
              <th className="px-4 py-3 text-center text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                {columns.status}
              </th>
              <th className="px-4 py-3 text-center text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]" scope="col">
                Aksi
              </th>
            </tr>
          </thead>
          <tbody
            ref={bodyRef}
            onDragOver={handleDragOverBody}
            onDrop={handleDrop}
            onDragLeave={handleDragLeave}
            className="divide-y divide-slate-100"
          >
            {treeRows.map(({ category, depth, hasChildren, expanded, childrenCount, level }, index) => {
              const id = String(category.id);
              const isDragging = dragId === id;
              const parentRow = category.parentId ? byId.get(String(normalizeParentId(category.parentId) || "")) : null;
              const parentName = parentRow?.name || (category.parentId ? "Tidak diketahui" : "-");
              const showDropLine = Boolean(drop) && drop.insertAt === index;

              return (
                <FragmentRow key={id}>
                  {showDropLine ? <DropLine drop={drop} /> : null}
                  <tr
                    ref={(element) => {
                      if (element) rowRefs.current.set(id, element);
                      else rowRefs.current.delete(id);
                    }}
                    draggable={!saving}
                    onDragStart={(event) => startDrag(event, id)}
                    onDragEnd={resetDrag}
                    className={cn(
                      "group cursor-grab border-b border-slate-100 transition-colors",
                      depth === 0 ? "bg-white" : "bg-slate-50/40",
                      isDragging && "opacity-40",
                    )}
                  >
                    <td className="px-1 py-3 text-center text-slate-300">
                      <span className="material-symbols-outlined text-[16px] leading-none">drag_indicator</span>
                    </td>
                    <td className="py-3 pr-4 pl-1">
                      <div className="flex min-w-0 items-center gap-1.5" style={{ paddingLeft: depth * INDENT }}>
                        {hasChildren ? (
                          <button
                            type="button"
                            onClick={(event) => {
                              event.stopPropagation();
                              toggleExpanded(id);
                            }}
                            aria-expanded={expanded}
                            title={expanded ? "Tutup subkategori" : `Buka ${childrenCount} subkategori`}
                            className="flex h-6 w-6 shrink-0 items-center justify-center text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900"
                          >
                            <span className={`material-symbols-outlined text-[18px] leading-none transition-transform duration-200 ${expanded ? "rotate-180" : ""}`}>expand_more</span>
                          </button>
                        ) : (
                          <span className="h-6 w-6 shrink-0" aria-hidden="true" />
                        )}
                        {depth > 0 ? <span className="material-symbols-outlined shrink-0 text-[14px] leading-none text-slate-300" aria-hidden="true">subdirectory_arrow_right</span> : null}
                        <span className={`truncate ${depth === 0 ? "font-extrabold text-slate-900" : "font-semibold text-slate-700"}`}>{category.name}</span>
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
                      </div>
                    </td>
                    <td className="truncate px-4 py-3 text-slate-700">{parentName}</td>
                    <td className="px-4 py-3 text-center">
                      <LevelChip level={level} />
                    </td>
                    <td className="px-4 py-3 text-center font-semibold text-slate-700">{category.sortOrder ?? 0}</td>
                    <td className="px-4 py-3 text-center">
                      <span className={cn("inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-extrabold", category.isActive === false ? "bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-100" : "bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-100")}>
                        {category.isActive === false ? "Nonaktif" : "Aktif"}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-center" onClick={(event) => event.stopPropagation()}>
                      <div className="flex items-center justify-center gap-1 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
                        <RowAction icon="arrow_upward" title="Naikkan urutan" disabled={saving} onClick={() => applyPlan(planCategoryReorder(rows, id, "up"))} />
                        <RowAction icon="arrow_downward" title="Turunkan urutan" disabled={saving} onClick={() => applyPlan(planCategoryReorder(rows, id, "down"))} />
                        <RowAction icon="format_indent_increase" title="Turunkan level" disabled={saving} onClick={() => applyPlan(planCategoryIndent(rows, id))} />
                        <RowAction icon="format_indent_decrease" title="Naikkan level" disabled={saving} onClick={() => applyPlan(planCategoryOutdent(rows, id))} />
                        {onEdit ? (
                          <RowAction icon="open_in_new" title="Buka detail kategori" disabled={saving} onClick={() => onEdit(category)} />
                        ) : null}
                      </div>
                    </td>
                  </tr>
                </FragmentRow>
              );
            })}

            {drop && drop.insertAt >= visibleRows.length ? <DropLine drop={drop} /> : null}

            {!dragId ? (
              <tr className="pointer-events-none">
                <td colSpan={7} className="px-3 py-3 text-center text-[11px] font-semibold text-slate-400">
                  Tarik baris mana pun. Geser ke kanan/kiri untuk memindahkan level, ke atas/bawah untuk memindahkan urutan.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>

      {drop && !drop.valid ? (
        <p className="border-t border-rose-100 bg-rose-50 px-3 py-1.5 text-[11px] font-semibold text-rose-700">{drop.reason}</p>
      ) : null}
    </div>
  );
}

function FragmentRow({ children }) {
  return <>{children}</>;
}

/** Garis drop dengan indentasi sesuai level tujuan. */
function DropLine({ drop }) {
  return (
    <tr aria-hidden="true" className="pointer-events-none">
      <td colSpan={7} className="p-0">
        <div className="relative h-0">
          <div
            className="flex items-center gap-1"
            style={{ marginLeft: 12 + drop.depth * INDENT }}
          >
            <span className={cn("h-[3px] flex-1 rounded", drop.valid ? "bg-emerald-500" : "bg-rose-400")} />
          </div>
          <span
            className={cn(
              "absolute -top-2 rounded px-1.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-white",
              drop.valid ? "bg-emerald-600" : "bg-rose-500",
            )}
            style={{ left: 12 + drop.depth * INDENT }}
          >
            Level {drop.level}
          </span>
        </div>
      </td>
    </tr>
  );
}

export default CategoryPlottingBoard;
