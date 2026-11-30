import { useMemo } from "react";
import { cn } from "@/shared/utils/utils";

/**
 * Tampilan Kanban pesanan: pesanan dikelompokkan per status, dan setiap kartu
 * menampilkan tombol untuk berpindah ke status berikutnya yang diizinkan.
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

const STATUS_STYLES = {
  pending: "border-amber-200 bg-amber-50 text-amber-800",
  processing: "border-sky-200 bg-sky-50 text-sky-800",
  shipped: "border-violet-200 bg-violet-50 text-violet-800",
  received: "border-cyan-200 bg-cyan-50 text-cyan-800",
  completed: "border-emerald-200 bg-emerald-50 text-emerald-800",
  rejected: "border-red-200 bg-red-50 text-red-800",
  cancelled: "border-red-200 bg-red-50 text-red-800",
};

function statusLabel(status) {
  return String(status || "").charAt(0).toUpperCase() + String(status || "").slice(1);
}

function allowance(status) {
  return STATUS_TRANSITIONS[status] || [];
}

export default function KanbanBoard({ data = [], onStatusChange }) {
  const groupedOrders = useMemo(() => {
    const groups = {};

    (data || []).forEach((order) => {
      const status = order.status || "pending";
      groups[status] = groups[status] || [];
      groups[status].push(order);
    });

    return groups;
  }, [data]);

  const statuses = useMemo(() => {
    const known = STATUS_ORDER.filter((status) => (groupedOrders[status] || []).length > 0);
    const others = Object.keys(groupedOrders).filter((status) => !STATUS_ORDER.includes(status));

    return [...known, ...others];
  }, [groupedOrders]);

  if (!statuses.length) {
    return (
      <section className="rounded-2xl border border-slate-200 bg-white p-6">
        <h2 className="text-lg font-extrabold text-slate-900">Papan Pesanan</h2>
        <p className="mt-2 text-sm text-slate-500">Belum ada pesanan untuk ditampilkan.</p>
      </section>
    );
  }

  return (
    <section className="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-extrabold text-slate-900">Papan Pesanan</h2>
        <p className="text-xs font-semibold text-slate-500">Klik status tujuan pada kartu untuk memindahkan pesanan.</p>
      </div>

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
        {statuses.map((status) => {
          const orders = groupedOrders[status] || [];
          const nextStatuses = allowance(status);
          const tone = STATUS_STYLES[status] || "border-slate-200 bg-slate-50 text-slate-700";

          return (
            <div key={status} className={cn("flex min-h-[240px] flex-col rounded-xl border p-3", tone)}>
              <div className="mb-3 flex items-center justify-between gap-2">
                <h3 className="text-sm font-extrabold">{statusLabel(status)}</h3>
                <span className="rounded-full bg-white/70 px-2 py-0.5 text-[11px] font-bold">{orders.length}</span>
              </div>

              <div className="flex-1 space-y-2">
                {orders.map((order) => (
                  <article key={order.id} className="rounded-lg border border-slate-200 bg-white p-3 shadow-sm">
                    <p className="truncate text-sm font-extrabold text-slate-900">{order.orderNumber || `#${order.id}`}</p>
                    <p className="mt-0.5 truncate text-xs text-slate-500">{order.customerName || "Pelanggan tidak diketahui"}</p>

                    {nextStatuses.length ? (
                      <div className="mt-2 flex flex-wrap gap-1">
                        {nextStatuses.map((nextStatus) => (
                          <button
                            key={nextStatus}
                            type="button"
                            onClick={() => onStatusChange?.(order, nextStatus)}
                            className="rounded-md border border-slate-200 bg-white px-2 py-1 text-[10px] font-bold text-slate-600 transition-colors hover:border-emerald-300 hover:text-emerald-700"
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

                {orders.length === 0 ? <p className="text-xs text-slate-400">Tidak ada pesanan.</p> : null}
              </div>
            </div>
          );
        })}
      </div>
    </section>
  );
}
