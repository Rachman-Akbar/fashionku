import { useCallback, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Monitor, Smartphone, Laptop, Tablet, Globe, Loader2, AlertCircle } from "lucide-react";
import { formatDistanceToNow } from "date-fns";
import { fetchDevices, requestDeviceRemovalOtp, removeDevice } from "./deviceService";
import OtpVerifyDialog from "@/core/engine/OtpVerifyDialog";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
import { toastSuccess } from "@/shared/utils/userFeedback";

const DEVICE_ICONS = {
  Desktop: Monitor,
  Mobile: Smartphone,
  Laptop: Laptop,
  Tablet: Tablet,
  Unknown: Globe,
};

function formatDate(dateString) {
  if (!dateString) return "Tidak diketahui";
  try {
    return formatDistanceToNow(new Date(dateString), { addSuffix: true });
  } catch {
    return "Tidak diketahui";
  }
}

function DeviceRow({ device, isCurrent, onRemove, onLogout }) {
  const [showOtp, setShowOtp] = useState(false);
  const [error, setError] = useState("");
  const Icon = DEVICE_ICONS[device.device_type] || Globe;

  const requestRemovalOtp = useMutation({
    mutationFn: requestDeviceRemovalOtp,
    onSuccess: () => {
      setShowOtp(true);
      setError("");
    },
    onError: (err) => {
      setError(err.message || "Gagal mengirim kode verifikasi.");
    },
  });

  const handleVerify = useCallback(
    async (code) => {
      setError("");
      try {
        await removeDevice(device.id, code);
        setShowOtp(false);
        onRemove?.(device.id);
        toastSuccess("Perangkat", "Perangkat berhasil dihapus.");
      } catch (err) {
        setError(err.message || "Kode verifikasi salah atau sudah kedaluwarsa.");
      }
    },
    [device.id, onRemove],
  );

  return (
    <div className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="flex min-w-0 items-start gap-3">
        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[var(--color-primary-soft)] text-[var(--color-primary)]">
          <Icon size={18} />
        </span>
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <span className="truncate text-sm font-semibold text-slate-950">
              {device.device_name || "Perangkat Tidak Dikenal"}
            </span>
            {isCurrent ? (
              <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-emerald-700">
                Perangkat ini
              </span>
            ) : null}
          </div>
          <p className="mt-0.5 truncate text-xs text-slate-500">
            {device.browser || "Browser"} · {device.os || "OS"}
          </p>
          <p className="mt-0.5 text-[11px] text-slate-400">
            IP {device.ip_address || "-"} · Aktif {device.last_active_at ? formatDate(device.last_active_at) : "tidak diketahui"}
          </p>
          {error ? (
            <p className="mt-1 flex items-center gap-1.5 text-xs font-semibold text-red-600">
              <AlertCircle size={13} /> {error}
            </p>
          ) : null}
        </div>
      </div>

      {!isCurrent ? (
        <div className="flex shrink-0 items-center gap-2 pl-12 sm:pl-0">
          <button
            type="button"
            onClick={() => onLogout?.(device.id)}
            className="inline-flex h-9 items-center rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600 transition hover:border-slate-300 hover:text-slate-900"
          >
            Logout
          </button>
          <button
            type="button"
            onClick={() => requestRemovalOtp.mutate(device.id)}
            disabled={requestRemovalOtp.isPending}
            className="inline-flex h-9 items-center rounded-lg border border-red-200 bg-red-50 px-3 text-xs font-semibold text-red-600 transition hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-60"
          >
            Hapus
          </button>
        </div>
      ) : null}

      <OtpVerifyDialog
        open={showOtp}
        onClose={() => {
          setShowOtp(false);
          setError("");
        }}
        title="Hapus Perangkat"
        description={`Masukkan kode verifikasi yang dikirim ke email Anda untuk menghapus perangkat "${device.device_name || "Perangkat Tidak Dikenal"}".`}
        email={device.user_email}
        onVerify={handleVerify}
        onVerified={() => setShowOtp(false)}
        verifiedMessage="Perangkat berhasil dihapus."
        purpose="remove_device"
        expiresInMinutes={5}
      />
    </div>
  );
}

export default function DevicesTab() {
  const queryClient = useQueryClient();
  const [logoutTarget, setLogoutTarget] = useState(null);

  const { data, isLoading } = useQuery({
    queryKey: ["devices"],
    queryFn: fetchDevices,
  });

  const logoutMutation = useMutation({
    mutationFn: async (deviceId) => {
      const currentToken = localStorage.getItem("BASE_TOKEN_KEY") || sessionStorage.getItem("WINDOW_TOKEN_KEY");
      if (!currentToken) throw new Error("Token tidak ditemukan");
      return deviceId;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["devices"] });
      setLogoutTarget(null);
      toastSuccess("Perangkat", "Logout dari perangkat berhasil.");
    },
  });

  const handleRemove = useCallback(() => {
    queryClient.invalidateQueries({ queryKey: ["devices"] });
  }, [queryClient]);

  const handleLogout = useCallback((deviceId) => {
    setLogoutTarget(deviceId);
  }, []);

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-8">
        <Loader2 className="h-6 w-6 animate-spin text-[var(--color-primary)]" />
      </div>
    );
  }

  const devices = data?.devices || [];

  return (
    <div className="w-full max-w-2xl">
      <p className="text-sm leading-6 text-slate-500">
        Perangkat yang sedang login ke akunmu. Keluarkan atau hapus perangkat yang
        tidak kamu kenal.
      </p>

      <div className="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
        {!devices.length ? (
          <p className="px-4 py-8 text-center text-sm text-slate-500">
            Belum ada perangkat tercatat.
          </p>
        ) : (
          <div className="divide-y divide-slate-100">
            {devices.map((device) => (
              <DeviceRow
                key={device.id}
                device={device}
                isCurrent={device.is_current}
                onRemove={handleRemove}
                onLogout={handleLogout}
              />
            ))}
          </div>
        )}
      </div>

      <ConfirmDialog
        open={Boolean(logoutTarget)}
        title="Logout dari Perangkat"
        message="Apakah Anda yakin ingin logout dari perangkat ini?"
        confirmLabel="Logout"
        pending={logoutMutation.isPending}
        onClose={() => setLogoutTarget(null)}
        onConfirm={() => logoutMutation.mutate(logoutTarget)}
      />
    </div>
  );
}
