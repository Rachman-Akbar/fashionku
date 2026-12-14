import { useMemo, useState } from "react";
import { advancedError, useManageableProducts, useReviews, useUpdateReview } from "@/features/advanced/services/advancedMarketplaceService";
import { DonutChart, SeriesBarList, StatCard } from "@/shared/components/charts/chartKit";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { DataGrid } from "@/features/advanced/components/DataGrid";
import { buildDatabaseColumns } from "@/shared/utils/tableData";
import { ReviewDetailForm } from "@/features/advanced/pages/ReviewDetailPage";
import { SpreadsheetOperationPanel } from "@/shared/spreadsheet/SpreadsheetOperationPanel";
import { toolbarControlClassName } from "@/shared/components/crud/toolbarControlClassName";
import { useSpreadsheetWorkspace } from "@/shared/spreadsheet/useSpreadsheetWorkspace";
import { useColumnFilterAutoLoad, useEntityEditor, useRefreshOnListActivation } from "@/shared/hooks";
import { useListTotalCount } from "@/shared/hooks/useListTotalCount";
import { toastError, toastSuccess } from "@/shared/utils/userFeedback";

function normalizeMedia(media) {
  if (!media) return null;
  if (Array.isArray(media)) return media;
  const list = media.urls || media.images || media.paths;
  if (Array.isArray(list)) return list;
  return typeof media === "string" ? [media] : null;
}

// Rating selalu berasal dari transaksi pembeli marketplace, jadi tampilkan
// bintang kuning agar mencolok dibanding teks biasa pada kolom tabel.
function RatingStars({ rating }) {
  const value = Math.max(0, Math.min(5, Math.round(Number(rating || 0))));
  return (
    <span className="inline-flex items-center gap-0.5 text-base leading-none" aria-label={`Rating ${value} dari 5`}>
      <span className="text-amber-400">{"★".repeat(value)}</span>
      <span className="text-slate-300">{"☆".repeat(5 - value)}</span>
    </span>
  );
}

const RATING_COLORS = { 5: "#f59e0b", 4: "#fbbf24", 3: "#fcd34d", 2: "#fdba74", 1: "#fca5a5" };

function number(value) {
  return new Intl.NumberFormat("id-ID").format(Number(value || 0));
}

/**
 * Mode grafik halaman Review: ringkasan rating pembeli marketplace dan
 * peringkat produk terlaris (dari jumlah unit terjual di marketplace).
 */
function ReviewChartPanel({ reviews = [], products = [], loading = false }) {
  const stats = useMemo(() => {
    const total = reviews.length;
    const sum = reviews.reduce((accumulator, row) => accumulator + Number(row.rating || 0), 0);
    return {
      total,
      average: total ? sum / total : 0,
      low: reviews.filter((row) => Number(row.rating || 0) > 0 && Number(row.rating || 0) <= 2).length,
    };
  }, [reviews]);

  const ratingItems = useMemo(
    () => [5, 4, 3, 2, 1]
      .map((rating) => ({
        label: `${rating} bintang`,
        value: reviews.filter((row) => Math.round(Number(row.rating || 0)) === rating).length,
        color: RATING_COLORS[rating],
      }))
      .filter((item) => item.value > 0),
    [reviews],
  );

  const bestSellerGroups = useMemo(
    () => products
      .map((row) => ({ label: row.name || row.raw?.name || "Produk", sold: Number(row.sold_count ?? row.raw?.sold_count ?? row.sold ?? row.raw?.sold ?? 0) }))
      .filter((item) => item.sold > 0)
      .sort((left, right) => right.sold - left.sold)
      .slice(0, 10)
      .map((item) => ({ label: item.label, values: { sold: item.sold } })),
    [products],
  );
  const soldSeries = [{ key: "sold", label: "Unit Terjual", color: "#f59e0b" }];

  return (
    <div className="space-y-4 p-3 sm:p-4">
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <StatCard label="Review Dimuat" value={number(stats.total)} tone="sky" hint="ulasan pembeli marketplace" />
        <StatCard label="Rata-rata Rating" value={`${stats.average.toFixed(1)} / 5`} tone="amber" hint="dari review yang dimuat" />
        <StatCard label="Rating Rendah" value={number(stats.low)} tone="rose" hint="rating 1–2 bintang" />
      </div>

      <section className="rounded-xl border border-slate-200 bg-white p-4">
        <div className="mb-3">
          <h2 className="text-sm font-extrabold text-slate-900">Produk Terlaris</h2>
          <p className="text-xs text-slate-500">Peringkat berdasarkan jumlah unit terjual di marketplace.</p>
        </div>
        {loading ? (
          <p className="rounded-lg border border-dashed border-slate-200 bg-slate-50 px-4 py-10 text-center text-sm text-slate-500">Memuat data penjualan produk...</p>
        ) : (
          <SeriesBarList
            groups={bestSellerGroups}
            series={soldSeries}
            format={(value) => `${number(value)} unit`}
            maxBars={10}
            emptyText="Belum ada data penjualan produk untuk ditampilkan."
          />
        )}
      </section>

      <section className="rounded-xl border border-slate-200 bg-white p-4">
        <div className="mb-3">
          <h2 className="text-sm font-extrabold text-slate-900">Distribusi Rating Pembeli</h2>
          <p className="text-xs text-slate-500">Rate berasal dari pembeli yang menyelesaikan pesanan.</p>
        </div>
        <DonutChart
          items={ratingItems}
          format={number}
          centerLabel="Review"
          centerValue={number(stats.total)}
          emptyText="Belum ada review untuk ditampilkan."
        />
      </section>
    </div>
  );
}

export default function ReviewsPage() {
  // Hanya dua mode yang didukung: tabel review dan grafik review/terlaris.
  const [viewMode, setViewMode] = useState("list");
  const viewModeOptions = [
    { key: "list", label: "Daftar", icon: "view_list" },
    { key: "chart", label: "Grafik", icon: "insert_chart" },
  ];
  const [query, setQuery] = useState("");
  const [rating, setRating] = useState("");
  const listQuery = useReviews({ per_page: 20, ...(query.trim() ? { search: query.trim() } : {}), ...(rating ? { rating } : {}) });
  // Data penjualan hanya dibutuhkan mode grafik untuk peringkat produk terlaris.
  const productsQuery = useManageableProducts({ per_page: 100 }, { enabled: viewMode === "chart" });
  const updateReview = useUpdateReview();
  const [activeToggleId, setActiveToggleId] = useState(null);

  const toggleReviewActive = async (row, next) => {
    if (updateReview.isPending) return;
    setActiveToggleId(row.id);
    try {
      await updateReview.mutateAsync({
        id: row.id,
        values: { rating: Number(row.rating || 0), review: row.review || null, media: normalizeMedia(row.media), is_active: next },
      });
      toastSuccess("Status Review", `Review ${row.product_name ? `untuk ${row.product_name}` : ""}ditandai ${next ? "aktif" : "nonaktif"}.`);
    } catch (error) {
      toastError("Status Review", advancedError(error));
    } finally {
      setActiveToggleId(null);
    }
  };
  const spreadsheet = useSpreadsheetWorkspace({ module: "review", label: "Review & Rating", allowImport: false, allowBulkDelete: false });
  const rows = listQuery.data?.rows || [];
  const total = useListTotalCount(listQuery.data?.meta, { fallbackTotal: rows.length, label: "Review" });
  // Filter kolom berjalan di client, jadi sisa halaman dimuat dulu saat filter aktif.
  useColumnFilterAutoLoad({ activeCount: total.filterState.activeCount, query: listQuery });
  const editor = useEntityEditor({ getEditLabel: (row) => row.product_name || `Review #${row.id}` });
  useRefreshOnListActivation({ isListActive: editor.isListActive, listRevision: editor.listRevision, refetch: listQuery.refetch });
  const columns = [
    { key: "product_name", label: "Produk" },
    { key: "order_number", label: "Order" },
    { key: "user_name", label: "Buyer" },
    { key: "rating", label: "Rating", render: (row) => <RatingStars rating={row.rating} /> },
    { key: "review", label: "Review" },
    { key: "is_active", label: "Status", filterType: "select", options: [{ value: "true", label: "Aktif" }, { value: "false", label: "Nonaktif" }], render: (row) => <InlineActiveSwitch checked={row.is_active !== false} pending={activeToggleId === row.id} activeLabel="Aktif" inactiveLabel="Nonaktif" compact onChange={(next) => toggleReviewActive(row, next)} /> },
    { key: "created_at", label: "Tanggal", render: (row) => row.created_at ? new Date(row.created_at).toLocaleString("id-ID") : "-" },
    // Sisa kolom database review (relasi produk/user/order sudah ada di atas).
    ...buildDatabaseColumns(rows, {
      omit: ["id", "product_id", "review_id", "user_id", "order_id", "order_item_id", "product_name", "order_number", "user_name", "rating", "review", "is_active", "created_at", "product", "user", "order", "order_item"],
      labels: {
        comment: "Komentar",
        images: "Foto",
        reply: "Balasan Penjual",
        replied_at: "Dibalas",
        is_visible: "Tampil",
        created_by_user: "Dibuat Oleh",
        updated_by_user: "Diubah Oleh",
        updated_at: "Diubah",
        deleted_at: "Dihapus",
      },
    }),
  ];

  const reviewCard = {
    title: (row) => row.product_name || `Review #${row.id}`,
    subtitle: (row) => [row.user_name, row.order_number].filter(Boolean).join(" · ") || "-",
    fields: [
      { label: "Rating", render: (row) => <RatingStars rating={row.rating} /> },
      { label: "Tanggal", render: (row) => (row.created_at ? new Date(row.created_at).toLocaleDateString("id-ID") : "-") },
      { label: "Review", render: (row) => row.review || "-" },
    ],
  };

  return (
    <>
      {editor.open && editor.entity ? (
        <ReviewDetailForm
          row={editor.entity}
          onClose={editor.close}
          onSaved={() => {
            editor.markListDirty();
            editor.completeSave();
          }}
          onDeleted={() => editor.markListDirty()}
        />
      ) : null}
      {editor.isListActive ? (
        <ModuleFrame title="Review dan Rating Produk" subtitle="Review dan rate berasal dari pembeli marketplace setelah transaksi selesai. Seller dapat mengekspor review untuk analisis, tetapi import review dinonaktifkan agar rating tetap berasal dari transaksi nyata." query={query} onQueryChange={setQuery} onRefresh={() => listQuery.refetch()} bulkActions={spreadsheet.actions} totalCount={total.totalCount} totalLabel={total.totalLabel} totalTitle={total.totalTitle} viewMode={viewMode} onChangeViewMode={setViewMode} viewModeOptions={viewModeOptions} filters={<select value={rating} onChange={(event) => setRating(event.target.value)} className={toolbarControlClassName}><option value="">Semua rating</option>{[5, 4, 3, 2, 1].map((item) => <option key={item} value={item}>{item} bintang</option>)}</select>}>
          <DataGrid
            viewMode={viewMode}
            card={reviewCard}
            onFilterStateChange={total.onFilterStateChange}
            columns={columns}
            rows={rows}
            onRowClick={editor.edit}
            emptyText={listQuery.isLoading ? "" : "Review belum tersedia."}
            hasNextPage={listQuery.hasNextPage}
            isFetchingNextPage={listQuery.isFetchingNextPage}
            onLoadMore={() => listQuery.fetchNextPage()}
            chart={(visibleRows) => (
              <ReviewChartPanel
                reviews={visibleRows}
                products={productsQuery.data?.rows || []}
                loading={productsQuery.isLoading}
              />
            )}
          />
        </ModuleFrame>
      ) : null}
      <SpreadsheetOperationPanel workspace={spreadsheet} />
    </>
  );
}