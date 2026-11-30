import { memo } from "react";

export const FormField = memo(function FormField({
  label,
  error,
  hint,
  required: isRequired,
  children,
  className = "",
  dense = false,
}) {
  return (
    <label className={`block ${className}`}>
      <span className={`block font-extrabold text-slate-700 ${dense ? "mb-0.5 text-[10px] uppercase tracking-wide" : "mb-1.5 text-xs"}`}>
        {label}
        {isRequired ? <span className="text-red-500"> *</span> : null}
      </span>
      {children}
      {error ? <span className="mt-0.5 block text-[10px] font-semibold text-red-600">{error}</span> : null}
      {!error && hint ? <span className={`block text-slate-400 ${dense ? "mt-0.5 text-[10px] leading-tight" : "mt-1 text-xs"}`}>{hint}</span> : null}
    </label>
  );
});

export const inputClassName =
  "h-11 w-full rounded-[10px] border border-slate-200 bg-white px-3 text-sm text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 disabled:bg-slate-100";

export const textAreaClassName =
  "min-h-28 w-full resize-y rounded-[10px] border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 disabled:bg-slate-100";

/** Input ringkas untuk form upsert padat (halaman pelanggan & pengguna). */
export const compactInputClassName =
  "h-9 w-full rounded-md border border-slate-200 bg-white px-2.5 text-[13px] text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 disabled:bg-slate-100";

export const compactTextAreaClassName =
  "min-h-16 w-full resize-y rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-[13px] text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 disabled:bg-slate-100";
