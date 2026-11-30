import { memo } from "react";

/**
 * Bar subtab untuk halaman editor (satu desain untuk semua modul).
 *
 * Dipakai Product sebagai acuan tampilan: bar abu-abu dengan tab aktif putih
 * dan penanda titik merah bila subtab memiliki error validasi.
 */
export const FormEditorTabs = memo(function FormEditorTabs({ tabs = [], activeTab, onChange, errorTabs = [] }) {
  const errorSet = new Set(errorTabs);

  return (
    <div className="overflow-x-auto border-b border-slate-200 bg-slate-100">
      <div className="flex min-w-max items-end gap-0.5">
        {tabs.map((tab) => {
          const active = activeTab === tab.id;
          return (
            <button
              key={tab.id}
              type="button"
              onClick={() => onChange?.(tab.id)}
              className={`flex h-9 min-w-24 items-center justify-center gap-1.5 px-3 text-[13px] font-bold transition-colors ${active ? "bg-white text-slate-900" : "bg-slate-200 text-slate-600 hover:bg-slate-300 hover:text-slate-900"}`}
              aria-current={active ? "page" : undefined}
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

/** Kartu bagian di dalam subtab, mengikuti gaya editor Product. */
export const FormEditorSection = memo(function FormEditorSection({ icon, title, description, children, className = "" }) {
  return (
    <section className={`rounded-[10px] bg-white p-5 ring-1 ring-slate-200 ${className}`}>
      <div className="flex items-center gap-[5px]">
        <span className="material-symbols-outlined text-slate-400">{icon}</span>
        <h2 className="text-sm font-extrabold uppercase tracking-wide text-slate-500">{title}</h2>
      </div>
      {description ? <p className="mt-0.5 text-xs text-slate-500">{description}</p> : null}
      <div className="mt-3">{children}</div>
    </section>
  );
});
