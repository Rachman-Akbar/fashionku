import { useMemo } from "react";
import { useNavigate } from "react-router-dom";
import { useAuth } from "@/features/auth/context/AuthContext";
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

export function MaterialStockHistory({ materialId }) {
  const navigate = useNavigate();
  const { activeRole } = useAuth();
  const stockPageHref = activeRole === "admin" ? "/admin/stock" : "/seller/stock";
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

  const goToDetail = (row) => {
    // Jika pergerakan terkait penjualan/order, buka halaman detail order
    const ref = row.reference_number;
    if ((row.reference_type === "order" || row.reference_type === "sale" || row.reference_type === "penjualan") && ref) {
      navigate(`/orders/${ref}`);
      return;
    }
    // Jika terkait stok, buka halaman stok
    navigate(stockPageHref);
  };

  return (
    <div className="space-y-3">
      <div className="max-h-[45vh] overflow-auto">
        <table className="w-full text-left text-sm">
          <thead className="sticky top-0 z-10 bg-slate-100 text-xs font-extrabold text-slate-600">
            <tr>
              <th className="px-3 py-2 whitespace-nowrap">Tanggal</th>
              <th className="px-3 py-2 whitespace-nowrap">Tipe</th>
              <th className="px-3 py-2 text-right whitespace-nowrap">Perubahan</th>
              <th className="px-3 py-2 text-right whitespace-nowrap">Saldo</th>
              <th className="px-3 py-2 whitespace-nowrap">Referensi</th>
              <th className="px-3 py-2 whitespace-nowrap">Catatan</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100 bg-white">
            {rows.map((row) => {
              const delta = Number(row.quantity_delta || 0);
              return (
                <tr
                  key={row.id}
                  onClick={() => goToDetail(row)}
                  className="cursor-pointer hover:bg-slate-50"
                >
                  <td className="whitespace-nowrap px-3 py-2 text-xs text-slate-600">{row.occurred_at ? new Date(row.occurred_at).toLocaleString("id-ID") : "-"}</td>
                  <td className="px-3 py-2 text-xs font-bold text-slate-700">{MOVEMENT_LABELS[row.type] || row.type || "-"}</td>
                  <td className={`px-3 py-2 text-right text-sm font-extrabold ${delta < 0 ? "text-red-600" : "text-emerald-700"}`}>{delta > 0 ? "+" : ""}{number(delta)}</td>
                  <td className="px-3 py-2 text-right text-sm font-bold text-slate-700">{number(row.balance_after)}</td>
                  <td className="px-3 py-2 text-xs text-slate-500">{row.reference_number || "-"}</td>
                  <td className="max-w-[220px] truncate px-3 py-2 text-xs text-slate-500" title={row.notes || ""}>{row.notes || "-"}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </div>
  );
}
