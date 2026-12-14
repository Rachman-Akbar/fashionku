import { useMemo } from "react";
import { BellRing, PackageCheck } from "lucide-react";
import RealtimeChatPage from "@/features/advanced/pages/RealtimeChatPage";
import { useOrders } from "@/features/order/ordering/orderService";

function notificationTime(value) {
  if (!value) return "";
  try {
    return new Date(value).toLocaleString("id-ID", {
      day: "2-digit",
      month: "short",
      hour: "2-digit",
      minute: "2-digit",
    });
  } catch {
    return "";
  }
}

function NotificationSidebar() {
  const ordersQuery = useOrders({ per_page: 50 });
  const notifications = useMemo(
    () =>
      (ordersQuery.data?.data || []).map((order) => ({
        id: order.id,
        title: `Pesanan ${order.orderNumber}`,
        description: `Status: ${String(order.status || "pending").replace(/_/g, " ")} · ${String(order.paymentStatus || "unpaid").replace(/_/g, " ")}`,
        time: order.updatedAt || order.createdAt,
      })),
    [ordersQuery.data],
  );

  return (
    <aside
      className="hidden w-[300px] shrink-0 flex-col overflow-hidden border-l border-[#e5e7eb] bg-white md:flex lg:w-[340px]"
      aria-label="Notifikasi"
    >
      <div className="flex h-10 shrink-0 items-center justify-between border-b border-[#e5e7eb] px-2">
        <h2 className="text-sm font-bold text-slate-950">Notifikasi</h2>
        <BellRing size={16} className="text-slate-400" />
      </div>

      <div className="min-h-0 flex-1 overflow-y-auto">
        {ordersQuery.isLoading ? (
          <p className="px-2 py-1.5 text-xs text-slate-500">Memuat notifikasi...</p>
        ) : null}

        {!ordersQuery.isLoading && !notifications.length ? (
          <p className="px-2 py-1.5 text-xs text-slate-500">
            Belum ada notifikasi transaksi.
          </p>
        ) : null}

        {notifications.map((item) => (
          <div
            key={item.id}
            className="flex gap-2 border-b border-slate-100 px-2 py-1.5"
          >
            <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--color-primary-soft-strong)] text-[var(--color-primary)]">
              <PackageCheck size={14} />
            </span>
            <div className="min-w-0">
              <p className="truncate text-xs font-semibold text-slate-950">
                {item.title}
              </p>
              <p className="line-clamp-2 text-[11px] leading-4 text-slate-500">
                {item.description}
              </p>
              <p className="mt-0.5 text-[10px] text-slate-400">
                {notificationTime(item.time)}
              </p>
            </div>
          </div>
        ))}
      </div>
    </aside>
  );
}

export default function ProfileInboxPage() {
  return (
    <div className="flex h-full min-h-0 min-w-0 flex-1 overflow-hidden bg-white">
      <div className="min-w-0 flex-1 overflow-hidden">
        <RealtimeChatPage />
      </div>
      <NotificationSidebar />
    </div>
  );
}
