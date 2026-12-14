import { forwardRef, memo } from "react";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { inputClassName } from "@/shared/components/form/FormField";
import { cn } from "@/shared/utils/utils";

function toNumber(value) {
  if (value === "" || value === null || value === undefined) return 0;
  const parsed = Number(String(value).replace(",", "."));
  return Number.isFinite(parsed) ? parsed : 0;
}

function clampValue(value, min, max) {
  let next = value;
  if (min !== undefined && min !== null && min !== "" && next < Number(min)) next = Number(min);
  if (max !== undefined && max !== null && max !== "" && next > Number(max)) next = Number(max);
  return next;
}

// Hindari sisa floating point (mis. 0.1 + 1 = 1.1000000000000001).
function roundResult(value) {
  return Math.round(value * 10000) / 10000;
}

/**
 * Input jumlah/kuantitas yang bisa diketik manual, termasuk bilangan desimal,
 * dan diubah lewat tombol −/+ (kiri mengurangi, kanan menambah). Setiap klik
 * tombol selalu menambah atau mengurangi tepat 1. `onChange` menerima string
 * angka bersih (tanpa pemisah ribuan) sehingga kompatibel dengan
 * FormattedNumberInput dan alur data yang sudah ada. Nilai selalu dijepit ke
 * rentang [min, max] — tidak pernah negatif.
 */
export const QuantityInput = memo(
  forwardRef(function QuantityInput(
    {
      value,
      onChange,
      min,
      max,
      className,
      wrapperClassName,
      buttonClassName,
      disabled = false,
      ariaLabel,
      ...props
    },
    ref,
  ) {
    const commit = (raw) => {
      const next = clampValue(toNumber(raw), min, max);
      onChange?.(String(roundResult(next)));
    };

    const handleStep = (direction) => {
      if (disabled) return;
      commit(toNumber(value) + direction);
    };

    const atMin = min !== undefined && min !== null && min !== "" && toNumber(value) <= Number(min);
    const atMax = max !== undefined && max !== null && max !== "" && toNumber(value) >= Number(max);

    const buttonBase = cn(
      "flex h-10 w-7 shrink-0 items-center justify-center border border-slate-200 bg-slate-50 text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40",
      buttonClassName,
    );

    return (
      <div className={cn("flex items-stretch", wrapperClassName)}>
        <button
          type="button"
          onClick={() => handleStep(-1)}
          disabled={disabled || atMin}
          className={cn(buttonBase, "rounded-l-[10px]")}
          aria-label={ariaLabel ? `Kurangi ${ariaLabel}` : "Kurangi"}
          tabIndex={-1}
        >
          <span className="material-symbols-outlined text-[18px]">remove</span>
        </button>
        <FormattedNumberInput
          ref={ref}
          decimal
          min={min}
          max={max}
          value={value}
          onChange={(next) => onChange?.(next)}
          disabled={disabled}
          aria-label={ariaLabel}
          className={cn(inputClassName, "h-10 min-w-0 flex-1 rounded-none border-x-0 text-center", className)}
          {...props}
        />
        <button
          type="button"
          onClick={() => handleStep(1)}
          disabled={disabled || atMax}
          className={cn(buttonBase, "rounded-r-[10px]")}
          aria-label={ariaLabel ? `Tambah ${ariaLabel}` : "Tambah"}
          tabIndex={-1}
        >
          <span className="material-symbols-outlined text-[18px]">add</span>
        </button>
      </div>
    );
  }),
);

QuantityInput.displayName = "QuantityInput";
