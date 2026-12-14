import { memo, useState, useRef, useEffect } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useAuth } from "@/features/auth/context/AuthContext";
import { useNotificationCenter } from "@/shared/notifications/NotificationCenterContext";
import { Popover } from "@/shared/components/ui/Popover";
import { useSaveShortcut } from "@/shared/layout/useSaveShortcut";
import { confirmLogout } from "@/shared/utils/userFeedback";
import { cn } from "@/shared/utils/utils";

function PanelHeaderComponent({
  eyebrow,
  title,
  storeName,
  userName,
  roleLabel,
  searchPlaceholder,
  actionHref,
  actionLabel,
  accentTextClassName,
  avatarClassName,
  focusClassName,
  actionClassName,
  notificationClassName,
  mobileNavigation,
  notificationCount,
  notificationConnected,
  notificationPanel,
  onNotificationOpen,
  modeHeader,
  backToMarketplace,
  profileLinks,
}) {
  const initial = userName?.slice(0, 1)?.toUpperCase() || "U";
  const center = useNotificationCenter();
  const { logout } = useAuth();
  const navigate = useNavigate();
  const [logoutPending, setLogoutPending] = useState(false);
  const [customPanelOpen, setCustomPanelOpen] = useState(false);
  const customPanelOpenRef = useRef(customPanelOpen);
  const localUnreadCount = center.queueItems.length + center.infoItems.length;
  const unreadCount = notificationCount ?? localUnreadCount;
  const hasRealtimeNotification = notificationCount !== undefined;

  useEffect(() => {
    customPanelOpenRef.current = customPanelOpen;
  }, [customPanelOpen]);

  // Saat panel notifikasi kustom (mis. admin) dipakai, buka dropdown otomatis
  // setiap kali NotificationCenter meminta panel dibuka (mis. aksi CRUD yang
  // baru dimulai). `panelOpenToken` dipakai agar setiap permintaan membuka
  // kembali dropdown walau status `open` sebelumnya sudah true.
  useEffect(() => {
    if (!notificationPanel) return;
    if (center.open && center.openMode === "panel") {
      setCustomPanelOpen(true);
      customPanelOpenRef.current = true;
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [center.panelOpenToken, notificationPanel]);

  useSaveShortcut();

  const handleLogout = async () => {
    if (logoutPending) return;
    if (!(await confirmLogout())) return;
    setLogoutPending(true);
    try {
      await logout();
      navigate(roleLabel?.toLowerCase().includes("admin") ? "/admin/login" : "/auth/login", { replace: true });
    } finally {
      setLogoutPending(false);
    }
  };

  const handleNotificationOpenChange = (next) => {
    if (notificationPanel) {
      setCustomPanelOpen(next);
      onNotificationOpen?.(next);
      return;
    }
    if (next) {
      center.openPanel(center.activeTab);
      return;
    }
    center.closePanel();
  };

  const isNotificationOpen = notificationPanel ? customPanelOpen : center.open && center.openMode === "panel";

  const notificationButton = (state) => (
    <button
      type="button"
      onClick={state?.toggle}
      aria-expanded={notificationPanel ? state?.open : undefined}
      className={cn("relative flex h-10 w-10 items-center justify-center rounded-lg text-white/80 transition hover:bg-white/10 hover:text-white", notificationClassName)}
      aria-label="Notifikasi"
    >
      <span className={`material-symbols-outlined text-[20px] ${unreadCount ? "animate-pulse text-amber-600" : ""}`}>{unreadCount ? "notifications_active" : "notifications"}</span>
      {unreadCount ? <span className="absolute right-0 top-0 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[9px] font-black text-white">{Math.min(99, unreadCount)}</span> : null}
      {hasRealtimeNotification ? <span className={`absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full ring-2 ring-white ${notificationConnected ? "bg-emerald-500" : "bg-amber-500"}`} /> : null}
    </button>
  );

  return (
    <>
      {/* Harus di atas PanelTabBar (z-50, sticky top-16). Kalau header lebih
          rendah, popover notifikasi/tema yang menempel di bawah header
          tertimpa bar tab dan ikut tertutup saat kursor menyentuh area tab. */}
      {/* Header memakai warna rail sidebar agar tidak putih polos dan menyatu
          dengan navigasi kiri; lapisan gradien meniru sorotan rail sidebar. */}
      <header className="sticky top-0 z-[60] bg-[var(--panel-rail-bg)] text-white">
        {/* Sorotan gradien dipotong di lapisnya sendiri supaya header tetap
            bisa menampilkan dropdown (tema, notifikasi, profil) ke bawah. */}
        <span aria-hidden className="pointer-events-none absolute inset-0 overflow-hidden">
          <span
            className="absolute inset-0 opacity-60"
            style={{
              background:
                "radial-gradient(70% 28% at 50% 0%, rgba(255,255,255,0.16), transparent 72%), linear-gradient(180deg, rgba(255,255,255,0.05), transparent 28%)",
            }}
          />
        </span>
        <div className="relative flex h-16 items-center justify-between gap-4 px-3 sm:px-4 lg:px-6">
          <div className="min-w-0">
            <p className={cn("text-xs font-bold uppercase tracking-[0.22em]", accentTextClassName || "text-[var(--panel-rail-icon)]")}>{eyebrow}</p>
            <h1 className="truncate text-base font-extrabold text-white">{title}</h1>
          </div>

          {searchPlaceholder ? (
            <div className="hidden min-w-0 flex-1 justify-center md:flex">
              <div className={cn("flex w-full max-w-xl items-center rounded-lg bg-white/10 px-3 py-2 text-white placeholder:text-white/60 focus-within:bg-white/15", focusClassName)}>
                <span className="material-symbols-outlined mr-2 text-[20px] text-white/70">search</span>
                <input className="w-full bg-transparent text-sm text-white outline-none placeholder:text-white/60" placeholder={searchPlaceholder} />
              </div>
            </div>
          ) : <div className="min-w-0 flex-1" />}

          <div className="flex items-center gap-[5px]">
            {actionHref ? (
              <Link to={actionHref} className={cn("hidden rounded-lg bg-white/10 px-3 py-2 text-xs font-extrabold text-white transition hover:bg-white/20 sm:inline-flex", actionClassName)}>{actionLabel}</Link>
            ) : null}
            {modeHeader ? <>{modeHeader}</> : null}
            {notificationPanel ? (
              <Popover
                trigger={(state) => notificationButton(state)}
                onOpenChange={handleNotificationOpenChange}
                open={isNotificationOpen}
              >
                {notificationPanel({ close: () => setCustomPanelOpen(false) })}
              </Popover>
            ) : notificationButton()}
            {/* Menu profil: selalu berupa dropdown yang bisa dibaca saat
                di-hover/klik, bukan hanya tombol logout tanpa panel. */}
            <Popover
              trigger={(state) => (
                <button
                  type="button"
                  onClick={state.toggle}
                  aria-expanded={state.open}
                  aria-label="Menu profil"
                  className="flex min-w-0 items-center gap-2 rounded-lg px-2 py-1.5 text-left transition-colors hover:bg-white/10"
                >
                  <div className={cn("flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-extrabold text-white", avatarClassName)}>
                    {backToMarketplace ? <span className="material-symbols-outlined text-[18px]">storefront</span> : initial}
                  </div>
                  <div className="hidden min-w-0 sm:block">
                    <p className="max-w-[130px] truncate text-xs font-extrabold text-white">{backToMarketplace ? (storeName || title || userName) : userName}</p>
                    <p className="text-[10px] font-semibold text-white/60">{roleLabel}</p>
                  </div>
                  <span aria-hidden className="material-symbols-outlined text-[18px] text-white/60">expand_more</span>
                </button>
              )}
            >
              {({ close }) => (
                <div className="w-60 overflow-hidden rounded-[10px] border border-slate-200 bg-white py-1 shadow-2xl">
                  <div className="border-b border-slate-100 px-3 py-2">
                    <p className="truncate text-xs font-extrabold text-slate-900">{userName}</p>
                    <p className="text-[11px] font-semibold text-slate-500">{roleLabel}</p>
                  </div>
                  {(profileLinks || []).map((item) => (
                    <Link
                      key={item.to}
                      to={item.to}
                      onClick={close}
                      className="flex items-center gap-2 px-3 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50"
                    >
                      <span className="material-symbols-outlined text-[18px] text-slate-500">{item.icon}</span>
                      <span className="min-w-0 flex-1 truncate">{item.label}</span>
                    </Link>
                  ))}
                  {backToMarketplace ? (
                    <Link
                      to="/"
                      onClick={close}
                      className="flex items-center gap-2 px-3 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50"
                    >
                      <span className="material-symbols-outlined text-[18px] text-emerald-600">storefront</span>
                      <span className="min-w-0 flex-1 truncate">Kembali ke Marketplace</span>
                    </Link>
                  ) : null}
                  <div className="my-1 border-t border-slate-100" />
                  <button
                    type="button"
                    onClick={() => { close(); handleLogout(); }}
                    disabled={logoutPending}
                    className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm font-extrabold text-red-600 transition hover:bg-red-50 disabled:opacity-60"
                  >
                    <span className="material-symbols-outlined text-[18px]">logout</span>
                    <span className="min-w-0 flex-1 truncate">{logoutPending ? "Keluar..." : "Logout"}</span>
                  </button>
                </div>
              )}
            </Popover>
          </div>
        </div>
      </header>
      {mobileNavigation}
    </>
  );
}

export const PanelHeader = memo(PanelHeaderComponent);