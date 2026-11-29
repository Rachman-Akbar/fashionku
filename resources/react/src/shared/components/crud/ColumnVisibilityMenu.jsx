import { memo, useCallback, useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { ActionIconButton } from "@/shared/components/crud/ActionIconButton";
import { cn } from "@/shared/utils/utils";

export const ColumnVisibilityMenu = memo(function ColumnVisibilityMenu({ columns = [], visibleKeys = [], onToggle, onShowAll, onReset, onApplyDefault, onMoveColumn, selectionEnabled = false, selectedCount = 0, onToggleSelection }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [position, setPosition] = useState({ top: 0, left: 0 });
  const [dragKey, setDragKey] = useState("");
  const [dropKey, setDropKey] = useState("");
  const [selectedKeys, setSelectedKeys] = useState(new Set());
  const [defaultApplied, setDefaultApplied] = useState(false);
  const [defaultApplying, setDefaultApplying] = useState(false);
  const defaultTimerRef = useRef(null);
  const lastClickedRef = useRef("");

  const rootRef = useRef(null);
  const menuRef = useRef(null);
  const visibleSet = new Set(visibleKeys);
  const selectableColumns = columns;
  const hasColumns = selectableColumns.length > 0;
  const normalizedQuery = query.trim().toLowerCase();
  const orderedColumns = selectableColumns.filter((column) => column && column.key);
  const filteredColumns = normalizedQuery ? orderedColumns.filter((column) => String(column.label).toLowerCase().includes(normalizedQuery)) : orderedColumns;
  const hasMultiSelection = selectedKeys.size > 1;
  const dragSources = hasMultiSelection ? [...selectedKeys] : (dragKey ? [dragKey] : []);

  const toggleSelect = useCallback((key, metaKey, shiftKey) => {
    if (!onMoveColumn) return;
    if (metaKey) {
      // Ctrl/Cmd: toggle satu kolom
      setSelectedKeys((current) => {
        const next = new Set(current);
        if (next.has(key)) next.delete(key);
        else next.add(key);
        return next;
      });
      lastClickedRef.current = key;
    } else if (shiftKey && lastClickedRef.current) {
      // Shift: rentang dari lastClicked ke key
      setSelectedKeys((current) => {
        const next = new Set(current);
        const allKeys = orderedColumns.map((c) => c.key);
        const from = allKeys.indexOf(lastClickedRef.current);
        const to = allKeys.indexOf(key);
        if (from >= 0 && to >= 0) {
          const [start, end] = from < to ? [from, to] : [to, from];
          for (let i = start; i <= end; i++) next.add(allKeys[i]);
        } else {
          next.add(key);
        }
        return next;
      });
      lastClickedRef.current = key;
    } else {
      setSelectedKeys(new Set([key]));
      lastClickedRef.current = key;
    }
  }, [onMoveColumn, orderedColumns]);

  const clearSelection = useCallback(() => {
    setSelectedKeys(new Set());
    lastClickedRef.current = "";
  }, []);

  const handleApplyDefault = async () => {
    if (!onApplyDefault || defaultApplying) return;
    setDefaultApplying(true);
    try {
      await onApplyDefault();
      setDefaultApplied(true);
      if (defaultTimerRef.current) clearTimeout(defaultTimerRef.current);
      defaultTimerRef.current = setTimeout(() => setDefaultApplied(false), 2000);
    } finally {
      setDefaultApplying(false);
    }
  };

  useEffect(() => {
    if (!open) return undefined;

    const updatePosition = () => {
      const rect = rootRef.current?.getBoundingClientRect();
      if (!rect) return;
      const width = 288;
      const margin = 8;
      const left = Math.max(margin, Math.min(rect.right - width, window.innerWidth - width - margin));
      const menuHeight = Math.min(menuRef.current?.getBoundingClientRect().height || 420, window.innerHeight - margin * 2);
      const below = rect.bottom + 5;
      const above = rect.top - 5 - menuHeight;
      const top = below + menuHeight > window.innerHeight - margin && above > margin ? above : Math.max(margin, below);
      setPosition({ top, left, maxHeight: window.innerHeight - margin * 2 });
    };

    const close = (event) => {
      if (rootRef.current?.contains(event.target)) return;
      if (menuRef.current?.contains(event.target)) return;
      setOpen(false);
      setDragKey("");
      setDropKey("");
      clearSelection();
    };

    const escape = (event) => {
      if (event.key === "Escape") {
        setOpen(false);
        setDragKey("");
        setDropKey("");
        clearSelection();
      }
    };

    updatePosition();
    document.addEventListener("mousedown", close);
    window.addEventListener("keydown", escape);
    window.addEventListener("resize", updatePosition);
    window.addEventListener("scroll", updatePosition, true);

    return () => {
      document.removeEventListener("mousedown", close);
      window.removeEventListener("keydown", escape);
      window.removeEventListener("resize", updatePosition);
      window.removeEventListener("scroll", updatePosition, true);
      if (defaultTimerRef.current) clearTimeout(defaultTimerRef.current);
    };
  }, [open, clearSelection]);

  if (!hasColumns && !onToggleSelection) return null;

  return (
    <div ref={rootRef} className="shrink-0">
      <ActionIconButton
        icon="view_column"
        title="Pilih & atur kolom data"
        active={open}
        onClick={() => setOpen((current) => { const next = !current; if (next) setQuery(""); return next; })}
      />

      {open && typeof document !== "undefined" ? createPortal(
        <div ref={menuRef} className="fixed z-[300] w-72 overflow-y-auto rounded-[10px] bg-white shadow-xl ring-1 ring-slate-200" style={{ top: position.top, left: position.left, maxHeight: position.maxHeight }}>
          {onToggleSelection ? (
            <div className="border-b border-slate-100 p-2">
              <button
                type="button"
                onClick={onToggleSelection}
                className={cn(
                  "flex w-full items-center gap-3 px-2 py-2 text-left text-sm transition-colors",
                  selectionEnabled ? "bg-emerald-600 text-white hover:bg-emerald-700" : "text-slate-700 hover:bg-slate-50",
                )}
                aria-pressed={selectionEnabled}
              >
                <span className="material-symbols-outlined text-[19px]">{selectionEnabled ? "deselect" : "select_all"}</span>
                <span className="min-w-0 flex-1 font-bold">{selectionEnabled ? "Matikan pemilihan data" : "Pilih data"}</span>
                {selectionEnabled && selectedCount > 0 ? <span className="rounded-full bg-white/20 px-2 py-0.5 text-[11px] font-black">{selectedCount}</span> : null}
              </button>
            </div>
          ) : null}
          {hasColumns ? (
            <>
              <div className="flex items-center justify-between bg-slate-50 px-3 py-2">
                <p className="text-xs font-extrabold uppercase tracking-wide text-slate-500">Tampilkan kolom</p>
                <div className="flex items-center gap-1">
                  <button type="button" onClick={onShowAll} className="px-2 py-1 text-[11px] font-bold text-emerald-700 hover:bg-emerald-50">Semua</button>
                  <button type="button" onClick={onReset} className="px-2 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-100">Reset</button>
                </div>
              </div>
              <div className="border-b border-slate-100 px-3 py-2">
                <label className="relative block">
                  <span className="material-symbols-outlined pointer-events-none absolute left-2 top-1/2 -translate-y-1/2 text-[16px] text-slate-400">search</span>
                  <input
                    type="text"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Cari kolom..."
                    className="h-9 w-full rounded-lg border border-slate-200 bg-slate-50 py-2 pl-8 pr-3 text-sm text-slate-700 outline-none transition focus:border-emerald-500 focus:bg-white focus:ring-2 focus:ring-emerald-100"
                  />
                </label>
              </div>
              <div className="max-h-80 overflow-y-auto p-2">
                {filteredColumns.length ? filteredColumns.map((column) => {
                  const isDragging = dragKey === column.key || dragSources.includes(column.key);
                  const isDropTarget = dropKey === column.key && !dragSources.includes(column.key);
                  const isSelected = selectedKeys.has(column.key);
                  const isVisible = visibleSet.has(column.key);
                  const onMouseDown = (event) => {
                    if (!onMoveColumn) return;
                    if (event.button !== 0) return;
                    toggleSelect(column.key, event.ctrlKey || event.metaKey, event.shiftKey);
                  };
                  return (
                    <div
                      key={column.key}
                      draggable={Boolean(onMoveColumn)}
                      onMouseDown={onMouseDown}
                      onDragStart={(event) => {
                        if (!onMoveColumn) return;
                        setDragKey(column.key);
                        setDropKey(column.key);
                        const sources = hasMultiSelection ? [...selectedKeys] : [column.key];
                        event.dataTransfer.effectAllowed = "move";
                        event.dataTransfer.setData("text/plain", JSON.stringify(sources));
                      }}
                      onDragOver={(event) => {
                        if (!onMoveColumn) return;
                        event.preventDefault();
                        event.dataTransfer.dropEffect = "move";
                        setDropKey(column.key);
                      }}
                      onDrop={(event) => {
                        if (!onMoveColumn) return;
                        event.preventDefault();
                        const data = event.dataTransfer.getData("text/plain");
                        let sources = [];
                        try {
                          sources = JSON.parse(data);
                        } catch {
                          sources = [dragKey || column.key];
                        }
                        if (!Array.isArray(sources) || !sources.length) sources = [column.key];
                        onMoveColumn(sources, column.key);
                        setDragKey("");
                        setDropKey("");
                        clearSelection();
                      }}
                      onDragEnd={() => {
                        setDragKey("");
                        setDropKey("");
                        clearSelection();
                      }}
                      title={onMoveColumn ? "Seret ikon titik-titik untuk mengubah urutan kolom tabel (Ctrl/Shift klik untuk banyak kolom)." : undefined}
                      className={cn(
                        "flex select-none items-center gap-1 px-1 py-1.5 transition-colors cursor-default",
                        isDropTarget && "bg-emerald-50 ring-1 ring-inset ring-emerald-200",
                        !isDropTarget && "hover:bg-slate-50",
                        isDragging && "opacity-40",
                        isSelected && "bg-emerald-100 border-l-2 border-l-emerald-600",
                      )}
                    >
                      {onMoveColumn ? (
                        <span
                          className="flex h-7 w-5 shrink-0 cursor-grab items-center justify-center text-slate-300 active:cursor-grabbing"
                          aria-hidden="true"
                        >
                          <span className="material-symbols-outlined text-[16px] leading-none">{hasMultiSelection ? "drag_indicator" : "drag_indicator"}</span>
                          {hasMultiSelection ? <span className="absolute -top-2 -right-2 h-5 w-5 rounded-full bg-emerald-600 text-white text-[10px] font-bold flex items-center justify-center">{selectedKeys.size}</span> : null}
                        </span>
                      ) : null}
                      <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-2.5 py-0.5 text-sm text-slate-700" onMouseDown={onMouseDown}>
                        <input
                          type="checkbox"
                          checked={isSelected}
                          onChange={() => toggleSelect(column.key, false, false)}
                          className="h-4 w-4 shrink-0 accent-emerald-600"
                        />
                        <span className="min-w-0 flex-1 truncate">{column.label}</span>
                        {!isSelected && isVisible ? (
                          <span className="material-symbols-outlined text-[12px] text-slate-400">check_circle</span>
                        ) : null}
                      </label>
                      <input
                        type="checkbox"
                        checked={isVisible}
                        onChange={() => onToggle?.(column.key)}
                        className="sr-only peer"
                        aria-label={`Tampilkan ${column.label}`}
                      />
                    </div>
                  );
                }) : (
                  <p className="px-2 py-6 text-center text-xs font-semibold text-slate-400">Kolom tidak ditemukan.</p>
                )}
              </div>
              {onMoveColumn ? (
                <p className="border-t border-slate-100 px-3 py-2 text-[11px] font-semibold text-slate-500">
                  Seret ikon titik-titik untuk mengubah urutan. Tekan Ctrl/Cmd klik untuk banyak kolom, lalu seret sekaligus.
                </p>
              ) : null}
              {onApplyDefault ? (
                <div className="border-t border-slate-100 p-2">
                  <button
                    type="button"
                    title="Jadikan pilihan kolom saat ini sebagai tampilan default"
                    onClick={handleApplyDefault}
                    disabled={defaultApplying}
                    className={cn(
                      "flex h-9 w-full items-center justify-center gap-[5px] px-3 text-xs font-extrabold text-white transition-colors",
                      defaultApplied ? "bg-emerald-600 hover:bg-emerald-700" : "bg-slate-800 hover:bg-slate-700",
                      defaultApplying && "opacity-50 cursor-not-allowed",
                    )}
                  >
                    <span className="material-symbols-outlined text-[16px]">{defaultApplied ? "check" : "bookmark"}</span>
                    {defaultApplying ? "Menerapkan..." : defaultApplied ? "Berhasil disimpan!" : "Terapkan sebagai Default"}
                  </button>
                </div>
              ) : null}
            </>
          ) : null}
        </div>,
        document.body,
      ) : null}
    </div>
  );
});