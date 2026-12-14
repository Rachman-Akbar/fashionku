import { memo } from "react";
import { cn } from "@/shared/utils/utils";

/**
 * Strip tab editor dengan gaya yang sama seperti tab editor produk: bar abu-abu,
 * tab aktif putih, mendukung penanda error per tab. Dipakai sebagai header
 * halaman form agar tab tetap terlihat saat isi halaman di-scroll.
 */
export const EditorTabs = memo(function EditorTabs({ tabs, active, onChange, errorTabs = [], className = "" }) {
  const errorSet = new Set(errorTabs);

  return (
    <div className={cn("overflow-x-auto border-b border-slate-200 bg-slate-100", className)}>
      <div className="flex min-w-max items-end gap-0.5" role="tablist">
        {tabs.map((tab) => {
          const isActive = active === tab.id;
          return (
            <button
              key={tab.id}
              type="button"
              role="tab"
              aria-selected={isActive}
              onClick={() => onChange(tab.id)}
              className={cn(
                "flex h-9 min-w-24 items-center justify-center gap-1.5 px-3 text-[13px] font-bold transition-colors",
                isActive ? "bg-white text-slate-900" : "bg-slate-200 text-slate-600 hover:bg-slate-300 hover:text-slate-900",
              )}
            >
              <span className="material-symbols-outlined text-[17px]">{tab.icon}</span>
              <span>{tab.label}</span>
              {errorSet.has(tab.id) ? <span className="h-1.5 w-1.5 rounded-full bg-red-500" aria-label="Tab memiliki error" /> : null}
            </button>
          );
        })}
      </div>
    </div>
  );
});
