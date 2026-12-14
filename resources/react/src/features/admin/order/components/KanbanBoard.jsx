import { useCallback, useEffect, useRef, useState } from "react";
import { cn, formatPrice } from "@/shared/utils/utils";

/**
 * Tampilan Kanban pesanan: pesanan dikelompokkan per status, dan setiap kartu
 * menampilkan tombol untuk berpindah ke status berikutnya yang diizinkan.
 *
 * Tata letak:
 * - Satu papan utuh (tidak terpisah per kartu) berisi kolom-kolom status yang
 *   bisa digeser dengan drag / trackpad. Tidak ada tombol panah.
 * - Tinggi papan tidak dibatasi: admin menggulir halaman tanpa batas, sementara
 *   header tiap status tetap menempel (sticky) di bawah header kolom tabel.
 *
 * Aturan transisi sama dengan tabel pesanan:
 * pending → processing / rejected / cancelled, processing → shipped / rejected /
 * cancelled, shipped → received / completed, received → completed, dan status
 * akhir (completed / rejected / cancelled) tidak punya transisi.
 */
const STATUS_TRANSITIONS = {
  pending: ["processing", "rejected", "cancelled"],
  processing: ["shipped", "rejected", "cancelled"],
  shipped: ["received", "completed"],
  received: ["completed"],
  completed: [],
  cancelled: [],
  rejected: [],
};

const STATUS_ORDER = ["pending", "processing", "shipped", "received", "completed", "rejected", "cancelled"];

const STATUS_LABELS = {
  pending: "Pending",
  processing: "Diterima",
  shipped: "Dikirim",
  received: "Sampai",
  completed: "Selesai",
  rejected: "Ditolak",
  cancelled: "Dibatalkan",
};

const STATUS_STYLES = {
  pending: "border-amber-200 bg-amber-50 text-amber-800",
  processing: "border-sky-200 bg-sky-50 text-sky-800",
  shipped: "border-violet-200 bg-violet-50 text-violet-800",
  received: "border-cyan-200 bg-cyan-50 text-cyan-800",
  completed: "border-emerald-200 bg-emerald-50 text-emerald-800",
  rejected: "border-red-200 bg-red-50 text-red-800",
  cancelled: "border-red-200 bg-red-50 text-red-800",
};

const DEFAULT_STYLE = "border-slate-200 bg-slate-50 text-slate-700";

function statusLabel(status) {
  return STATUS_LABELS[status] || String(status || "").charAt(0).toUpperCase() + String(status || "").slice(1);
}

function allowance(status) {
  return STATUS_TRANSITIONS[status] || [];
}

export default function KanbanBoard({ data = [], onStatusChange, onCardClick, busyId = null }) {
  // Offset geser horizontal papan (drag / trackpad).
  const [offset, setOffset] = useState(0);
  const [dragging, setDragging] = useState(false);
  const [canScroll, setCanScroll] = useState(false);
  // Jarak header kolom tabel + toolbar, dipakai agar header status menempel
  // tepat di bawahnya saat halaman digulir.
  const [stickyTop, setStickyTop] = useState(null);

  const viewportRef = useRef(null);
  const trackRef = useRef(null);
  const offsetRef = useRef(0);
  const maxScrollRef = useRef(0);
  const suppressClickRef = useRef(false);
  const dragRef = useRef({ active: false, pointerId: null, startX: 0, startOffset: 0, moved: false });

  const clampOffset = useCallback((value) => Math.min(0, Math.max(maxScrollRef.current, value)), []);

  const applyOffset = useCallback((value) => {
    const next = clampOffset(value);
    offsetRef.current = next;
    setOffset(next);
  }, [clampOffset]);

  // Ukur lebar papan supaya geseran tidak melewati awal/akhir data.
  useEffect(() => {
    const viewport = viewportRef.current;
    const track = trackRef.current;
    if (!viewport || !track) return undefined;

    const measure = () => {
      maxScrollRef.current = Math.min(0, viewport.clientWidth - track.scrollWidth);
      setCanScroll(maxScrollRef.current < 0);
      applyOffset(offsetRef.current);
    };
    measure();

    const observer = typeof ResizeObserver !== "undefined" ? new ResizeObserver(measure) : null;
    observer?.observe(viewport);
    observer?.observe(track);
    window.addEventListener("resize", measure);
    return () => {
      observer?.disconnect();
      window.removeEventListener("resize", measure);
    };
  }, [applyOffset]);

  // Header status menempel di bawah header kolom tabel yang sedang sticky.
  useEffect(() => {
    const columnHeader = document.querySelector("[data-order-filter-header]");
    if (!columnHeader) return undefined;

    const measure = () => {
      const computedTop = Number.parseFloat(window.getComputedStyle(columnHeader).top);
      const base = Number.isFinite(computedTop) ? computedTop : 0;
      setStickyTop(base + columnHeader.offsetHeight);
    };
    measure();

    const observer = typeof ResizeObserver !== "undefined" ? new ResizeObserver(measure) : null;
    observer?.observe(columnHeader);
    window.addEventListener("resize", measure);
    return () => {
      observer?.disconnect();
      window.removeEventListener("resize", measure);
    };
  }, []);

  // Trackpad / shift+wheel menggeser papan secara horizontal.
  useEffect(() => {
    const viewport = viewportRef.current;
    if (!viewport) return undefined;

    const onWheel = (event) => {
      if (maxScrollRef.current >= 0) return;
      const horizontal = Math.abs(event.deltaX) > Math.abs(event.deltaY);
      const delta = horizontal ? event.deltaX : event.shiftKey ? event.deltaY : 0;
      if (!delta) return;
      event.preventDefault();
      applyOffset(offsetRef.current - delta);
    };

    viewport.addEventListener("wheel", onWheel, { passive: false });
    return () => viewport.removeEventListener("wheel", onWheel);
  }, [applyOffset]);

  const handlePointerDown = (event) => {
    const viewport = viewportRef.current;
    if (!viewport || maxScrollRef.current >= 0) return;
    if (event.pointerType === "mouse" && event.button !== 0) return;

    suppressClickRef.current = false;
    dragRef.current = { active: true, pointerId: event.pointerId, startX: event.clientX, startOffset: offsetRef.current, moved: false };
    viewport.setPointerCapture?.(event.pointerId);
    setDragging(true);
  };

  const handlePointerMove = (event) => {
    const drag = dragRef.current;
    if (!drag.active) return;
    const delta = event.clientX - drag.startX;
    if (!drag.moved && Math.abs(delta) < 5) return;
    drag.moved = true;
    applyOffset(drag.startOffset + delta);
  };

  const handlePointerEnd = (event) => {
    const drag = dragRef.current;
    if (!drag.active) return;
    drag.active = false;
    viewportRef.current?.releasePointerCapture?.(drag.pointerId ?? event.pointerId);
    // Geseran selesai: klik berikutnya (mis. pada kartu) diabaikan supaya
    // drag tidak ikut membuka detail pesanan.
    if (drag.moved) suppressClickRef.current = true;
    drag.moved = false;
    setDragging(false);
  };

  const handleClickCapture = (event) => {
    if (!suppressClickRef.current) return;
    suppressClickRef.current = false;
    event.preventDefault();
    event.stopPropagation();
  };

  const groupedOrders = {};
  (data || []).forEach((order) => {
    const status = order.status || "pending";
    groupedOrders[status] = groupedOrders[status] || [];
    groupedOrders[status].push(order);
  });

  // Semua status baku selalu tampil agar lebar papan stabil saat data berubah;
  // status lain dari API ikut ditambahkan di belakangnya.
  const statuses = [...STATUS_ORDER, ...Object.keys(groupedOrders).filter((status) => !STATUS_ORDER.includes(status))];

  return (
    <section className="rounded-xl border border-slate-200 bg-white overflow-clip">
      <div
        ref={viewportRef}
        onPointerDown={handlePointerDown}
        onPointerMove={handlePointerMove}
        onPointerUp={handlePointerEnd}
        onPointerCancel={handlePointerEnd}
        onClickCapture={handleClickCapture}
        style={{ overflowX: "clip", overflowY: "visible", touchAction: "pan-y" }}
        className={cn("select-none", canScroll && (dragging ? "cursor-grabbing" : "cursor-grab"))}
      >
        <div ref={trackRef} className="flex items-stretch" style={{ transform: `translate3d(${offset}px, 0, 0)` }}>
          {statuses.map((status) => {
            const orders = groupedOrders[status] || [];
            const nextStatuses = allowance(status);
            const tone = STATUS_STYLES[status] || DEFAULT_STYLE;

            return (
              <div
                key={status}
                data-kanban-lane={status}
                className="flex w-[264px] shrink-0 flex-col border-r border-slate-100 last:border-r-0 sm:w-[288px]"
              >
                {/* Header status menempel saat halaman digulir. */}
                <header
                  className={cn("sticky z-20 flex items-center justify-between gap-2 border-b px-3 py-2", tone)}
                  style={{ top: stickyTop == null ? "var(--list-toolbar-h, 0px)" : `${stickyTop}px` }}
                >
                  <h3 className="truncate text-xs font-extrabold uppercase tracking-wide">{statusLabel(status)}</h3>
                  <span className="rounded-full bg-white/80 px-2 py-0.5 text-[11px] font-bold tabular-nums">{orders.length}</span>
                </header>

                <div className="space-y-2 p-2">
                  {orders.map((order) => (
                    <article
                      key={order.id}
                      onClick={onCardClick ? () => onCardClick(order) : undefined}
                      className={cn(
                        "rounded-lg border border-slate-200 bg-white p-2.5 shadow-sm transition-shadow",
                        onCardClick && "cursor-pointer hover:shadow-md",
                        busyId === order.id && "opacity-60",
                      )}
                    >
                      <div className="flex items-start justify-between gap-2">
                        <p className="truncate text-sm font-extrabold text-slate-900">{order.subOrderNumber || order.orderNumber || `#${order.id}`}</p>
                        <span className="shrink-0 text-xs font-extrabold text-emerald-700">{formatPrice(order.total)}</span>
                      </div>
                      <p className="mt-0.5 truncate text-xs text-slate-500">{order.customerName || "Pelanggan tidak diketahui"}</p>
                      <p className="mt-0.5 truncate text-[11px] text-slate-400">
                        {(order.items || []).length} item
                        {order.orderType ? ` · ${order.orderType}` : ""}
                      </p>

                      {nextStatuses.length ? (
                        <div className="mt-2 flex flex-wrap gap-1">
                          {nextStatuses.map((nextStatus) => (
                            <button
                              key={nextStatus}
                              type="button"
                              disabled={busyId === order.id}
                              onClick={() => onStatusChange?.(order, nextStatus)}
                              className="rounded-md border border-slate-200 bg-white px-2 py-1 text-[10px] font-bold text-slate-600 transition-colors hover:border-emerald-300 hover:text-emerald-700 disabled:cursor-not-allowed"
                            >
                              {statusLabel(nextStatus)}
                            </button>
                          ))}
                        </div>
                      ) : (
                        <p className="mt-2 text-[10px] font-bold uppercase tracking-wide text-slate-400">Status akhir</p>
                      )}
                    </article>
                  ))}

                  {!orders.length ? <p className="px-1 py-2 text-xs text-slate-400">Tidak ada pesanan.</p> : null}
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
}
