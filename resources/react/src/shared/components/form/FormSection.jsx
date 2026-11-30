import { memo } from "react";
import { cn } from "@/shared/utils/utils";

/**
 * Kartu bagian form yang dipakai bersama editor admin (produk, pengguna,
 * pelanggan) agar layout & tampilan tetap konsisten:
 * kartu putih ber-ring + judul berikon + grid dua kolom.
 *
 * `dense` = varian ringkas untuk halaman upsert pelanggan/pengguna:
 * padding kecil, jarak field 2px, judul kecil.
 */
export const FormSection = memo(function FormSection({
  icon,
  title,
  description,
  children,
  className = "",
  bodyClassName = "",
  dense = false,
}) {
  return (
    <section className={cn("rounded-[10px] bg-white ring-1 ring-slate-200", dense ? "p-2.5" : "p-5", className)}>
      <div className={cn("flex items-center", dense ? "gap-1" : "gap-[5px]")}>
        {icon ? <span className={cn("material-symbols-outlined text-slate-400", dense && "text-[16px]")}>{icon}</span> : null}
        <h2 className={cn("font-extrabold uppercase tracking-wide text-slate-500", dense ? "text-[10px]" : "text-sm")}>{title}</h2>
      </div>
      {description ? <p className={cn("text-slate-500", dense ? "mt-0.5 text-[10px] leading-tight" : "mt-0.5 text-xs")}>{description}</p> : null}
      <div className={cn("grid md:grid-cols-2", dense ? "mt-1.5 gap-[2px]" : "mt-3 gap-4", bodyClassName)}>{children}</div>
    </section>
  );
});
