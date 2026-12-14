import { cn } from "@/shared/utils/utils";

/**
 * Kerangka editor upsert (form + dock aksi).
 *
 * `dense` dipakai halaman yang butuh form ringkas: padding & jarak antar
 * bagian dipadatkan (gap 2px) agar layar tidak boros tempat.
 */
export function FormEditorLayout({ actions, className = "", contentClassName = "", children, dense = false }) {
  return (
    <div className={cn(
      "flex w-full min-w-0 flex-col lg:flex-row lg:items-start",
      dense ? "gap-2 px-2 py-2" : "gap-4 px-5 py-5",
      className,
    )}>
      <div className={cn("w-full min-w-0 flex-1", contentClassName)}>{children}</div>
      {actions ? (
        <aside className={cn("hidden shrink-0 flex-col gap-2 lg:sticky lg:top-2 lg:flex", dense ? "w-32" : "w-40 gap-3")}>{actions}</aside>
      ) : null}
    </div>
  );
}
