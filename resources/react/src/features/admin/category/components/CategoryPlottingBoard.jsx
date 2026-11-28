import { useCallback, useMemo, useRef, useState } from "react";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";
import { cn } from "@/shared/utils/utils";
import { toastError } from "@/shared/utils/userFeedback";
import {
  MAX_CATEGORY_LEVEL,
  flattenCategoryPlot,
  planCategoryIndent,
  planCategoryMove,
  planCategoryOutdent,
  planCategoryReorder,
} from "../utils/categoryPlotting";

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
 * Tarik baris lalu lepas pada:
 *  - tepi atas baris  → jadi sejajar, tepat di atas baris tujuan
 *  - tepi bawah baris → jadi sejajar, tepat di bawah baris tujuan
 *  - tengah baris     → jadi subkategori (naik satu level)
 */
export function CategoryPlottingBoard({ rows = [], saving = false, onApply, onEdit }) {
  const [dragId, setDragId] = useState(null);
  const [dropTarget, setDropTarget] = useState(null);
  // Id yang sedang di-drag juga disimpan di ref karena event dragover/drop bisa
  // datang sebelum re-render menyelesaikan state drag.
  const dragRef = useRef(null);

  const flat = useMemo(() => flattenCategoryPlot(rows), [rows]);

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
    // Posisi dihitung ulang dari event drop agar tidak bergantung pada state
    // dropTarget yang mungkin belum ter-commit.
    const position = positionFor(event, event.currentTarget);
    const plan = planCategoryMove(rows, { dragId: dragged, targetId: id, position });
    resetDrag();
    applyPlan(plan);
  };

  if (!flat.length) {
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
          Tarik baris ke <span className="font-extrabold text-slate-700">tepi atas/bawah</span> untuk mengubah urutan, atau ke{" "}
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

      <ul className={cn("divide-y divide-slate-100", saving && "pointer-events-none opacity-70")} onDragEnd={resetDrag}>
        {flat.map(({ category, depth, level, childCount }) => {
          const id = String(category.id);
          const isDragging = dragId === id;
          const target = dropTarget && dropTarget.id === id ? dropTarget : null;
          const dropBefore = target && target.position === "before";
          const dropAfter = target && target.position === "after";
          const dropInside = target && target.position === "inside";

          return (
            <li
              key={id}
              draggable={!saving}
              onDragStart={(event) => handleDragStart(event, id)}
              onDragOver={(event) => handleDragOver(event, id)}
              onDragLeave={(event) => handleDragLeave(event, id)}
              onDrop={(event) => handleDrop(event, id)}
              className={cn(
                "relative flex items-center gap-2 px-2 py-1.5 transition-colors",
                depth === 0 ? "bg-white" : "bg-slate-50/40",
                isDragging && "opacity-40",
                target && !target.valid && "bg-rose-50/70",
              )}
            >
              {dropBefore ? <span className={cn("absolute inset-x-0 top-0 h-[3px]", target.valid ? "bg-emerald-500" : "bg-rose-400")} /> : null}
              {dropAfter ? <span className={cn("absolute inset-x-0 bottom-0 h-[3px]", target.valid ? "bg-emerald-500" : "bg-rose-400")} /> : null}

              <span
                className="flex h-7 w-6 shrink-0 cursor-grab items-center justify-center text-slate-300 hover:text-slate-500 active:cursor-grabbing"
                title="Tarik untuk memindahkan"
                aria-hidden="true"
              >
                <span className="material-symbols-outlined text-[18px] leading-none">drag_indicator</span>
              </span>

              <div className="flex min-w-0 flex-1 items-center gap-2" style={{ paddingLeft: depth * 20 }}>
                {depth > 0 ? (
                  <span className="material-symbols-outlined shrink-0 text-[14px] leading-none text-slate-300" aria-hidden="true">
                    subdirectory_arrow_right
                  </span>
                ) : null}

                {category.imageUrl ? (
                  <img
                    src={resolveMediaUrl(category.imageUrl)}
                    alt=""
                    className="h-8 w-8 shrink-0 rounded-[6px] object-cover ring-1 ring-slate-200"
                  />
                ) : (
                  <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-[6px] bg-slate-100 text-slate-300 ring-1 ring-inset ring-slate-200">
                    <span className="material-symbols-outlined text-[16px] leading-none">image</span>
                  </span>
                )}

                <span
                  className={cn(
                    "truncate text-sm",
                    depth === 0 ? "font-extrabold text-slate-900" : "font-semibold text-slate-700",
                    dropInside && target.valid && "text-emerald-700",
                  )}
                >
                  {category.name}
                </span>

                <LevelChip level={level} />
                {childCount ? (
                  <span className="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">
                    {childCount} sub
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

              <div className={cn("flex shrink-0 items-center gap-1", dropInside && "ring-2 ring-inset", dropInside && (target.valid ? "ring-emerald-200" : "ring-rose-200"))}>
                <RowAction icon="arrow_upward" title="Naikkan urutan" disabled={saving} onClick={() => applyPlan(planCategoryReorder(rows, id, "up"))} />
                <RowAction icon="arrow_downward" title="Turunkan urutan" disabled={saving} onClick={() => applyPlan(planCategoryReorder(rows, id, "down"))} />
                <RowAction icon="format_indent_increase" title="Turunkan level (jadikan anak dari kategori di atasnya)" disabled={saving} onClick={() => applyPlan(planCategoryIndent(rows, id))} />
                <RowAction icon="format_indent_decrease" title="Naikkan level (sejajar dengan induknya)" disabled={saving} onClick={() => applyPlan(planCategoryOutdent(rows, id))} />
                <RowAction icon="open_in_new" title="Buka detail kategori" tone="open" disabled={saving || !onEdit} onClick={() => onEdit?.(category)} />
              </div>
            </li>
          );
        })}
      </ul>

      {dropTarget && !dropTarget.valid ? (
        <p className="border-t border-rose-100 bg-rose-50 px-3 py-1.5 text-[11px] font-semibold text-rose-700">{dropTarget.reason}</p>
      ) : null}
    </div>
  );
}

export default CategoryPlottingBoard;
