import { useMemo } from "react";
import { useRawMaterialMovements } from "@/features/advanced/services/advancedMarketplaceService";

const MOVEMENT_LABELS = {
  restock: "Restock / Masuk",
  usage: "Pemakaian",
  adjustment: "Penyesuaian / Opname",
  opname: "Stock Opname",
};

function number(value, digits = 4) {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: digits }).format(Number(value || 0));
}

function money(value) {
  return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value || 0));
}

/**
 * Riwayat pergerakan stok satu bahan baku. Dipakai tab "Riwayat Stok" pada
 * halaman Bahan Baku, sekaligus halaman tujuan tombol Riwayat di menu Stock.
 */
export function MaterialStockHistory({ materialId }) {
  // Filter dikirim ke server (raw_material_id) supaya halaman ini tidak
  // bergantung pada 100 baris pertama semua bahan baku.
  const movements = useRawMaterialMovements({ per_page: 100, ...(materialId ? { raw_material_id: materialId } : {}) });

  const rows = useMemo(() => {
    const list = movements.data?.rows || [];
    if (!materialId) return list;
    return list.filter((row) => String(row.raw_material_id ?? row.material?.id) === String(materialId));
  }, [movements.data?.rows, materialId]);

  if (!materialId) {
    return <p className="text-sm text-slate-500">Pilih bahan baku untuk melihat riwayat stok.</p>;
  }

  if (movements.isLoading) {
    return <p className="text-sm text-slate-500">Memuat riwayat stok...</p>;
  }

  if (!rows.length) {
    return <p className="text-sm text-slate-500">Belum ada riwayat pergerakan stok untuk bahan baku ini.</p>;
  }

  return (
    <div className="space-y-3">
      {rows.map((row) => {
        const delta = Number(row.quantity_delta || 0);

        return (
          <div key={row.id} className="rounded-xl border border-slate-200 bg-white p-4">
            <div className="mb-3 grid gap-3 sm:grid-cols-4">
              <div>
                <p className="text-xs font-black uppercase tracking-wide text-slate-400">Tanggal</p>
                <p className="font-medium text-slate-900">{row.occurred_at ? new Date(row.occurred_at).toLocaleString("id-ID") : "-"}</p>
              </div>
              <div>
                <p className="text-xs font-black uppercase tracking-wide text-slate-400">Jenis</p>
                <p className="font-medium capitalize text-slate-700">{MOVEMENT_LABELS[row.type] || row.type || "-"}</p>
              </div>
              <div>
                <p className="text-xs font-black uppercase tracking-wide text-slate-400">Perubahan</p>
                <p className={delta < 0 ? "font-bold text-red-600" : "font-bold text-emerald-700"}>{delta > 0 ? "+" : ""}{number(delta)}</p>
              </div>
              <div>
                <p className="text-xs font-black uppercase tracking-wide text-slate-400">Saldo</p>
                <p className="font-medium text-slate-700">{number(row.balance_after)}</p>
              </div>
            </div>
            <div className="border-t border-slate-200 pt-3">
              <div className="grid gap-2 sm:grid-cols-4">
                <div>
                  <p className="text-xs font-black uppercase tracking-wide text-slate-400">Biaya/Satuan</p>
                  <p className="font-semibold text-slate-700">{row.unit_cost != null ? money(row.unit_cost) : "-"}</p>
                </div>
                <div>
                  <p className="text-xs font-black uppercase tracking-wide text-slate-400">Referensi</p>
                  <p className="font-semibold text-slate-700">{row.reference_number || "-"}</p>
                </div>
                <div className="sm:col-span-2">
                  <p className="text-xs font-black uppercase tracking-wide text-slate-400">Catatan</p>
                  <p className="text-slate-600">{row.notes || "-"}</p>
                </div>
              </div>
            </div>
          </div>
        );
      })}
    </div>
  );
}
