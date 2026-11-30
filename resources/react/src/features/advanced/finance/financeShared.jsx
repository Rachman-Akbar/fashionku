import { resolveMediaUrl } from "@/core/utils/mediaUrl";

/** Jenis transaksi yang dianggap hutang/piutang (punya siklus pembayaran). */
export const DEBT_TYPES = ["receivable", "payable"];
export const ALL_FINANCE_TYPES = ["income", "expense", "receivable", "payable"];

export function isDebtTransaction(type) {
  return DEBT_TYPES.includes(String(type));
}

export function typeLabel(type) {
  return ({ income: "Pemasukan", expense: "Pengeluaran", receivable: "Piutang", payable: "Hutang" })[type] || type;
}

export const TYPE_BADGE = {
  receivable: "bg-emerald-50 text-emerald-700 ring-emerald-200",
  payable: "bg-rose-50 text-rose-700 ring-rose-200",
  income: "bg-sky-50 text-sky-700 ring-sky-200",
  expense: "bg-orange-50 text-orange-700 ring-orange-200",
};

export function money(value) {
  return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value || 0));
}

export function nowInput() {
  const date = new Date();
  date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
  return date.toISOString().slice(0, 16);
}

export function autoReference(type) {
  const date = new Date();
  const stamp = `${date.getFullYear()}${String(date.getMonth() + 1).padStart(2, "0")}${String(date.getDate()).padStart(2, "0")}`;
  const random = Math.random().toString(36).slice(2, 6).toUpperCase();
  return `INV/${String(type || "FIN").slice(0, 3).toUpperCase()}/${stamp}/${random}`;
}

/**
 * Nilai awal formulir transaksi.
 *
 * Status tidak lagi diisi pengguna: status hutang/piutang dihitung backend dari
 * jumlah vs terbayar, dan pemasukan/pengeluaran otomatis "posted".
 */
export function initialForm(type) {
  return {
    type,
    title: "",
    description: "",
    amount: "",
    paid_amount: "0",
    due_date: "",
    occurred_at: nowInput(),
    is_active: true,
    order_id: "",
    reference_number: autoReference(type),
  };
}

/** Daftar URL gambar bukti (transaksi maupun pembayaran) siap ditampilkan. */
export function proofImageList(row) {
  const images = Array.isArray(row?.proof_images) ? row.proof_images : [];
  return images.map((image) => resolveMediaUrl(image)).filter(Boolean);
}

export function ProofImageThumbs({ row, size = 36, emptyText = "Tanpa bukti" }) {
  const images = proofImageList(row);
  if (!images.length) {
    return <span className="text-[11px] font-bold uppercase text-rose-600">{emptyText}</span>;
  }

  return (
    <div className="flex items-center gap-1">
      {images.slice(0, 3).map((image, index) => (
        <a
          key={`${image}-${index}`}
          href={image}
          target="_blank"
          rel="noopener noreferrer"
          onClick={(event) => event.stopPropagation()}
          className="block overflow-hidden rounded-md bg-slate-50 ring-1 ring-slate-200 transition hover:ring-emerald-400"
          style={{ height: size, width: size }}
          title={`Bukti ${index + 1}`}
        >
          <img src={image} alt={`Bukti ${index + 1}`} className="h-full w-full object-cover" />
        </a>
      ))}
      {images.length > 3 ? <span className="text-[11px] font-black text-slate-500">+{images.length - 3}</span> : null}
    </div>
  );
}

/** Terbayar / total dalam persen (0-100). */
export function paidPercent(row) {
  const amount = Number(row?.amount || 0);
  const paid = Number(row?.paid_amount || 0);
  return amount > 0 ? Math.min(Math.round((paid / amount) * 100), 100) : 0;
}

export function outstandingOf(row) {
  return Math.max(0, Number(row?.outstanding_amount ?? (Number(row?.amount || 0) - Number(row?.paid_amount || 0))));
}

export function canRecordPayment(row) {
  return isDebtTransaction(row?.type) && outstandingOf(row) > 0;
}
