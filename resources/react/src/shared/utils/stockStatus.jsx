export const STOCK_STATUS_OPTIONS = [
  { value: "out", label: "Habis" },
  { value: "low", label: "Menipis" },
  { value: "safe", label: "Aman" },
];

export function getStockStatus(stock, minimum) {
  const value = Number(stock ?? 0);
  const min = Number(minimum ?? 0);
  if (value <= 0) return "out";
  if (min > 0 && value <= min) return "low";
  return "safe";
}

export function stockStatusLabel(status) {
  return STOCK_STATUS_OPTIONS.find((option) => option.value === status)?.label || "Aman";
}

/**
 * Peringatan stok rendah: tanda seru di kolom stok, tampil di samping isi baris.
 * Mengembalikan null bila stok aman.
 */
export function StockStatusBadge({ stock, minimum, className = "" }) {
  const status = getStockStatus(stock, minimum);
  if (status === "safe") return null;
  const label = status === "out" ? "Habis" : "Menipis";
  return (
    <span
      title={status === "out" ? "Stok habis" : `Stok di bawah minimum (${Number(minimum ?? 0)})`}
      className={`inline-flex items-center gap-0.5 rounded bg-red-50 px-1.5 py-0.5 text-[10px] font-extrabold text-red-600 ${className}`}
    >
      <span className="material-symbols-outlined text-[12px] leading-none">priority_high</span>
      {label}
    </span>
  );
}