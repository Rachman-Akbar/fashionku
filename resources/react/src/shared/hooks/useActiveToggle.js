import { useCallback, useState } from "react";
import { toastErrorLocal } from "@/shared/utils/userFeedback";

function defaultActiveOf(row) {
  if (row?.isActive !== undefined) return Boolean(row.isActive);
  if (row?.is_active !== undefined) return Boolean(row.is_active);
  return String(row?.status || "").toLowerCase() !== "nonaktif"
    && String(row?.status || "").toLowerCase() !== "inactive";
}

/**
 * Toggle aktif/nonaktif yang langsung berubah di layar (optimistic) walau
 * backend belum selesai. Aktif/nonaktif tidak menampilkan notifikasi apa pun
 * saat berhasil: aksinya sudah jelas terlihat di baris tabel, dan antrean
 * notifikasi jadi penuh oleh riwayat toggle yang tidak perlu ditindaklanjuti.
 * Hanya kegagalan yang diberitahukan lewat toast lokal (tidak masuk antrean).
 */
export function useActiveToggle({
  mutate,
  errorMessage,
  activeOf = defaultActiveOf,
  labelOf = (row) => row?.name || row?.title || row?.email || `#${row?.id}`,
  onSettled,
  enabled = true,
}) {
  const [optimistic, setOptimistic] = useState({});

  const isActive = useCallback((row) => {
    const key = String(row?.id ?? "");
    if (key && key in optimistic) return optimistic[key];
    return activeOf(row);
  }, [optimistic, activeOf]);

  const pending = useCallback((row) => String(row?.id ?? "") in optimistic, [optimistic]);

  const toggle = useCallback((row, nextActive) => {
    if (!enabled || !row) return;
    const key = String(row.id);
    const previous = isActive(row);
    const label = labelOf(row);

    setOptimistic((prev) => ({ ...prev, [key]: nextActive }));

    const settle = () => setOptimistic((prev) => {
      const next = { ...prev };
      delete next[key];
      return next;
    });

    Promise.resolve()
      .then(() => mutate(row, nextActive))
      .then(() => {
        settle();
        onSettled?.(row, nextActive);
      })
      .catch((error) => {
        setOptimistic((prev) => ({ ...prev, [key]: previous }));
        const message = errorMessage?.(error) || "Status aktif gagal diubah.";
        toastErrorLocal(
          nextActive ? "Gagal Mengaktifkan Data" : "Gagal Menonaktifkan Data",
          `${label}: ${message}`,
        );
      });
  }, [enabled, errorMessage, isActive, labelOf, mutate, onSettled]);

  return { isActive, toggle, pending, optimistic };
}
