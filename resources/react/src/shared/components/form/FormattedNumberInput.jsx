import { forwardRef, memo } from "react";
import { inputClassName } from "@/shared/components/form/FormField";
import { cn } from "@/shared/utils/utils";

/**
 * Ubah input mentah menjadi string angka bersih (tanpa pemisah ribuan).
 * - mode bilangan bulat: hanya digit (mendukung tanda minus di depan).
 * - mode desimal: mengikuti format tampilan id-ID, yaitu titik = pemisah
 *   ribuan (dibuang) dan koma = pemisah desimal.
 *
 * Titik TIDAK pernah dibaca sebagai desimal. Dulu separator terakhir dianggap
 * desimal sehingga mengetik "9.000.000" berubah menjadi 9,000000000 (nominal
 * pembayaran terbaca 9 rupiah). Karena tampilan komponen ini juga memakai
 * titik sebagai pemisah ribuan, membaca balik dengan aturan yang sama membuat
 * pengeditan angka tidak pernah menggeser nominal.
 *
 * `scale` membatasi jumlah digit desimal (mis. 2 untuk nominal uang).
 */
export function sanitizeNumberInput(input, decimal = false, scale = null) {
  const raw = input == null ? "" : String(input);
  const negative = raw.trim().startsWith("-");

  if (!decimal) {
    const digits = raw.replace(/\D/g, "");
    return `${negative ? "-" : ""}${digits}`;
  }

  const stripped = raw.replace(/[^\d.,]/g, "");
  const commaPosition = stripped.indexOf(",");

  let intPart = commaPosition === -1 ? stripped : stripped.slice(0, commaPosition);
  let decPart = commaPosition === -1 ? null : stripped.slice(commaPosition + 1);

  intPart = intPart.replace(/[.,]/g, "").replace(/^0+(?=\d)/, "");
  if (decPart !== null) {
    decPart = decPart.replace(/[.,]/g, "");
    if (scale !== null) decPart = decPart.slice(0, Math.max(0, scale));
  }

  if (intPart === "" && !decPart) {
    return negative ? "-" : "";
  }

  return `${negative ? "-" : ""}${intPart || "0"}${decPart ? `.${decPart}` : ""}`;
}

/**
 * Format nilai angka menjadi tampilan rapi dengan pemisah ribuan (id-ID):
 * 2000000000 -> "2.000.000.000". Mode desimal menampilkan pecahan setelah
 * koma, mis. 1000.5 -> "1.000,5".
 */
export function formatNumberDisplay(value, decimal = false, scale = null) {
  const raw = value == null ? "" : String(value);
  if (raw === "" || raw === "-") return raw;

  const negative = raw.startsWith("-");
  const unsigned = negative ? raw.slice(1) : raw;
  const dotPos = unsigned.indexOf(".");

  let intPart = (dotPos === -1 ? unsigned : unsigned.slice(0, dotPos)).replace(/\D/g, "");
  let decPart = dotPos === -1 ? null : unsigned.slice(dotPos + 1).replace(/\D/g, "");
  if (decPart !== null && scale !== null) decPart = decPart.slice(0, Math.max(0, scale));
  intPart = intPart.replace(/^0+(?=\d)/, "").replace(/\B(?=(\d{3})+(?!\d))/g, ".");

  let output = intPart;
  if (decimal && decPart) output = `${intPart || "0"},${decPart}`;
  return `${negative ? "-" : ""}${output}`;
}

/**
 * Input angka dengan pemisah ribuan otomatis (format id-ID).
 * `onChange` menerima string angka bersih (tanpa pemisah) sehingga aman
 * dipakai ulang di state/Formik tanpa mengubah alur data yang ada.
 */
const FormattedNumberInput = memo(
  forwardRef(function FormattedNumberInput(
    { value, onChange, decimal = false, scale = null, className, inputMode, ...props },
    ref,
  ) {
    const handleChange = (event) => {
      const sanitized = sanitizeNumberInput(event.target.value, decimal, scale);
      onChange?.(sanitized, event);
    };

    return (
      <input
        ref={ref}
        type="text"
        inputMode={inputMode || (decimal ? "decimal" : "numeric")}
        value={formatNumberDisplay(value, decimal, scale)}
        onChange={handleChange}
        className={cn(
          inputClassName,
          "placeholder:text-slate-400 disabled:cursor-not-allowed",
          className,
        )}
        {...props}
      />
    );
  }),
);

FormattedNumberInput.displayName = "FormattedNumberInput";

export { FormattedNumberInput };