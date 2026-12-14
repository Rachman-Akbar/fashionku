import { useCallback, useEffect, useRef, useState } from "react";
import { useLocation } from "react-router-dom";
import { subscribeNavigationProgress } from "@/shared/layout/navigationProgress";
import { cn } from "@/shared/utils/utils";

const MIN_VISIBLE_MS = 650;

// "fixed"  -> bar di paling atas viewport.
// "below-header" -> bar ikut alur tepat di bawah header utama panel/halaman
//   (dipakai admin, seller, dan buyer). Alias "below-tabs" dipertahankan agar
//   pemakaian lama tidak rusak.
export default function PageTransitionLoader({ variant = "fixed" }) {
  const { pathname, search } = useLocation();
  const [isLoading, setIsLoading] = useState(false);
  const timerRef = useRef(null);

  const start = useCallback(() => {
    if (timerRef.current) window.clearTimeout(timerRef.current);
    setIsLoading(true);
    timerRef.current = window.setTimeout(() => {
      timerRef.current = null;
      setIsLoading(false);
    }, MIN_VISIBLE_MS);
  }, []);

  useEffect(() => {
    start();
    return () => {
      if (timerRef.current) window.clearTimeout(timerRef.current);
      timerRef.current = null;
    };
  }, [pathname, search, start]);

  useEffect(() => subscribeNavigationProgress(start), [start]);

  useEffect(
    () => () => {
      if (timerRef.current) window.clearTimeout(timerRef.current);
    },
    [],
  );

  if (!isLoading) return null;

  return (
    <div
      className={cn(
        "pointer-events-none inset-x-0 h-1 overflow-hidden bg-[var(--color-primary-soft)]",
        variant === "fixed" ? "fixed top-0 z-[100]" : "relative z-40 shrink-0",
      )}
      role="progressbar"
      aria-label="Memuat halaman"
      aria-busy="true"
      aria-valuemin={0}
      aria-valuemax={100}
    >
      <div className="h-full w-full animate-pulse bg-gradient-to-r from-[var(--color-primary)] via-[var(--color-primary-container)] to-[var(--color-primary)] shadow-[0_0_10px_var(--color-primary-ring)]" />
    </div>
  );
}
