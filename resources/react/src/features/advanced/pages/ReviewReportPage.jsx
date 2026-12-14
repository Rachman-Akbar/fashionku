import { useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { useSellerProducts } from "@/features/seller/product/services/sellerProductService";
import { useProductReviews, useProductReviewSummary } from "@/features/order/review/services/reviewService";
import { toolbarControlClassName } from "@/shared/components/crud/toolbarControlClassName";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";

const RATING_OPTIONS = [5, 4, 3, 2, 1];

function starText(rating) {
  const value = Math.max(0, Math.min(5, Math.round(Number(rating || 0))));
  return `${"★".repeat(value)}${"☆".repeat(5 - value)}`;
}

function formatNumber(value) {
  return new Intl.NumberFormat("id-ID").format(Number(value || 0));
}

function formatDate(value) {
  if (!value) return "-";
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleDateString("id-ID", { day: "2-digit", month: "short", year: "numeric" });
}

/** Media review bisa berupa array string atau objek {urls|images|paths}. */
function reviewMedia(media) {
  if (!media) return [];
  if (Array.isArray(media)) {
    return media.map((item) => (typeof item === "string" ? item : item?.url)).filter(Boolean);
  }
  const list = media.urls || media.images || media.paths || (media.url ? [media.url] : []);
  return Array.isArray(list) ? list.filter(Boolean) : [];
}

function SummaryCard({ tone, label, value, hint }) {
  return (
    <div className={`border-l-[3px] px-3 py-2 ${tone}`}>
      <p className="text-[11px] font-extrabold uppercase tracking-[0.14em]">{label}</p>
      <p className="text-lg font-extrabold">{value}</p>
      {hint ? <p className="text-[11px] font-semibold opacity-70">{hint}</p> : null}
    </div>
  );
}

function ProductReviews({ product, query, rating }) {
  const listQuery = useProductReviews(product.id, { per_page: 100, ...(rating ? { rating } : {}) });
  const summaryQuery = useProductReviewSummary(product.id);
  const summary = summaryQuery.data || {};
  const distribution = summary.distribution || {};
  const total = Number(summary.total || 0);
  const average = Number(summary.average || 0);
  const search = query.trim().toLowerCase();
  const reviews = useMemo(() => {
    const rows = listQuery.data?.data || [];
    if (!search) return rows;
    return rows.filter((review) => `${review.user_name || ""} ${review.review || ""}`.toLowerCase().includes(search));
  }, [listQuery.data, search]);

  return (
    <div className="space-y-3 px-3 pb-6 pt-1 sm:px-4">
      <div className="rounded-xl border border-slate-200 bg-white p-4">
        <div className="flex flex-wrap items-center gap-3">
          {product.thumbnail ? (
            <img src={product.thumbnail} alt={product.name} className="h-14 w-14 rounded-xl object-cover ring-1 ring-slate-200" loading="lazy" />
          ) : (
            <span className="flex h-14 w-14 items-center justify-center rounded-xl bg-slate-100 text-slate-400">
              <span className="material-symbols-outlined text-[26px]">inventory_2</span>
            </span>
          )}
          <div className="min-w-0 flex-1">
            <p className="truncate text-base font-black text-slate-900">{product.name}</p>
            <p className="text-xs font-semibold text-slate-500">{product.sku || product.code || "-"}</p>
            <div className="mt-1 flex items-center gap-1.5 text-xs">
              <span className="text-amber-500">{starText(average)}</span>
              <span className="font-extrabold text-slate-800">{average ? average.toFixed(1) : "-"}</span>
              <span className="text-slate-500">· {formatNumber(total)} ulasan pelanggan</span>
            </div>
          </div>
          <Link to="/admin/reviews" className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 px-3 text-xs font-extrabold text-slate-700 hover:bg-slate-50">
            <span className="material-symbols-outlined text-[18px]">tune</span>
            Kelola review
          </Link>
        </div>

        <div className="mt-4 space-y-1.5">
          {RATING_OPTIONS.map((star) => {
            const count = Number(distribution[star] || 0);
            const percent = total ? Math.round((count / total) * 100) : 0;
            return (
              <div key={star} className="flex items-center gap-2 text-xs">
                <span className="w-9 shrink-0 font-bold text-slate-500">{star} ★</span>
                <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                  <div className="h-full rounded-full bg-amber-400" style={{ width: `${percent}%` }} />
                </div>
                <span className="w-10 shrink-0 text-right font-bold tabular-nums text-slate-600">{formatNumber(count)}</span>
              </div>
            );
          })}
        </div>
      </div>

      {listQuery.error ? (
        <p className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
          {listQuery.error.message || "Gagal memuat ulasan produk."}
        </p>
      ) : null}

      {listQuery.isLoading ? (
        <p className="rounded-xl border border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">Memuat ulasan...</p>
      ) : reviews.length ? (
        <div className="space-y-2">
          {reviews.map((review) => {
            const media = reviewMedia(review.media).map(resolveMediaUrl);
            return (
              <article key={review.id} className="rounded-xl border border-slate-200 bg-white p-4">
                <div className="flex items-start gap-3">
                  {review.user_avatar ? (
                    <img src={resolveMediaUrl(review.user_avatar)} alt={review.user_name || "Pelanggan"} className="h-9 w-9 rounded-full object-cover ring-1 ring-slate-200" loading="lazy" />
                  ) : (
                    <span className="flex h-9 w-9 items-center justify-center rounded-full bg-teal-50 text-slate-400">
                      <span className="material-symbols-outlined text-[18px]">person</span>
                    </span>
                  )}
                  <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center justify-between gap-1">
                      <p className="truncate text-sm font-extrabold text-slate-900">{review.user_name || "Pelanggan"}</p>
                      <p className="text-[11px] font-semibold text-slate-400">{formatDate(review.created_at)}</p>
                    </div>
                    <p className="mt-0.5 text-xs">
                      <span className="tracking-wide text-amber-500">{starText(review.rating)}</span>
                      {review.order_number ? <span className="ml-2 font-semibold text-slate-400">Order {review.order_number}</span> : null}
                    </p>
                    <p className="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700">{review.review || "Tanpa komentar."}</p>
                    {media.length ? (
                      <div className="mt-2 flex flex-wrap gap-2">
                        {media.map((url, index) => (
                          <a key={`${url}-${index}`} href={url} target="_blank" rel="noreferrer">
                            <img src={url} alt={`Foto ulasan ${index + 1}`} className="h-16 w-16 rounded-lg object-cover ring-1 ring-slate-200" loading="lazy" />
                          </a>
                        ))}
                      </div>
                    ) : null}
                  </div>
                </div>
              </article>
            );
          })}
        </div>
      ) : (
        <p className="rounded-xl border border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
          {search || rating ? "Tidak ada ulasan yang cocok dengan filter." : "Belum ada ulasan pelanggan untuk produk ini."}
        </p>
      )}
    </div>
  );
}

export default function ReviewReportPage() {
  const [query, setQuery] = useState("");
  const [rating, setRating] = useState("");
  const [selectedId, setSelectedId] = useState(null);
  const productsQuery = useSellerProducts({ per_page: 100 });
  const products = productsQuery.data?.rows || [];
  const banner = productsQuery.data?.meta?.total;

  const stats = useMemo(() => {
    let reviews = 0;
    let reviewed = 0;
    let withoutReview = 0;
    let weighted = 0;
    products.forEach((product) => {
      const count = Number(product.raw?.review_count || 0);
      const average = Number(product.raw?.average_rating || 0);
      reviews += count;
      if (count > 0) {
        reviewed += 1;
        weighted += average * count;
      } else {
        withoutReview += 1;
      }
    });
    return { reviews, reviewed, withoutReview, average: reviews ? weighted / reviews : 0 };
  }, [products]);

  const selectedProduct = products.find((product) => product.id === selectedId) || null;
  const search = query.trim().toLowerCase();
  const filteredProducts = useMemo(() => {
    const rows = products.filter((product) => {
      if (!search) return true;
      return `${product.name} ${product.sku} ${product.code}`.toLowerCase().includes(search);
    });
    return rows.sort((a, b) => {
      const countDiff = Number(b.raw?.review_count || 0) - Number(a.raw?.review_count || 0);
      if (countDiff) return countDiff;
      const ratingDiff = Number(b.raw?.average_rating || 0) - Number(a.raw?.average_rating || 0);
      if (ratingDiff) return ratingDiff;
      return String(a.name || "").localeCompare(String(b.name || ""), "id");
    });
  }, [products, search]);

  const openProduct = (product) => {
    setSelectedId(product.id);
    setRating("");
  };

  const closeProduct = () => {
    setSelectedId(null);
    setRating("");
  };

  const ratingFilter = selectedProduct ? (
    <select value={rating} onChange={(event) => setRating(event.target.value)} className={toolbarControlClassName} aria-label="Filter rating ulasan">
      <option value="">Semua rating</option>
      {RATING_OPTIONS.map((star) => (
        <option key={star} value={star}>{star} bintang</option>
      ))}
    </select>
  ) : null;

  return (
    <ModuleFrame
      title="Laporan Review"
      subtitle="Ulasan pelanggan untuk setiap produk, lengkap dengan rating, komentar, dan foto."
      query={query}
      onQueryChange={setQuery}
      onRefresh={() => productsQuery.refetch()}
      refreshing={productsQuery.isFetching}
      hideCreate
      placeholder={selectedProduct ? "Cari nama pelanggan atau isi ulasan" : "Cari produk"}
      filters={ratingFilter}
      totalCount={selectedProduct ? undefined : products.length}
      totalLabel={selectedProduct ? undefined : "Produk"}
      totalTitle="Produk yang dimuat"
    >
      {productsQuery.error ? (
        <p className="mx-3 mt-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 sm:mx-4">
          {productsQuery.error.message || "Gagal memuat daftar produk."}
        </p>
      ) : null}

      {selectedProduct ? (
        <>
          <div className="px-3 pb-2 pt-3 sm:px-4">
            <button type="button" onClick={closeProduct} className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-extrabold text-teal-700 hover:bg-teal-50">
              <span className="material-symbols-outlined text-[18px]">arrow_back</span>
              Semua produk
            </button>
          </div>
          <ProductReviews product={selectedProduct} query={query} rating={rating} />
        </>
      ) : (
        <div className="space-y-3 px-3 pb-6 pt-3 sm:px-4">
          <div className="grid gap-1 sm:grid-cols-2 xl:grid-cols-4">
            <SummaryCard tone="border-amber-500 bg-amber-50 text-amber-800" label="Total Ulasan" value={formatNumber(stats.reviews)} hint="Dari pelanggan yang sudah bertransaksi" />
            <SummaryCard tone="border-emerald-500 bg-emerald-50 text-emerald-800" label="Rata-rata Rating" value={stats.reviews ? `${stats.average.toFixed(1)} / 5` : "-"} hint={stats.reviews ? starText(stats.average) : "Belum ada ulasan"} />
            <SummaryCard tone="border-sky-500 bg-sky-50 text-sky-800" label="Produk Diulas" value={`${formatNumber(stats.reviewed)} produk`} hint="Memiliki minimal satu ulasan" />
            <SummaryCard tone="border-slate-400 bg-slate-50 text-slate-700" label="Belum Diulas" value={`${formatNumber(stats.withoutReview)} produk`} hint="Dorong pembeli memberi ulasan" />
          </div>

          {typeof banner === "number" && products.length < banner ? (
            <p className="text-xs font-semibold text-slate-500">Ringkasan dihitung dari {formatNumber(products.length)} dari {formatNumber(banner)} produk yang dimuat.</p>
          ) : null}

          {productsQuery.isLoading ? (
            <p className="rounded-xl border border-slate-200 bg-white px-4 py-12 text-center text-sm text-slate-500">Memuat produk...</p>
          ) : filteredProducts.length ? (
            <>
              <div className="grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                {filteredProducts.map((product) => {
                  const count = Number(product.raw?.review_count || 0);
                  const average = Number(product.raw?.average_rating || 0);
                  return (
                    <button
                      key={product.id}
                      type="button"
                      onClick={() => openProduct(product)}
                      className="flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-3 text-left transition-colors hover:border-teal-300 hover:bg-teal-50/50"
                    >
                      {product.thumbnail ? (
                        <img src={product.thumbnail} alt={product.name} className="h-14 w-14 shrink-0 rounded-xl object-cover ring-1 ring-slate-200" loading="lazy" />
                      ) : (
                        <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-400">
                          <span className="material-symbols-outlined text-[24px]">inventory_2</span>
                        </span>
                      )}
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-extrabold text-slate-900">{product.name || "Produk"}</p>
                        <p className="truncate text-[11px] font-semibold text-slate-500">{product.sku || product.code || "-"}</p>
                        <div className="mt-1 flex items-center gap-1.5 text-xs">
                          <span className="text-amber-500">{starText(average)}</span>
                          <span className="font-extrabold text-slate-800">{count ? average.toFixed(1) : "-"}</span>
                        </div>
                        <p className={`mt-0.5 text-[11px] font-bold ${count ? "text-slate-600" : "text-slate-400"}`}>
                          {count ? `${formatNumber(count)} ulasan pelanggan` : "Belum ada ulasan"}
                        </p>
                      </div>
                      <span className="material-symbols-outlined text-[18px] text-slate-300">chevron_right</span>
                    </button>
                  );
                })}
              </div>
              {productsQuery.hasNextPage ? (
                <div className="flex justify-center">
                  <button type="button" onClick={() => productsQuery.fetchNextPage()} disabled={productsQuery.isFetchingNextPage} className="rounded-lg bg-teal-700 px-4 py-2 text-sm font-bold text-white disabled:cursor-wait disabled:opacity-60">
                    {productsQuery.isFetchingNextPage ? "Memuat..." : "Muat produk lainnya"}
                  </button>
                </div>
              ) : null}
            </>
          ) : (
            <p className="rounded-xl border border-slate-200 bg-white px-4 py-12 text-center text-sm text-slate-500">
              {search ? "Produk tidak ditemukan." : "Belum ada produk untuk ditinjau."}
            </p>
          )}
        </div>
      )}
    </ModuleFrame>
  );
}
